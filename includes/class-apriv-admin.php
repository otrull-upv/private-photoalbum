<?php
defined( 'ABSPATH' ) || exit;

/**
 * Panel de administración: revisión, colaboradores, fondos y ajustes.
 */
class APriv_Admin {

	const CAP = 'manage_options';

	private static $messages = array(
		'approved'    => 'Página aprobada y publicada en el álbum.',
		'bulk_none'   => 'No has marcado ninguna página.',
		'rejected'    => 'Página devuelta al colaborador con tu comentario.',
		'withdrawn'   => 'Página retirada del álbum.',
		'changed'     => 'El colaborador ha modificado la página mientras la revisabas. Vuelve a mirarla antes de aprobar.',
		'added'       => 'Colaborador añadido. Copia su enlace y envíaselo.',
		'edited'      => 'Datos del colaborador actualizados. Su enlace sigue siendo el mismo.',
		'regen'       => 'Enlace regenerado. El anterior ya no funciona.',
		'toggled'     => 'Estado del enlace actualizado.',
		'deleted'     => 'Colaborador eliminado junto con sus páginas y fotos.',
		'sent'        => 'Enlace enviado por email.',
		'notsent'     => 'No se ha podido enviar el email (revisa que WordPress pueda enviar correo).',
		'bg_added'    => 'Fondos añadidos al catálogo.',
		'bg_deleted'  => 'Fondo eliminado.',
		'bg_inuse'    => 'Ese fondo lo usa alguna página; no se puede eliminar.',
		'bg_bulk'     => 'Fondos sin usar eliminados.',
		'music_error' => 'Ajustes guardados, pero alguna canción no se ha podido subir (formato no admitido o demasiado grande para el servidor).',
		'saved'       => 'Ajustes guardados.',
		'pages'       => 'Páginas creadas.',
		'error'       => 'Algo no ha ido bien. Inténtalo de nuevo.',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'approve', 'approve_bulk', 'reject', 'withdraw', 'add_collab', 'edit_collab', 'regen', 'toggle', 'delete_collab', 'send_link', 'upload_bg', 'delete_bg', 'delete_unused_bgs', 'settings', 'create_pages' ) as $a ) {
			add_action( 'admin_post_apriv_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function menu() {
		$pending = APriv_Store::count_pending();
		$bubble  = $pending ? ' <span class="awaiting-mod">' . $pending . '</span>' : '';
		add_menu_page( __( 'Álbum privado', 'album-privado' ), __( 'Álbum privado', 'album-privado' ) . $bubble, self::CAP, 'apriv-review', array( __CLASS__, 'page_review' ), 'dashicons-format-gallery', 26 );
		add_submenu_page( 'apriv-review', __( 'Revisión', 'album-privado' ), __( 'Revisión', 'album-privado' ) . $bubble, self::CAP, 'apriv-review', array( __CLASS__, 'page_review' ) );
		add_submenu_page( 'apriv-review', __( 'Colaboradores', 'album-privado' ), __( 'Colaboradores', 'album-privado' ), self::CAP, 'apriv-collaborators', array( __CLASS__, 'page_collaborators' ) );
		add_submenu_page( 'apriv-review', __( 'Fondos', 'album-privado' ), __( 'Fondos', 'album-privado' ), self::CAP, 'apriv-backgrounds', array( __CLASS__, 'page_backgrounds' ) );
		add_submenu_page( 'apriv-review', __( 'Ajustes', 'album-privado' ), __( 'Ajustes', 'album-privado' ), self::CAP, 'apriv-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'apriv' ) ) {
			return;
		}
		wp_enqueue_style( 'apriv' );
		wp_enqueue_style( 'apriv-admin', APRIV_URL . 'assets/css/apriv-admin.css', array(), APRIV_VERSION );
		wp_enqueue_script( 'apriv-admin', APRIV_URL . 'assets/js/apriv-admin.js', array( 'apriv-render' ), APRIV_VERSION, true );
		wp_add_inline_script(
			'apriv-admin',
			'window.APRIV_ADMIN = ' . APriv_Front::json(
				array_merge(
					APriv_Layout::js_config(),
					array(
						'fileBase' => APriv_Files::base_url(),
						'rest'     => esc_url_raw( rest_url( APriv_Rest::NS ) ),
						'nonce'    => wp_create_nonce( 'wp_rest' ),
					)
				)
			) . ';' . APriv_I18n::js_dictionary(),
			'before'
		);
	}

	/* ---------------- Utilidades ---------------- */

	/** Desplegable Español / English para el idioma de los correos de un colaborador. */
	private static function lang_select( $cur ) {
		$h = '<select name="lang">';
		foreach ( APriv_I18n::LANGS as $k => $label ) {
			$h .= '<option value="' . esc_attr( $k ) . '" ' . selected( $cur, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $h . '</select>';
	}

	private static function post_lang() {
		$l = sanitize_key( wp_unslash( $_POST['lang'] ?? 'es' ) );
		return isset( APriv_I18n::LANGS[ $l ] ) ? $l : 'es';
	}

	private static function check( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( __( 'No tienes permiso.', 'album-privado' ) );
		}
		check_admin_referer( 'apriv_' . $action );
	}

	private static function back( $page, $msg ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page . '&apriv_msg=' . $msg ) );
		exit;
	}

	private static function notice() {
		$m = isset( $_GET['apriv_msg'] ) ? sanitize_key( $_GET['apriv_msg'] ) : '';
		if ( $m && isset( self::$messages[ $m ] ) ) {
			$cls = in_array( $m, array( 'error', 'changed', 'notsent', 'bg_inuse', 'music_error' ), true ) ? 'notice-warning' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( __( self::$messages[ $m ], 'album-privado' ) ) . '</p></div>';
		}
	}

	private static function form_open( $action, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>'; // phpcs:ignore
		echo '<input type="hidden" name="action" value="apriv_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'apriv_' . $action );
	}

	public static function editor_link( $collab ) {
		$page = (int) get_option( 'apriv_editor_page' );
		return $page ? add_query_arg( 'ap', $collab->token, get_permalink( $page ) ) : '';
	}

	private static function preview( $json, $label ) {
		$layout = json_decode( (string) $json, true );
		echo '<figure class="apriv-prev-fig"><figcaption>' . esc_html( $label ) . '</figcaption>';
		if ( is_array( $layout ) ) {
			echo '<div class="apriv-preview" data-layout="' . esc_attr( wp_json_encode( $layout ) ) . '"></div>';
		} else {
			echo '<div class="apriv-preview apriv-preview-empty">—</div>';
		}
		echo '</figure>';
	}

	private static function status_label( $s ) {
		$l = array(
			'draft'    => __( 'Borrador', 'album-privado' ),
			'pending'  => __( 'Pendiente de revisión', 'album-privado' ),
			'approved' => __( 'Publicada', 'album-privado' ),
			'rejected' => __( 'Devuelta', 'album-privado' ),
		);
		return $l[ $s ] ?? $s;
	}

	/* ---------------- Revisión ---------------- */

	public static function page_review() {
		echo __( '<div class="wrap apriv-admin"><h1>Revisión del álbum</h1>', 'album-privado' );
		self::notice();
		if ( isset( $_GET['apriv_ok'] ) ) {
			$ok = absint( $_GET['apriv_ok'] );
			$ch = absint( $_GET['apriv_changed'] ?? 0 );
			echo '<div class="notice notice-' . ( $ch ? 'warning' : 'success' ) . ' is-dismissible"><p>' . ( $ok ? esc_html( sprintf( 1 === $ok ? __( '%d página aprobada y publicada.', 'album-privado' ) : __( '%d páginas aprobadas y publicadas.', 'album-privado' ), $ok ) ) : '' );
			if ( $ch ) {
				echo ' ' . esc_html( sprintf( 1 === $ch ? __( '%d página no se ha aprobado porque el colaborador la cambió mientras la revisabas; vuelve a mirarla.', 'album-privado' ) : __( '%d páginas no se han aprobado porque el colaborador las cambió mientras las revisabas; vuelve a mirarlas.', 'album-privado' ), $ch ) );
			}
			echo '</p></div>';
		}

		if ( ! (int) get_option( 'apriv_recipient' ) ) {
			echo __( '<div class="notice notice-info"><p>Aún no has elegido el <strong>destinatario</strong> del álbum. Hazlo en <a href="', 'album-privado' ) . esc_url( admin_url( 'admin.php?page=apriv-settings' ) ) . __( '">Ajustes</a>.</p></div>', 'album-privado' );
		}

		if ( APriv_Spell::enabled() ) {
			echo __( '<div class="apriv-spell-all-box"><button type="button" class="button button-secondary" id="apriv-spell-all">🔤 Revisar la ortografía de todo el álbum</button>', 'album-privado' );
			echo __( ' <span class="apriv-muted">Páginas publicadas y pendientes, portadas de sección, título, dedicatoria y bienvenida.</span>', 'album-privado' );
			echo '<div class="apriv-spell apriv-spell-all" hidden></div></div>';
		}

		$pending = APriv_Store::pages_by_status( 'pending' );
		echo __( '<h2>Pendientes (', 'album-privado' ) . count( $pending ) . ')</h2>';
		if ( ! $pending ) {
			echo __( '<p>No hay nada pendiente de revisar.</p>', 'album-privado' );
		}
		if ( $pending ) {
			// Aprobación en bloque: las casillas de cada tarjeta pertenecen a este formulario (atributo form).
			self::form_open( 'approve_bulk', 'id="apriv-bulk" class="apriv-bulk"' );
			echo __( '<label class="apriv-bulk-all"><input type="checkbox" id="apriv-bulk-all"> Seleccionar todas</label> ', 'album-privado' );
			submit_button( __( 'Aprobar las marcadas', 'album-privado' ), 'primary', 'submit', false, array( 'id' => 'apriv-bulk-go', 'disabled' => 'disabled' ) );
			echo ' <span class="apriv-muted" id="apriv-bulk-n"></span></form>';
		}
		foreach ( $pending as $p ) {
			$c = APriv_Store::collaborator( $p->collaborator_id );
			echo '<div class="apriv-card">';
			echo __( '<label class="apriv-bulk-pick"><input type="checkbox" form="apriv-bulk" name="pick[]" value="', 'album-privado' ) . (int) $p->id . ':' . esc_attr( $p->updated_at ) . __( '"> Marcar</label>', 'album-privado' );
			echo '<h3>' . esc_html( $c ? $c->name : '¿?' ) . __( ' <span class="apriv-muted">· enviada el ', 'album-privado' ) . esc_html( get_date_from_gmt( $p->updated_at, 'd/m/Y H:i' ) ) . '</span></h3>';
			echo '<div class="apriv-prev-row">';
			self::preview( $p->draft, __( 'Nueva versión', 'album-privado' ) );
			if ( $p->approved ) {
				self::preview( $p->approved, __( 'Versión publicada ahora', 'album-privado' ) );
			}
			echo '</div><div class="apriv-actions">';
			self::form_open( 'approve', 'class="apriv-inline"' );
			echo '<input type="hidden" name="page_id" value="' . (int) $p->id . '"><input type="hidden" name="stamp" value="' . esc_attr( $p->updated_at ) . '">';
			submit_button( __( 'Aprobar y publicar', 'album-privado' ), 'primary', 'submit', false );
			echo '</form>';
			if ( APriv_Spell::enabled() ) {
				echo '<button type="button" class="button apriv-spell-btn" data-page="' . (int) $p->id . __( '">🔤 Revisar ortografía</button>', 'album-privado' );
			}
			self::form_open( 'reject', 'class="apriv-inline apriv-reject"' );
			echo '<input type="hidden" name="page_id" value="' . (int) $p->id . '">';
			echo __( '<input type="text" name="note" class="regular-text" placeholder="Comentario para el colaborador (opcional)">', 'album-privado' );
			submit_button( __( 'Devolver', 'album-privado' ), 'secondary', 'submit', false );
			echo '</form></div><div class="apriv-spell" hidden></div></div>';
		}

		$approved = APriv_Store::approved_pages();
		echo __( '<h2>Publicadas en el álbum (', 'album-privado' ) . count( $approved ) . ')</h2>';
		$viewer = (int) get_option( 'apriv_viewer_page' );
		if ( $viewer ) {
			echo '<p><a class="button" href="' . esc_url( get_permalink( $viewer ) ) . __( '" target="_blank">Ver el álbum</a></p>', 'album-privado' );
		}
		echo '<div class="apriv-grid">';
		foreach ( $approved as $p ) {
			echo '<div class="apriv-card apriv-card-small"><strong>' . esc_html( $p->author ) . '</strong>';
			if ( 'approved' !== $p->status ) {
				echo ' <span class="apriv-badge">' . esc_html( __( 'Hay cambios: ', 'album-privado' ) . self::status_label( $p->status ) ) . '</span>';
			}
			self::preview( $p->approved, '' );
			if ( APriv_Spell::enabled() ) {
				echo '<button type="button" class="button button-small apriv-spell-btn" data-page="' . (int) $p->id . __( '">🔤 Revisar ortografía</button><div class="apriv-spell" hidden></div>', 'album-privado' );
			}
			self::form_open( 'withdraw', __( 'onsubmit="return confirm(\'¿Retirar esta página del álbum? El colaborador conserva su borrador.\')"', 'album-privado' ) );
			echo '<input type="hidden" name="page_id" value="' . (int) $p->id . '">';
			submit_button( __( 'Retirar del álbum', 'album-privado' ), 'link-delete', 'submit', false );
			echo '</form></div>';
		}
		echo '</div></div>';
	}

	public static function handle_approve() {
		self::check( 'approve' );
		$p = APriv_Store::page( absint( $_POST['page_id'] ?? 0 ) );
		if ( ! $p ) {
			self::back( 'apriv-review', 'error' );
		}
		if ( sanitize_text_field( wp_unslash( $_POST['stamp'] ?? '' ) ) !== $p->updated_at ) {
			self::back( 'apriv-review', 'changed' );
		}
		self::approve_page( $p );
		self::back( 'apriv-review', 'approved' );
	}

	/** Aprueba varias páginas a la vez; se salta las que el colaborador haya cambiado mientras tanto. */
	public static function handle_approve_bulk() {
		self::check( 'approve_bulk' );
		$ok      = 0;
		$changed = 0;
		foreach ( (array) ( $_POST['pick'] ?? array() ) as $v ) {
			$parts = explode( ':', sanitize_text_field( wp_unslash( $v ) ), 2 );
			$p     = APriv_Store::page( absint( $parts[0] ) );
			if ( ! $p || 'pending' !== $p->status ) {
				continue;
			}
			if ( ( $parts[1] ?? '' ) !== $p->updated_at ) {
				++$changed;
				continue;
			}
			self::approve_page( $p );
			++$ok;
		}
		if ( ! $ok && ! $changed ) {
			self::back( 'apriv-review', 'bulk_none' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=apriv-review&apriv_ok=' . $ok . '&apriv_changed=' . $changed ) );
		exit;
	}

	private static function approve_page( $p ) {
		$ids = APriv_Layout::file_ids( json_decode( (string) $p->draft, true ) );
		APriv_Store::update_page(
			$p->id,
			array(
				'approved'       => $p->draft,
				'approved_files' => $ids ? ',' . implode( ',', $ids ) . ',' : '',
				'album_sort'     => (int) $p->album_sort ? (int) $p->album_sort : APriv_Store::next_album_sort(),
				'status'         => 'approved',
				'note'           => '',
				'approved_at'    => APriv_Store::now(),
			)
		);
	}

	public static function handle_reject() {
		self::check( 'reject' );
		$p = APriv_Store::page( absint( $_POST['page_id'] ?? 0 ) );
		if ( ! $p ) {
			self::back( 'apriv-review', 'error' );
		}
		APriv_Store::update_page(
			$p->id,
			array(
				'status' => 'rejected',
				'note'   => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ),
			)
		);
		$c = APriv_Store::collaborator( $p->collaborator_id );
		if ( $c && is_email( $c->email ) ) {
			$note = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
			APriv_I18n::with_lang(
				$c->lang ?? 'es',
				function () use ( $c, $note ) {
					return wp_mail(
						$c->email,
						sprintf( __( '[%s] Revisa tu página del álbum', 'album-privado' ), get_option( 'apriv_title', __( 'Álbum', 'album-privado' ) ) ),
						sprintf( __( 'Hola %s,', 'album-privado' ), $c->name ) . "\n\n" . __( 'Han devuelto tu página del álbum para que la revises.', 'album-privado' )
						. ( '' !== $note ? "\n\n" . __( 'Comentario:', 'album-privado' ) . ' ' . $note : '' )
						. "\n\n" . __( 'Puedes editarla con tu enlace:', 'album-privado' ) . "\n" . self::editor_link( $c ) . "\n"
					);
				}
			);
		}
		self::back( 'apriv-review', 'rejected' );
	}

	public static function handle_withdraw() {
		self::check( 'withdraw' );
		$p = APriv_Store::page( absint( $_POST['page_id'] ?? 0 ) );
		if ( ! $p ) {
			self::back( 'apriv-review', 'error' );
		}
		APriv_Store::update_page(
			$p->id,
			array(
				'approved'       => null,
				'approved_files' => '',
				'status'         => 'draft',
			)
		);
		self::back( 'apriv-review', 'withdrawn' );
	}

	/* ---------------- Colaboradores ---------------- */

	public static function page_collaborators() {
		echo __( '<div class="wrap apriv-admin"><h1>Colaboradores</h1>', 'album-privado' );
		self::notice();
		if ( ! (int) get_option( 'apriv_editor_page' ) ) {
			echo __( '<div class="notice notice-warning"><p>No hay página de editor configurada; los enlaces no funcionarán. Revísalo en <a href="', 'album-privado' ) . esc_url( admin_url( 'admin.php?page=apriv-settings' ) ) . __( '">Ajustes</a>.</p></div>', 'album-privado' );
		}

		echo __( '<div class="apriv-card"><h2>Añadir colaborador</h2>', 'album-privado' );
		self::form_open( 'add_collab', 'class="apriv-inline"' );
		echo __( '<input type="text" name="name" required placeholder="Nombre" class="regular-text"> ', 'album-privado' );
		echo '<input type="email" name="email" placeholder="' . esc_attr__( 'Email (opcional, para enviarle el enlace)', 'album-privado' ) . '" class="regular-text"> ';
		echo '<label>' . esc_html__( 'Idioma de sus correos', 'album-privado' ) . ' ' . self::lang_select( 'es' ) . '</label> ';
		submit_button( __( 'Añadir', 'album-privado' ), 'primary', 'submit', false );
		echo '</form></div>';

		$list = APriv_Store::collaborators();
		echo __( '<table class="widefat striped apriv-table"><thead><tr><th>Nombre</th><th>Enlace personal</th><th>Páginas</th><th>Acciones</th></tr></thead><tbody>', 'album-privado' );
		if ( ! $list ) {
			echo __( '<tr><td colspan="4">Todavía no hay colaboradores.</td></tr>', 'album-privado' );
		}
		foreach ( $list as $c ) {
			$link  = self::editor_link( $c );
			$pages = APriv_Store::pages_of( $c->id );
			$st    = array();
			foreach ( $pages as $p ) {
				$st[] = self::status_label( $p->status );
			}
			echo '<tr class="' . ( $c->active ? '' : 'apriv-inactive' ) . '"><td><strong>' . esc_html( $c->name ) . '</strong><br><span class="apriv-muted">' . esc_html( $c->email ) . '</span>';
			if ( ! $c->active ) {
				echo __( '<br><span class="apriv-badge">Enlace desactivado</span>', 'album-privado' );
			}
			echo __( '<details class="apriv-edit"><summary>Editar</summary>', 'album-privado' );
			self::form_open( 'edit_collab' );
			echo '<input type="hidden" name="id" value="' . (int) $c->id . '">';
			echo '<input type="text" name="name" required value="' . esc_attr( $c->name ) . '" placeholder="' . esc_attr__( 'Nombre', 'album-privado' ) . '"> ';
			echo '<input type="email" name="email" value="' . esc_attr( $c->email ) . '" placeholder="' . esc_attr__( 'Email (opcional)', 'album-privado' ) . '"> ';
			echo '<label>' . esc_html__( 'Máximo de páginas', 'album-privado' ) . ' <input type="number" name="max_pages" min="1" max="200" value="' . ( (int) $c->max_pages ? (int) $c->max_pages : '' ) . '" placeholder="' . esc_attr( sprintf( __( '%d (general)', 'album-privado' ), (int) get_option( 'apriv_max_pages', 3 ) ) ) . '" style="width:9em"></label> ';
			echo '<label>' . esc_html__( 'Idioma de sus correos', 'album-privado' ) . ' ' . self::lang_select( $c->lang ?? 'es' ) . '</label> ';
			submit_button( __( 'Guardar', 'album-privado' ), 'small primary', 'submit', false );
			echo '</form></details>';
			echo '</td><td>';
			if ( $link ) {
				echo '<div class="apriv-copy"><input type="text" readonly value="' . esc_attr( $link ) . __( '" onfocus="this.select()"><button type="button" class="button apriv-copy-btn">Copiar</button></div>', 'album-privado' );
			}
			$lim = APriv_Store::max_pages( $c );
			echo '</td><td><strong>' . count( $pages ) . ' / ' . (int) $lim . '</strong>' . ( (int) $c->max_pages ? '' : __( ' <span class="apriv-muted">(límite general)</span>', 'album-privado' ) ) . '<br><span class="apriv-muted">' . esc_html( $st ? implode( ', ', array_map( function ( $l, $k ) { return $k > 1 ? $k . ' × ' . $l : $l; }, array_keys( array_count_values( $st ) ), array_count_values( $st ) ) ) : '—' ) . '</span></td><td class="apriv-row-actions">';

			if ( $c->email ) {
				self::form_open( 'send_link', 'class="apriv-inline"' );
				echo '<input type="hidden" name="id" value="' . (int) $c->id . '">';
				submit_button( __( 'Enviar enlace', 'album-privado' ), 'small', 'submit', false );
				echo '</form>';
			}
			self::form_open( 'regen', __( 'class="apriv-inline" onsubmit="return confirm(\'El enlace actual dejará de funcionar. ¿Continuar?\')"', 'album-privado' ) );
			echo '<input type="hidden" name="id" value="' . (int) $c->id . '">';
			submit_button( __( 'Nuevo enlace', 'album-privado' ), 'small', 'submit', false );
			echo '</form>';
			self::form_open( 'toggle', 'class="apriv-inline"' );
			echo '<input type="hidden" name="id" value="' . (int) $c->id . '">';
			submit_button( $c->active ? __( 'Desactivar', 'album-privado' ) : __( 'Activar', 'album-privado' ), 'small', 'submit', false );
			echo '</form>';
			self::form_open( 'delete_collab', __( 'class="apriv-inline" onsubmit="return confirm(\'Se borrarán sus páginas y fotos, también las publicadas. ¿Seguro?\')"', 'album-privado' ) );
			echo '<input type="hidden" name="id" value="' . (int) $c->id . '">';
			submit_button( __( 'Eliminar', 'album-privado' ), 'small link-delete', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';
		echo __( '<p class="description">Desactivar un enlace impide que esa persona edite o vea el álbum, pero sus páginas publicadas siguen en el álbum.</p></div>', 'album-privado' );
	}

	public static function handle_add_collab() {
		self::check( 'add_collab' );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		if ( '' === $name ) {
			self::back( 'apriv-collaborators', 'error' );
		}
		$id = APriv_Store::add_collaborator( $name, sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) );
		APriv_Store::update_collaborator( $id, array( 'lang' => self::post_lang() ) );
		self::back( 'apriv-collaborators', 'added' );
	}

	public static function handle_edit_collab() {
		self::check( 'edit_collab' );
		$id   = absint( $_POST['id'] ?? 0 );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		if ( ! $id || '' === $name || ! APriv_Store::collaborator( $id ) ) {
			self::back( 'apriv-collaborators', 'error' );
		}
		APriv_Store::update_collaborator(
			$id,
			array(
				'name'      => $name,
				'email'     => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
				'max_pages' => absint( $_POST['max_pages'] ?? 0 ),
				'lang'      => self::post_lang(),
			)
		);
		self::back( 'apriv-collaborators', 'edited' );
	}

	public static function handle_regen() {
		self::check( 'regen' );
		APriv_Store::update_collaborator( absint( $_POST['id'] ?? 0 ), array( 'token' => APriv_Store::new_token() ) );
		self::back( 'apriv-collaborators', 'regen' );
	}

	public static function handle_toggle() {
		self::check( 'toggle' );
		$c = APriv_Store::collaborator( absint( $_POST['id'] ?? 0 ) );
		if ( $c ) {
			APriv_Store::update_collaborator( $c->id, array( 'active' => $c->active ? 0 : 1 ) );
		}
		self::back( 'apriv-collaborators', 'toggled' );
	}

	public static function handle_delete_collab() {
		self::check( 'delete_collab' );
		APriv_Store::delete_collaborator( absint( $_POST['id'] ?? 0 ) );
		self::back( 'apriv-collaborators', 'deleted' );
	}

	public static function handle_send_link() {
		self::check( 'send_link' );
		$c = APriv_Store::collaborator( absint( $_POST['id'] ?? 0 ) );
		if ( ! $c || ! is_email( $c->email ) ) {
			self::back( 'apriv-collaborators', 'error' );
		}
		$ok = APriv_I18n::with_lang(
			$c->lang ?? 'es',
			function () use ( $c ) {
				$title = get_option( 'apriv_title', __( 'Álbum', 'album-privado' ) );
				return wp_mail(
					$c->email,
					sprintf( __( '[%s] Tu enlace para participar en el álbum', 'album-privado' ), $title ),
					sprintf( __( 'Hola %s,', 'album-privado' ), $c->name ) . "\n\n"
					. sprintf( __( 'Te invitamos a preparar tu página del álbum «%s». Puedes subir fotos, colocarlas a tu gusto y escribir un comentario en cada una.', 'album-privado' ), $title ) . "\n\n"
					. __( 'Este es tu enlace personal (no lo compartas):', 'album-privado' ) . "\n" . self::editor_link( $c ) . "\n\n"
					. __( 'Cuando la tengas lista, pulsa «Enviar a revisión».', 'album-privado' ) . "\n"
				);
			}
		);
		self::back( 'apriv-collaborators', $ok ? 'sent' : 'notsent' );
	}

	/* ---------------- Fondos ---------------- */

	/** Miniatura de un fondo con su uso y botón para eliminarlo si nadie lo usa. */
	private static function bg_tile( $f, $uses ) {
		$n = (int) ( $uses[ (int) $f->id ] ?? 0 );
		echo '<div class="apriv-bg-item' . ( $n ? '' : ' is-unused' ) . '"><img src="' . esc_url( APriv_Files::base_url() . (int) $f->id ) . '" alt="" loading="lazy">';
		echo '<div class="apriv-bg-use">' . ( $n ? esc_html( sprintf( 1 === $n ? __( 'En uso: %d página', 'album-privado' ) : __( 'En uso: %d páginas', 'album-privado' ), $n ) ) : __( 'Sin usar', 'album-privado' ) ) . '</div>';
		if ( ! $n ) {
			self::form_open( 'delete_bg' );
			echo '<input type="hidden" name="id" value="' . (int) $f->id . '">';
			submit_button( __( 'Eliminar', 'album-privado' ), 'small link-delete', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
	}

	public static function page_backgrounds() {
		echo __( '<div class="wrap apriv-admin"><h1>Fondos</h1>', 'album-privado' );
		self::notice();
		$uses = APriv_Store::file_usage();

		echo __( '<h2>Catálogo</h2><p>Estos fondos aparecen en el editor para que los colaboradores elijan uno. Conviene que sean apaisados (3:2), de unos 1800 × 1200 px.</p>', 'album-privado' );
		echo '<div class="apriv-card">';
		self::form_open( 'upload_bg', 'enctype="multipart/form-data" class="apriv-inline"' );
		echo '<input type="file" name="bgs[]" accept="image/jpeg,image/png,image/webp" multiple required> ';
		submit_button( __( 'Subir fondos', 'album-privado' ), 'primary', 'submit', false );
		echo '</form></div><div class="apriv-bg-grid">';
		foreach ( APriv_Store::files_by_kind( 'catalog_bg' ) as $f ) {
			self::bg_tile( $f, $uses );
		}
		echo '</div>';

		// Fondos propios de cada colaborador y de las portadas de sección.
		$groups = array();
		$names  = array();
		foreach ( APriv_Store::collaborators() as $c ) {
			$names[ (int) $c->id ] = $c->name;
		}
		$unused = 0;
		foreach ( APriv_Store::files_by_kind( 'background' ) as $f ) {
			$groups[ $names[ (int) $f->collaborator_id ] ?? '¿?' ][] = $f;
			$unused += empty( $uses[ (int) $f->id ] ) ? 1 : 0;
		}
		foreach ( APriv_Store::files_by_kind( 'section_bg' ) as $f ) {
			$groups[ __( 'Portadas de sección', 'album-privado' ) ][] = $f;
			$unused += empty( $uses[ (int) $f->id ] ) ? 1 : 0;
		}
		echo __( '<h2>Fondos subidos</h2>', 'album-privado' );
		if ( ! $groups ) {
			echo __( '<p>Nadie ha subido fondos propios todavía.</p>', 'album-privado' );
		} else {
			echo __( '<p>Fondos que han subido los colaboradores (y los de las portadas de sección). Solo se pueden eliminar los que no usa ninguna página.</p>', 'album-privado' );
			if ( $unused ) {
				self::form_open( 'delete_unused_bgs', 'onsubmit="return confirm(\'' . esc_js( sprintf( __( '¿Eliminar los %d fondos subidos que no se usan?', 'album-privado' ), (int) $unused ) ) . '\')"' );
				submit_button( sprintf( __( 'Eliminar los %d fondos sin usar', 'album-privado' ), (int) $unused ), 'secondary', 'submit', false );
				echo __( ' <span class="apriv-muted">No afecta al catálogo.</span></form>', 'album-privado' );
			}
			foreach ( $groups as $who => $list ) {
				echo '<h3>' . esc_html( $who ) . ' <span class="apriv-muted">(' . count( $list ) . ')</span></h3><div class="apriv-bg-grid">';
				foreach ( $list as $f ) {
					self::bg_tile( $f, $uses );
				}
				echo '</div>';
			}
		}
		echo '</div>';
	}

	public static function handle_upload_bg() {
		self::check( 'upload_bg' );
		$files = $_FILES['bgs'] ?? null; // phpcs:ignore
		if ( ! $files || ! is_array( $files['name'] ) ) {
			self::back( 'apriv-backgrounds', 'error' );
		}
		$ok = 0;
		foreach ( array_keys( $files['name'] ) as $i ) {
			$one = array(
				'name'     => $files['name'][ $i ],
				'type'     => $files['type'][ $i ],
				'tmp_name' => $files['tmp_name'][ $i ],
				'error'    => $files['error'][ $i ],
				'size'     => $files['size'][ $i ],
			);
			if ( ! is_wp_error( APriv_Files::store_upload( $one, 0, 'catalog_bg' ) ) ) {
				++$ok;
			}
		}
		self::back( 'apriv-backgrounds', $ok ? 'bg_added' : 'error' );
	}

	public static function handle_delete_bg() {
		self::check( 'delete_bg' );
		$f = APriv_Store::file( absint( $_POST['id'] ?? 0 ) );
		if ( ! $f || ! in_array( $f->kind, array( 'catalog_bg', 'background', 'section_bg' ), true ) ) {
			self::back( 'apriv-backgrounds', 'error' );
		}
		$uses = APriv_Store::file_usage();
		if ( ! empty( $uses[ (int) $f->id ] ) ) {
			self::back( 'apriv-backgrounds', 'bg_inuse' );
		}
		APriv_Files::delete_file( $f );
		self::back( 'apriv-backgrounds', 'bg_deleted' );
	}

	public static function handle_delete_unused_bgs() {
		self::check( 'delete_unused_bgs' );
		$uses = APriv_Store::file_usage();
		$n    = 0;
		foreach ( array( 'background', 'section_bg' ) as $kind ) {
			foreach ( APriv_Store::files_by_kind( $kind ) as $f ) {
				if ( empty( $uses[ (int) $f->id ] ) ) {
					APriv_Files::delete_file( $f );
					++$n;
				}
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=apriv-backgrounds&apriv_msg=bg_bulk&n=' . $n ) );
		exit;
	}

	/* ---------------- Ajustes ---------------- */

	public static function page_settings() {
		echo __( '<div class="wrap apriv-admin"><h1>Ajustes del álbum</h1>', 'album-privado' );
		self::notice();
		self::form_open( 'settings', 'enctype="multipart/form-data"' );
		echo '<table class="form-table"><tbody>';

		echo __( '<tr><th><label for="apriv_title">Título del álbum</label></th><td><input type="text" id="apriv_title" name="title" class="regular-text" value="', 'album-privado' ) . esc_attr( get_option( 'apriv_title' ) ) . '"></td></tr>';

		echo __( '<tr><th><label for="apriv_recipient">Destinatario</label></th><td>', 'album-privado' );
		wp_dropdown_users(
			array(
				'name'              => 'recipient',
				'id'                => 'apriv_recipient',
				'selected'          => (int) get_option( 'apriv_recipient' ),
				'show_option_none'  => __( '— Elige un usuario —', 'album-privado' ),
				'option_none_value' => 0,
			)
		);
		echo __( '<p class="description">Usuario de WordPress que podrá ver el álbum. Si aún no tiene cuenta, créala en <a href="', 'album-privado' ) . esc_url( admin_url( 'user-new.php' ) ) . __( '">Usuarios → Añadir nuevo</a> con el rol «Suscriptor».</p></td></tr>', 'album-privado' );

		echo __( '<tr><th><label for="apriv_welcome">Mensaje de bienvenida</label></th><td><textarea id="apriv_welcome" name="welcome" rows="4" class="large-text" placeholder="Ej.: Estamos preparando un álbum sorpresa para Marta. ¡Que no se entere! Tienes hasta el 20 de diciembre.">', 'album-privado' ) . esc_textarea( get_option( 'apriv_welcome', '' ) ) . __( '</textarea><p class="description">Opcional. Aparece al principio de la guía que ven los colaboradores al abrir su enlace (para qué es el álbum, fecha límite…). Deja una línea en blanco para separar párrafos.</p></td></tr>', 'album-privado' );

		echo __( '<tr><th><label for="apriv_notify">Email de avisos</label></th><td><input type="email" id="apriv_notify" name="notify" class="regular-text" value="', 'album-privado' ) . esc_attr( get_option( 'apriv_notify_email' ) ) . __( '"><p class="description">Aquí llegan los avisos de páginas pendientes de revisar.</p></td></tr>', 'album-privado' );

		echo __( '<tr><th><label for="apriv_max">Páginas por colaborador</label></th><td><input type="number" id="apriv_max" name="max_pages" min="1" max="10" value="', 'album-privado' ) . (int) get_option( 'apriv_max_pages', 3 ) . '"></td></tr>';

		foreach ( array(
			'apriv_editor_page' => array( 'editor_page', __( 'Página del editor', 'album-privado' ), '[album_privado_editor]' ),
			'apriv_viewer_page' => array( 'viewer_page', __( 'Página del álbum', 'album-privado' ), '[album_privado]' ),
		) as $opt => $d ) {
			echo '<tr><th><label for="' . esc_attr( $opt ) . '">' . esc_html( $d[1] ) . '</label></th><td>';
			wp_dropdown_pages(
				array(
					'name'              => esc_attr( $d[0] ),
					'id'                => esc_attr( $opt ),
					'selected'          => (int) get_option( $opt ),
					'show_option_none'  => __( '— Ninguna —', 'album-privado' ),
					'option_none_value' => 0,
					'post_status'       => array( 'publish', 'private' ),
				)
			);
			echo __( '<p class="description">Debe contener el shortcode <code>', 'album-privado' ) . esc_html( $d[2] ) . '</code>.</p></td></tr>';
		}

		// Portada.
		$style = get_option( 'apriv_cover_style', 'collage' );
		$img   = (int) get_option( 'apriv_cover_image', 0 );
		echo __( '<tr><th colspan="2"><h2 style="margin:0">Portada del álbum</h2></th></tr>', 'album-privado' );
		echo __( '<tr><th>Estilo de portada</th><td><fieldset>', 'album-privado' );
		foreach ( array(
			'collage' => __( 'Collage automático con fotos del álbum, el título y la dedicatoria', 'album-privado' ),
			'image'   => __( 'Una imagen propia a toda la portada, con el título encima', 'album-privado' ),
			'plain'   => __( 'Solo título y dedicatoria, sobre papel', 'album-privado' ),
		) as $k => $label ) {
			echo '<label style="display:block;margin-bottom:4px"><input type="radio" name="cover_style" value="' . esc_attr( $k ) . '" ' . checked( $style, $k, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset></td></tr>';
		echo __( '<tr><th><label for="apriv_cover_text">Dedicatoria</label></th><td><textarea id="apriv_cover_text" name="cover_text" rows="3" class="large-text" placeholder="Ej.: Para Marta, con todo nuestro cariño">', 'album-privado' ) . esc_textarea( get_option( 'apriv_cover_text', '' ) ) . __( '</textarea><p class="description">Aparece bajo el título, en letra manuscrita.</p></td></tr>', 'album-privado' );
		echo __( '<tr><th><label for="apriv_cover_image">Imagen de portada</label></th><td>', 'album-privado' );
		if ( $img && APriv_Store::file( $img ) ) {
			echo '<img src="' . esc_url( APriv_Files::base_url() . $img ) . '" alt="" style="max-width:320px;height:auto;display:block;border-radius:4px;margin-bottom:6px">';
			echo __( '<label><input type="checkbox" name="remove_cover" value="1"> Quitar esta imagen</label><br>', 'album-privado' );
		}
		echo __( '<input type="file" id="apriv_cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp"><p class="description">Para el estilo «imagen propia». Mejor apaisada (3:2), de unos 2400 × 1600 px.</p></td></tr>', 'album-privado' );
		// Corrector ortográfico.
		echo __( '<tr><th colspan="2"><h2 style="margin:0">Corrector ortográfico</h2></th></tr>', 'album-privado' );
		echo __( '<tr><th>Revisar ortografía</th><td><label><input type="checkbox" name="lt_enabled" value="1" ', 'album-privado' ) . checked( APriv_Spell::enabled(), true, false ) . __( '> Mostrar el botón «Revisar ortografía» en Revisión</label>', 'album-privado' );
		echo __( '<p class="description">Usa <strong>LanguageTool</strong>: detecta faltas, tildes, concordancias y puntuación. Al pulsar el botón, los textos de esa página (solo los textos, nunca las fotos) se envían al servidor de abajo para revisarlos. El servicio público es gratuito, con un límite de unas 20 revisiones por minuto.</p></td></tr>', 'album-privado' );
		echo __( '<tr><th><label for="apriv_lt_url">Servidor</label></th><td><input type="url" id="apriv_lt_url" name="lt_url" class="regular-text" value="', 'album-privado' ) . esc_attr( APriv_Spell::url() ) . __( '"><p class="description">Déjalo como está para usar el servicio público. Si algún día instalas LanguageTool en tu propio servidor, pon aquí su dirección (…/v2/check) y los textos no saldrán de tu casa.</p></td></tr>', 'album-privado' );
		// Visor: pase automático y música.
		echo __( '<tr><th colspan="2"><h2 style="margin:0">Visor: pase automático y música</h2></th></tr>', 'album-privado' );
		echo __( '<tr><th><label for="apriv_slide">Segundos por página</label></th><td><input type="number" id="apriv_slide" name="slide_seconds" min="3" max="60" value="', 'album-privado' ) . (int) get_option( 'apriv_slide_seconds', 8 ) . __( '"> <span class="description">en el pase automático (botón ▶ Reproducir del visor).</span></td></tr>', 'album-privado' );
		$music = APriv_Front::music_data();
		echo __( '<tr><th>Música</th><td>', 'album-privado' );
		if ( $music ) {
			echo '<ol class="apriv-music-list">';
			foreach ( $music as $t ) {
				echo __( '<li><input type="text" name="music_title[', 'album-privado' ) . (int) $t['id'] . ']" value="' . esc_attr( $t['title'] ) . '" class="regular-text"> ';
				echo '<audio controls preload="none" src="' . esc_url( APriv_Files::base_url() . (int) $t['id'] ) . '"></audio> ';
				echo __( '<label><input type="checkbox" name="music_delete[]" value="', 'album-privado' ) . (int) $t['id'] . __( '"> Quitar</label></li>', 'album-privado' );
			}
			echo '</ol>';
		} else {
			echo __( '<p class="description">Aún no hay canciones.</p>', 'album-privado' );
		}
		echo __( '<p><input type="file" name="music_files[]" accept=".mp3,.m4a,.aac,.ogg,.oga,audio/*" multiple> <span class="description">MP3, M4A, AAC u OGG. Suenan en orden y en bucle. Tamaño máximo por archivo en este servidor: ', 'album-privado' ) . esc_html( size_format( wp_max_upload_size() ) ) . '.</span></p>';
		echo '<label><input type="checkbox" name="music_autoplay" value="1" ' . checked( 1, (int) get_option( 'apriv_music_autoplay', 1 ), false ) . __( '> Empezar a sonar al abrir el álbum (cada persona puede silenciarla con el botón 🎵)</label>', 'album-privado' );
		echo __( '<p class="description">Usa solo música que puedas compartir (tuya, con licencia libre o comprada para uso personal): el álbum es privado, pero la estás distribuyendo a los invitados.</p>', 'album-privado' );
		echo '</td></tr>';

		echo __( '<tr><th>Autor de cada página</th><td><label><input type="checkbox" name="show_authors" value="1" ', 'album-privado' ) . checked( 1, (int) get_option( 'apriv_show_authors', 1 ), false ) . __( '> Mostrar en el visor de quién es la página que se está viendo</label></td></tr>', 'album-privado' );

		echo __( '<tr><th>Desinstalación</th><td><label><input type="checkbox" name="delete_data" value="1" ', 'album-privado' ) . checked( 1, (int) get_option( 'apriv_delete_data' ), false ) . __( '> Borrar todas las fotos y datos del álbum al desinstalar el plugin</label></td></tr>', 'album-privado' );
		echo '</tbody></table>';
		submit_button( __( 'Guardar ajustes', 'album-privado' ) );
		echo '</form>';

		if ( ! (int) get_option( 'apriv_editor_page' ) || ! (int) get_option( 'apriv_viewer_page' ) ) {
			self::form_open( 'create_pages' );
			submit_button( __( 'Crear las páginas automáticamente', 'album-privado' ), 'secondary', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
	}

	public static function handle_settings() {
		self::check( 'settings' );
		update_option( 'apriv_title', sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ) );
		update_option( 'apriv_recipient', absint( $_POST['recipient'] ?? 0 ) );
		$email = sanitize_email( wp_unslash( $_POST['notify'] ?? '' ) );
		update_option( 'apriv_notify_email', $email ? $email : get_option( 'admin_email' ) );
		update_option( 'apriv_welcome', sanitize_textarea_field( wp_unslash( $_POST['welcome'] ?? '' ) ) );
		update_option( 'apriv_max_pages', max( 1, min( 10, absint( $_POST['max_pages'] ?? 3 ) ) ) );
		update_option( 'apriv_editor_page', absint( $_POST['editor_page'] ?? 0 ) );
		update_option( 'apriv_viewer_page', absint( $_POST['viewer_page'] ?? 0 ) );
		update_option( 'apriv_delete_data', empty( $_POST['delete_data'] ) ? 0 : 1 );
		$style = sanitize_key( $_POST['cover_style'] ?? 'collage' );
		update_option( 'apriv_cover_style', in_array( $style, array( 'collage', 'image', 'plain' ), true ) ? $style : 'collage' );
		update_option( 'apriv_cover_text', sanitize_textarea_field( wp_unslash( $_POST['cover_text'] ?? '' ) ) );
		update_option( 'apriv_show_authors', empty( $_POST['show_authors'] ) ? 0 : 1 );
		update_option( 'apriv_lt_enabled', empty( $_POST['lt_enabled'] ) ? 0 : 1 );
		$lt = esc_url_raw( trim( wp_unslash( $_POST['lt_url'] ?? '' ) ) );
		update_option( 'apriv_lt_url', $lt ? $lt : APriv_Spell::DEFAULT_URL );
		update_option( 'apriv_slide_seconds', max( 3, min( 60, absint( $_POST['slide_seconds'] ?? 8 ) ) ) );
		update_option( 'apriv_music_autoplay', empty( $_POST['music_autoplay'] ) ? 0 : 1 );

		// Música: títulos, borrados y canciones nuevas.
		$list    = (array) get_option( 'apriv_music', array() );
		$titles  = isset( $_POST['music_title'] ) && is_array( $_POST['music_title'] ) ? wp_unslash( $_POST['music_title'] ) : array(); // phpcs:ignore
		$deletes = array_map( 'absint', (array) ( $_POST['music_delete'] ?? array() ) );
		$keep    = array();
		foreach ( $list as $t ) {
			$tid = (int) ( $t['id'] ?? 0 );
			if ( in_array( $tid, $deletes, true ) ) {
				$f = APriv_Store::file( $tid );
				if ( $f ) {
					APriv_Files::delete_file( $f );
				}
				continue;
			}
			if ( isset( $titles[ $tid ] ) ) {
				$t['title'] = sanitize_text_field( $titles[ $tid ] );
			}
			$keep[] = $t;
		}
		$failed = false;
		if ( ! empty( $_FILES['music_files']['name'] ) && is_array( $_FILES['music_files']['name'] ) ) {
			$mf = $_FILES['music_files']; // phpcs:ignore
			foreach ( array_keys( $mf['name'] ) as $i ) {
				if ( UPLOAD_ERR_NO_FILE === (int) $mf['error'][ $i ] ) {
					continue;
				}
				$res = APriv_Files::store_audio(
					array(
						'name'     => $mf['name'][ $i ],
						'tmp_name' => $mf['tmp_name'][ $i ],
						'error'    => $mf['error'][ $i ],
						'size'     => $mf['size'][ $i ],
					)
				);
				if ( is_wp_error( $res ) ) {
					$failed = true;
				} else {
					$keep[] = $res;
				}
			}
		}
		update_option( 'apriv_music', array_values( $keep ) );
		if ( $failed ) {
			self::back( 'apriv-settings', 'music_error' );
		}

		$old = APriv_Store::file( (int) get_option( 'apriv_cover_image', 0 ) );
		if ( ! empty( $_FILES['cover_image']['name'] ) && UPLOAD_ERR_NO_FILE !== (int) $_FILES['cover_image']['error'] ) {
			$res = APriv_Files::store_upload( $_FILES['cover_image'], 0, 'cover' ); // phpcs:ignore
			if ( is_wp_error( $res ) ) {
				self::back( 'apriv-settings', 'error' );
			}
			if ( $old ) {
				APriv_Files::delete_file( $old );
			}
			update_option( 'apriv_cover_image', $res['id'] );
		} elseif ( $old && ! empty( $_POST['remove_cover'] ) ) {
			APriv_Files::delete_file( $old );
			update_option( 'apriv_cover_image', 0 );
		}
		self::back( 'apriv-settings', 'saved' );
	}

	public static function handle_create_pages() {
		self::check( 'create_pages' );
		APriv_Install::create_pages();
		self::back( 'apriv-settings', 'pages' );
	}
}
