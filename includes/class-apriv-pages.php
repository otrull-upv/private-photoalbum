<?php
defined( 'ABSPATH' ) || exit;

/**
 * Álbum privado → Páginas: el administrador ve y edita cualquier página de cualquier colaborador.
 * Al guardar desde aquí, el cambio se publica directamente.
 */
class APriv_Pages_Admin {

	const SLUG = 'apriv-pages';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 21 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_apriv_admin_add_page', array( __CLASS__, 'handle_add' ) );
	}

	/** Nueva página para un colaborador (dentro de su límite) y directo al editor. */
	public static function handle_add() {
		if ( ! current_user_can( APriv_Admin::CAP ) ) {
			wp_die( __( 'No tienes permiso.', 'album-privado' ) );
		}
		check_admin_referer( 'apriv_admin_add_page' );
		$c = APriv_Store::collaborator( absint( $_POST['collab'] ?? 0 ) );
		if ( ! $c ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}
		if ( count( APriv_Store::pages_of( $c->id ) ) >= APriv_Store::max_pages( $c ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&apriv_msg=limit&c=' . (int) $c->id ) );
			exit;
		}
		$id = APriv_Store::add_page( $c->id );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&edit=' . $id ) );
		exit;
	}

	public static function menu() {
		add_submenu_page( 'apriv-review', __( 'Páginas del álbum', 'album-privado' ), __( 'Páginas', 'album-privado' ), APriv_Admin::CAP, self::SLUG, array( __CLASS__, 'page' ), 2 );
	}

	public static function assets( $hook ) {
		if ( false !== strpos( (string) $hook, self::SLUG ) && isset( $_GET['edit'] ) ) {
			wp_enqueue_style( 'apriv-cropper' );
			wp_enqueue_script( 'apriv-editor' );
		}
	}

	/* ---------------- REST ---------------- */

	public static function routes() {
		$admin = function () {
			return current_user_can( 'manage_options' ) ? true : new WP_Error( 'apriv_auth', __( 'No tienes permiso.', 'album-privado' ), array( 'status' => 403 ) );
		};
		$id    = array(
			'id' => array(
				'validate_callback' => function ( $v ) {
					return is_numeric( $v );
				},
			),
		);
		register_rest_route( APriv_Rest::NS, '/admin/pages/(?P<id>\d+)', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => $admin, 'args' => $id ) );
		register_rest_route( APriv_Rest::NS, '/admin/pages/(?P<id>\d+)/upload', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'upload' ), 'permission_callback' => $admin, 'args' => $id ) );
	}

	public static function upload( WP_REST_Request $req ) {
		$p = APriv_Store::page( (int) $req['id'] );
		if ( ! $p ) {
			return new WP_Error( 'apriv_page', __( 'Página no encontrada.', 'album-privado' ), array( 'status' => 404 ) );
		}
		$kind  = 'background' === $req->get_param( 'kind' ) ? 'background' : 'photo';
		$files = $req->get_file_params();
		// Las fotos quedan a nombre del colaborador dueño de la página.
		$res = APriv_Files::store_upload( $files['file'] ?? null, (int) $p->collaborator_id, $kind );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public static function save( WP_REST_Request $req ) {
		$p = APriv_Store::page( (int) $req['id'] );
		if ( ! $p ) {
			return new WP_Error( 'apriv_page', __( 'Página no encontrada.', 'album-privado' ), array( 'status' => 404 ) );
		}
		$raw    = $req->get_param( 'layout' );
		$remap  = APriv_Layout::adopt( $raw, (int) $p->collaborator_id );
		$layout = APriv_Layout::sanitize( $raw, (int) $p->collaborator_id );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}
		$json = wp_json_encode( $layout );
		$ids  = APriv_Layout::file_ids( $layout );
		APriv_Store::update_page(
			$p->id,
			array(
				'draft'          => $json,
				'approved'       => $json,
				'approved_files' => $ids ? ',' . implode( ',', $ids ) . ',' : '',
				'status'         => 'approved',
				'note'           => '',
				'album_sort'     => (int) $p->album_sort ? (int) $p->album_sort : APriv_Store::next_album_sort(),
				'updated_at'     => APriv_Store::now(),
				'approved_at'    => APriv_Store::now(),
			)
		);
		APriv_Store::garbage_collect( (int) $p->collaborator_id );
		$out = array(
			'id'          => (int) $p->id,
			'status'      => 'approved',
			'note'        => '',
			'hasApproved' => false,
		);
		if ( $remap ) {
			$out['remap'] = $remap;
		}
		return $out;
	}

	/* ---------------- Pantallas ---------------- */

	public static function page() {
		if ( isset( $_GET['edit'] ) ) {
			self::editor( absint( $_GET['edit'] ) );
			return;
		}
		$sections = array();
		foreach ( APriv_Store::sections() as $s ) {
			$sections[ (int) $s->id ] = $s->title;
		}
		$labels = array(
			'draft'    => __( 'Borrador', 'album-privado' ),
			'pending'  => __( 'Pendiente de revisión', 'album-privado' ),
			'approved' => __( 'Publicada', 'album-privado' ),
			'rejected' => __( 'Devuelta', 'album-privado' ),
		);
		echo __( '<div class="wrap apriv-admin"><h1>Páginas del álbum</h1>', 'album-privado' );
		echo __( '<p class="description">Todas las páginas de todos los colaboradores. Como administrador puedes editar cualquiera: lo que guardes se publica directamente en el álbum.</p>', 'album-privado' );
		if ( isset( $_GET['apriv_msg'] ) && 'limit' === $_GET['apriv_msg'] ) {
			echo __( '<div class="notice notice-warning is-dismissible"><p>Ese colaborador ya tiene todas las páginas que le permite su límite. Puedes subirlo en <a href="', 'album-privado' ) . esc_url( admin_url( 'admin.php?page=apriv-collaborators' ) ) . __( '">Colaboradores → Editar</a>.</p></div>', 'album-privado' );
		}
		$any = false;
		foreach ( APriv_Store::collaborators() as $c ) {
			$pages = APriv_Store::pages_of( $c->id );
			$any   = true;
			$lim   = APriv_Store::max_pages( $c );
			echo '<h2 class="apriv-pages-h">' . esc_html( $c->name ) . ' <span class="apriv-muted">(' . esc_html( sprintf( __( '%1$d de %2$d', 'album-privado' ), count( $pages ), (int) $lim ) ) . ')</span> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="apriv-inline"><input type="hidden" name="action" value="apriv_admin_add_page"><input type="hidden" name="collab" value="' . (int) $c->id . '">';
			wp_nonce_field( 'apriv_admin_add_page' );
			$full = count( $pages ) >= $lim;
			echo '<button type="submit" class="button button-small"' . ( $full ? __( ' disabled title="Ha llegado a su límite de páginas"', 'album-privado' ) : '' ) . __( '>＋ Nueva página</button></form></h2><div class="apriv-grid">', 'album-privado' );
			if ( ! $pages ) {
				echo __( '<p class="apriv-muted">Sin páginas todavía.</p>', 'album-privado' );
			}
			foreach ( $pages as $i => $p ) {
				$shown = $p->approved ? $p->approved : $p->draft;
				echo '<div class="apriv-card apriv-card-small">';
				echo '<div class="apriv-preview" data-layout="' . esc_attr( (string) $shown ) . '"></div>';
				echo __( '<p><strong>Página ', 'album-privado' ) . ( $i + 1 ) . '</strong> · ' . esc_html( $labels[ $p->status ] ?? $p->status );
				if ( $p->approved && isset( $sections[ (int) $p->section_id ] ) ) {
					echo ' · ' . esc_html( $sections[ (int) $p->section_id ] );
				}
				echo '</p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&edit=' . (int) $p->id ) ) . __( '">✏️ Editar</a></div>', 'album-privado' );
			}
			echo '</div>';
		}
		if ( ! $any ) {
			echo __( '<p>Todavía no hay páginas.</p>', 'album-privado' );
		}
		echo '</div>';
	}

	private static function editor( $id ) {
		$p = APriv_Store::page( $id );
		echo '<div class="wrap apriv-admin apriv-org-design">';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . __( '">← Volver a Páginas</a></p>', 'album-privado' );
		if ( ! $p ) {
			echo __( '<p>Página no encontrada.</p></div>', 'album-privado' );
			return;
		}
		$c   = APriv_Store::collaborator( $p->collaborator_id );
		$pos = 1 + array_search( (int) $p->id, array_map( 'intval', wp_list_pluck( APriv_Store::pages_of( $p->collaborator_id ), 'id' ) ), true );
		echo '<h1>' . esc_html( sprintf( __( 'Página %1$d de %2$s', 'album-privado' ), (int) $pos, $c ? $c->name : '¿?' ) ) . '</h1>';

		// Se edita la versión que se ve en el álbum (o el borrador si nunca se publicó).
		$json = $p->approved ? $p->approved : $p->draft;
		if ( $p->approved && $p->draft !== $p->approved && 'approved' !== $p->status ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $c ? $c->name : __( 'El colaborador', 'album-privado' ) ) . __( ' tiene cambios en esta página que aún no has aprobado. Aquí editas la versión publicada; si guardas, se descartan sus cambios pendientes. Si prefieres verlos antes, ve a <a href="', 'album-privado' ) . esc_url( admin_url( 'admin.php?page=apriv-review' ) ) . __( '">Revisión</a>.</p></div>', 'album-privado' );
		} elseif ( ! $p->approved ) {
			echo __( '<div class="notice notice-info"><p>Esta página aún no está publicada. Si la guardas desde aquí, quedará publicada en el álbum.</p></div>', 'album-privado' );
		}
		$layout  = json_decode( (string) $json, true );
		$catalog = array();
		foreach ( APriv_Store::files_by_kind( 'catalog_bg' ) as $f ) {
			$catalog[] = (int) $f->id;
		}
		$own = array();
		foreach ( APriv_Store::files_of( $p->collaborator_id ) as $f ) {
			if ( 'background' === $f->kind ) {
				$own[] = (int) $f->id;
			}
		}
		$config = array_merge(
			APriv_Layout::js_config(),
			array(
				'mode'       => 'adminpage',
				'rest'       => esc_url_raw( rest_url( APriv_Rest::NS ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'fileBase'   => APriv_Files::base_url(),
				'title'      => get_option( 'apriv_title', __( 'Álbum', 'album-privado' ) ),
				'savePath'   => '/admin/pages/',
				'uploadPath' => '/admin/pages/' . (int) $p->id . '/upload',
				'hello'      => __( 'Editas como administrador: los cambios se guardan solos y se publican en el álbum.', 'album-privado' ),
				'backUrl'    => admin_url( 'admin.php?page=' . self::SLUG ),
				'backLabel'  => __( '← Volver a Páginas', 'album-privado' ),
				'maxUpload'  => APriv_Files::MAX_BYTES,
				'me'         => array(
					'name'     => $c ? $c->name : '',
					'pages'    => array(
						array(
							'id'          => (int) $p->id,
							'status'      => 'approved',
							'note'        => '',
							'layout'      => is_array( $layout ) ? $layout : APriv_Layout::empty_layout(),
							'hasApproved' => false,
						),
					),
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
}
