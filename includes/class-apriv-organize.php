<?php
defined( 'ABSPATH' ) || exit;

/**
 * Álbum privado → Organizar: secciones, portadas intermedias y orden de las páginas.
 */
class APriv_Organize {

	const SLUG = 'apriv-organize';

	private static $styles = array(
		'text'   => 'Título y texto',
		'image'  => 'Imagen propia',
		'design' => 'Diseño en el editor',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_apriv_organize', array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	public static function menu() {
		add_submenu_page( 'apriv-review', __( 'Organizar el álbum', 'album-privado' ), __( 'Organizar', 'album-privado' ), APriv_Admin::CAP, self::SLUG, array( __CLASS__, 'page' ), 1 );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		if ( isset( $_GET['design'] ) ) {
			wp_enqueue_style( 'apriv-cropper' );
			wp_enqueue_script( 'apriv-editor' );
		} else {
			wp_enqueue_script( 'apriv-organize', APRIV_URL . 'assets/js/apriv-organize.js', array(), APRIV_VERSION, true );
		}
	}

	/* ---------------- Pantallas ---------------- */

	public static function page() {
		if ( isset( $_GET['design'] ) ) {
			self::designer( absint( $_GET['design'] ) );
			return;
		}
		$sections = APriv_Store::sections();
		$by_sec   = array( 0 => array() );
		foreach ( $sections as $s ) {
			$by_sec[ (int) $s->id ] = array();
		}
		foreach ( APriv_Store::approved_pages() as $p ) {
			$by_sec[ (int) $p->section ][] = $p;
		}

		echo __( '<div class="wrap apriv-admin apriv-org"><h1>Organizar el álbum</h1>', 'album-privado' );
		self::notice();
		echo __( '<p class="description">Crea secciones, ponles una portada intermedia y coloca las páginas publicadas arrastrándolas (o con las flechas y el desplegable). Las secciones sin páginas no se muestran en el álbum. Las páginas que apruebes a partir de ahora llegan a «Sin sección».</p>', 'album-privado' );

		// Importar páginas ya maquetadas (paquetes ZIP).
		echo __( '<details class="apriv-org-import"><summary>📦 Importar páginas desde paquetes ZIP</summary>', 'album-privado' );
		echo '<div class="apriv-imp" data-rest="' . esc_attr( esc_url_raw( rest_url( APriv_Rest::NS . '/admin/import' ) ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">';
		echo __( '<p class="description">Selecciona uno o varios paquetes (.zip, una página cada uno). Entran ya publicados, a nombre del autor indicado y dentro de la sección indicada (se crean si no existen). Si vuelves a importar el mismo paquete, se sustituye la página en vez de duplicarla. Tamaño máximo por paquete en este servidor: <strong>', 'album-privado' ) . esc_html( size_format( wp_max_upload_size() ) ) . '</strong>.</p>';
		echo __( '<p><label>Autor <input type="text" class="apriv-imp-author" value="Óscar"></label> &nbsp; <label>Sección <input type="text" class="apriv-imp-section" value="Viajes"></label></p>', 'album-privado' );
		echo __( '<p><input type="file" class="apriv-imp-files" accept=".zip,application/zip" multiple> <button type="button" class="button button-primary apriv-imp-go">Importar</button></p>', 'album-privado' );
		echo '<ol class="apriv-imp-log"></ol></div></details>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" id="apriv-org-form">';
		echo '<input type="hidden" name="action" value="apriv_organize"><input type="hidden" name="order" id="apriv-org-order" value="">';
		wp_nonce_field( 'apriv_organize' );

		echo __( '<div class="apriv-org-add"><input type="text" name="new_section" placeholder="Nombre de la nueva sección (p. ej. «La familia»)" class="regular-text"> ', 'album-privado' );
		echo __( '<button type="submit" name="do" value="add" class="button">Añadir sección</button></div>', 'album-privado' );

		echo '<div id="apriv-org-sections">';
		foreach ( $sections as $s ) {
			self::section_block( $s, $by_sec[ (int) $s->id ], $sections );
		}
		echo '</div>';

		// Páginas sin sección.
		echo __( '<div class="apriv-org-section apriv-org-unassigned" data-id="0"><div class="apriv-org-head"><h2>Sin sección</h2><span class="apriv-muted">Se muestran al final del álbum, sin portada intermedia.</span></div>', 'album-privado' );
		self::page_list( 0, $by_sec[0], $sections );
		echo '</div>';

		echo __( '<p class="submit apriv-org-save"><button type="submit" name="do" value="save" class="button button-primary button-hero">Guardar organización</button></p>', 'album-privado' );
		echo '</form></div>';
	}

	private static function notice() {
		$msgs = array(
			'saved'   => __( 'Organización guardada.', 'album-privado' ),
			'added'   => __( 'Sección añadida.', 'album-privado' ),
			'deleted' => __( 'Sección eliminada; sus páginas han pasado a «Sin sección».', 'album-privado' ),
			'error'   => __( 'No se ha podido guardar la imagen de portada. Usa JPG, PNG o WEBP de menos de 10 MB.', 'album-privado' ),
		);
		$m = isset( $_GET['apriv_msg'] ) ? sanitize_key( $_GET['apriv_msg'] ) : '';
		if ( isset( $msgs[ $m ] ) ) {
			echo '<div class="notice ' . ( 'error' === $m ? 'notice-warning' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $msgs[ $m ] ) . '</p></div>';
		}
	}

	private static function section_block( $s, $pages, $sections ) {
		$id   = (int) $s->id;
		$name = 'sec[' . $id . ']';
		echo '<div class="apriv-org-section" data-id="' . $id . '">';
		echo '<div class="apriv-org-head">';
		echo __( '<span class="apriv-org-grip" title="Arrastra para mover la sección">⠿</span>', 'album-privado' );
		echo __( '<input type="text" class="apriv-org-title" name="', 'album-privado' ) . esc_attr( $name ) . __( '[title]" value="', 'album-privado' ) . esc_attr( $s->title ) . __( '" placeholder="Nombre de la sección">', 'album-privado' );
		echo '<span class="apriv-muted">' . count( $pages ) . ( 1 === count( $pages ) ? __( ' página', 'album-privado' ) : __( ' páginas', 'album-privado' ) ) . '</span>';
		echo __( '<span class="apriv-org-sec-tools"><button type="button" class="button button-small apriv-sec-up" title="Subir sección">↑</button> <button type="button" class="button button-small apriv-sec-down" title="Bajar sección">↓</button> ', 'album-privado' );
		echo '<button type="submit" name="do" value="delete:' . $id . __( '" class="button button-small button-link-delete" onclick="return confirm(\'¿Eliminar la sección? Sus páginas no se borran: pasan a «Sin sección».\')">Eliminar</button></span>', 'album-privado' );
		echo '</div>';

		// Portada intermedia.
		echo __( '<div class="apriv-org-cover"><div class="apriv-org-cover-fields"><strong>Portada intermedia</strong><div class="apriv-org-styles">', 'album-privado' );
		foreach ( self::$styles as $k => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( $name ) . '[style]" value="' . esc_attr( $k ) . '" ' . checked( $s->style, $k, false ) . '> ' . esc_html( __( $label, 'album-privado' ) ) . '</label>';
		}
		echo '</div>';
		echo __( '<textarea name="', 'album-privado' ) . esc_attr( $name ) . __( '[text]" rows="2" class="large-text" placeholder="Texto bajo el título (opcional). En «Diseño en el editor» no se usa.">', 'album-privado' ) . esc_textarea( (string) $s->text ) . __( '</textarea>', 'album-privado' );
		echo '<div class="apriv-org-when apriv-org-when-image">';
		if ( $s->image_id && APriv_Store::file( $s->image_id ) ) {
			echo '<img class="apriv-org-img" src="' . esc_url( APriv_Files::base_url() . (int) $s->image_id ) . '" alt=""> <label><input type="checkbox" name="' . esc_attr( $name ) . __( '[remove_img]" value="1"> Quitar imagen</label><br>', 'album-privado' );
		}
		echo '<input type="file" name="sec_img_' . $id . __( '" accept="image/jpeg,image/png,image/webp"> <span class="apriv-muted">Apaisada, ~2400 × 1600 px. El título y el texto van encima.</span></div>', 'album-privado' );
		echo '<div class="apriv-org-when apriv-org-when-design"><button type="submit" name="do" value="design:' . $id . __( '" class="button">✏️ Diseñar la portada</button> <span class="apriv-muted">Guarda los cambios y abre el editor con fotos, textos y fondo.</span></div>', 'album-privado' );
		echo '</div>';
		if ( 'design' === $s->style ) {
			echo '<div class="apriv-preview apriv-org-cover-prev" data-layout="' . esc_attr( (string) $s->layout ) . '"></div>';
		}
		echo '</div>';

		self::page_list( $id, $pages, $sections );
		echo '</div>';
	}

	private static function page_list( $sec_id, $pages, $sections ) {
		echo '<ol class="apriv-org-list" data-section="' . (int) $sec_id . '">';
		foreach ( $pages as $p ) {
			echo '<li class="apriv-org-page" draggable="true" data-id="' . (int) $p->id . '">';
			echo '<div class="apriv-preview" data-layout="' . esc_attr( (string) $p->approved ) . '"></div>';
			echo '<div class="apriv-org-meta"><strong>' . esc_html( $p->author ) . '</strong>';
			if ( 'approved' !== $p->status ) {
				echo __( ' <span class="apriv-badge" title="El colaborador tiene cambios sin aprobar">cambios</span>', 'album-privado' );
			}
			echo ' <a class="apriv-org-editlink" href="' . esc_url( admin_url( 'admin.php?page=apriv-pages&edit=' . (int) $p->id ) ) . __( '">✏️ Editar</a>', 'album-privado' );
			echo '</div><div class="apriv-org-ctrl">';
			echo __( '<button type="button" class="button button-small apriv-pg-up" title="Antes">←</button>', 'album-privado' );
			echo __( '<select class="apriv-pg-sec" title="Mover a otra sección">', 'album-privado' );
			foreach ( $sections as $s ) {
				echo '<option value="' . (int) $s->id . '" ' . selected( (int) $s->id, (int) $sec_id, false ) . '>' . esc_html( $s->title ? $s->title : __( '(sin nombre)', 'album-privado' ) ) . '</option>';
			}
			echo '<option value="0" ' . selected( 0, (int) $sec_id, false ) . __( '>Sin sección</option></select>', 'album-privado' );
			echo __( '<button type="button" class="button button-small apriv-pg-down" title="Después">→</button>', 'album-privado' );
			echo '</div></li>';
		}
		echo __( '<li class="apriv-org-empty">Arrastra páginas aquí</li>', 'album-privado' );
		echo '</ol>';
	}

	/** Editor scrapbook para la portada de una sección. */
	private static function designer( $id ) {
		$s = APriv_Store::section( $id );
		echo '<div class="wrap apriv-admin apriv-org-design">';
		echo '<p><a href="' . esc_url( self::url() ) . __( '">← Volver a Organizar</a></p>', 'album-privado' );
		if ( ! $s ) {
			echo __( '<p>Sección no encontrada.</p></div>', 'album-privado' );
			return;
		}
		echo __( '<h1>Portada de la sección «', 'album-privado' ) . esc_html( $s->title ) . '»</h1>';
		$catalog = array();
		foreach ( APriv_Store::files_by_kind( 'catalog_bg' ) as $f ) {
			$catalog[] = (int) $f->id;
		}
		$own = array();
		foreach ( APriv_Store::files_by_kind( 'section_bg' ) as $f ) {
			$own[] = (int) $f->id;
		}
		$config = array_merge(
			APriv_Layout::js_config(),
			array(
				'mode'       => 'section',
				'savePath'   => '/admin/sections/',
				'uploadPath' => '/admin/upload',
				'hello'      => __( 'Diseña la portada como una página más: fotos, textos y fondo. Se guarda sola.', 'album-privado' ),
				'backLabel'  => __( '← Volver a Organizar', 'album-privado' ),
				'rest'      => esc_url_raw( rest_url( APriv_Rest::NS ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'fileBase'  => APriv_Files::base_url(),
				'title'     => $s->title,
				'backUrl'   => self::url(),
				'maxUpload' => APriv_Files::MAX_BYTES,
				'me'        => array(
					'name'     => '',
					'pages'    => array( APriv_Rest::section_out( $s ) ),
					'catalog'  => $catalog,
					'ownBgs'   => $own,
					'maxPages' => 1,
				),
			)
		);
		echo __( '<div id="apriv-editor" class="apriv apriv-editor"><p class="apriv-loading">Cargando…</p></div>', 'album-privado' );
		echo '<script type="application/json" id="apriv-editor-config">' . APriv_Front::json( $config ) . '</script>';
		echo '</div>';
	}

	/* ---------------- Guardar ---------------- */

	public static function handle() {
		if ( ! current_user_can( APriv_Admin::CAP ) ) {
			wp_die( __( 'No tienes permiso.', 'album-privado' ) );
		}
		check_admin_referer( 'apriv_organize' );

		$order = json_decode( wp_unslash( $_POST['order'] ?? '' ), true );
		$secs  = isset( $_POST['sec'] ) && is_array( $_POST['sec'] ) ? wp_unslash( $_POST['sec'] ) : array(); // phpcs:ignore
		$msg   = 'saved';

		// Datos de cada sección.
		foreach ( APriv_Store::sections() as $s ) {
			$id = (int) $s->id;
			if ( ! isset( $secs[ $id ] ) || ! is_array( $secs[ $id ] ) ) {
				continue;
			}
			$in    = $secs[ $id ];
			$style = sanitize_key( $in['style'] ?? 'text' );
			$data  = array(
				'title' => sanitize_text_field( $in['title'] ?? '' ),
				'text'  => sanitize_textarea_field( $in['text'] ?? '' ),
				'style' => isset( self::$styles[ $style ] ) ? $style : 'text',
			);
			$file = $_FILES[ 'sec_img_' . $id ] ?? null; // phpcs:ignore
			if ( $file && ! empty( $file['name'] ) && UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
				$res = APriv_Files::store_upload( $file, 0, 'section_img' );
				if ( is_wp_error( $res ) ) {
					$msg = 'error';
				} else {
					$data['image_id'] = $res['id'];
				}
			} elseif ( ! empty( $in['remove_img'] ) ) {
				$data['image_id'] = 0;
			}
			APriv_Store::update_section( $id, $data );
		}

		// Orden de secciones y páginas (lo calcula el JS a partir de lo que ves en pantalla).
		if ( is_array( $order ) ) {
			foreach ( (array) ( $order['sections'] ?? array() ) as $i => $sid ) {
				APriv_Store::update_section( absint( $sid ), array( 'sort' => $i + 1 ) );
			}
			$valid = array( 0 => true );
			foreach ( APriv_Store::sections() as $s ) {
				$valid[ (int) $s->id ] = true;
			}
			foreach ( (array) ( $order['pages'] ?? array() ) as $i => $row ) {
				$pid = absint( $row['id'] ?? 0 );
				$sid = absint( $row['s'] ?? 0 );
				if ( $pid && isset( $valid[ $sid ] ) && APriv_Store::page( $pid ) ) {
					APriv_Store::update_page(
						$pid,
						array(
							'section_id' => $sid,
							'album_sort' => $i + 1,
						)
					);
				}
			}
		}

		$do = sanitize_text_field( wp_unslash( $_POST['do'] ?? 'save' ) );
		if ( 'add' === $do ) {
			$title = sanitize_text_field( wp_unslash( $_POST['new_section'] ?? '' ) );
			APriv_Store::add_section( '' !== $title ? $title : __( 'Nueva sección', 'album-privado' ) );
			$msg = 'added';
		} elseif ( 0 === strpos( $do, 'delete:' ) ) {
			APriv_Store::delete_section( absint( substr( $do, 7 ) ) );
			$msg = 'deleted';
		} elseif ( 0 === strpos( $do, 'design:' ) ) {
			$sid = absint( substr( $do, 7 ) );
			APriv_Store::update_section( $sid, array( 'style' => 'design' ) );
			wp_safe_redirect( self::url( array( 'design' => $sid ) ) );
			exit;
		}
		APriv_Store::gc_section_files();
		wp_safe_redirect( self::url( array( 'apriv_msg' => $msg ) ) );
		exit;
	}
}
