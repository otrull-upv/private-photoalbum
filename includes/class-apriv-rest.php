<?php
defined( 'ABSPATH' ) || exit;

/**
 * API del editor de colaboradores. Se autentica con la cabecera X-Apriv-Token
 * (no con la cookie), de modo que otra web no puede hacer peticiones en su nombre.
 */
class APriv_Rest {

	const NS = 'album-privado/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$auth = array( __CLASS__, 'auth' );
		// Portadas de sección (solo administradores; autenticación por cookie + nonce de WordPress).
		$admin = function () {
			return current_user_can( 'manage_options' ) ? true : new WP_Error( 'apriv_auth', 'No tienes permiso.', array( 'status' => 403 ) );
		};

		$id   = array(
			'id' => array(
				'validate_callback' => function ( $v ) {
					return is_numeric( $v );
				},
			),
		);

		register_rest_route( self::NS, '/me', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'me' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/upload', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'upload' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/pages', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'create_page' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/pages/(?P<id>\d+)', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_page' ), 'permission_callback' => $auth, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'delete_page' ), 'permission_callback' => $auth, 'args' => $id ),
		) );
		register_rest_route( self::NS, '/pages/(?P<id>\d+)/submit', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'submit_page' ), 'permission_callback' => $auth, 'args' => $id ) );
		register_rest_route( self::NS, '/admin/upload', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'admin_upload' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/admin/sections/(?P<id>\d+)', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'admin_save_section' ), 'permission_callback' => $admin, 'args' => $id ) );

		register_rest_route( self::NS, '/pages/(?P<id>\d+)/split', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'split_page' ), 'permission_callback' => $auth, 'args' => $id ) );
		register_rest_route( self::NS, '/admin/pages/(?P<id>\d+)/split', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'admin_split_page' ), 'permission_callback' => $admin, 'args' => $id ) );
		register_rest_route( self::NS, '/pages/(?P<id>\d+)/discard', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'discard_page' ), 'permission_callback' => $auth, 'args' => $id ) );
	}

	/** @var object|null */
	private static $collab = null;

	public static function auth( WP_REST_Request $req ) {
		self::$collab = APriv_Store::collaborator_by_token( (string) $req->get_header( 'x_apriv_token' ) );
		if ( ! self::$collab ) {
			return new WP_Error( 'apriv_auth', 'Enlace no válido o desactivado.', array( 'status' => 403 ) );
		}
		return true;
	}

	/** Página que pertenece al colaborador actual. */
	private static function own_page( WP_REST_Request $req ) {
		$page = APriv_Store::page( (int) $req['id'] );
		if ( ! $page || (int) $page->collaborator_id !== (int) self::$collab->id ) {
			return new WP_Error( 'apriv_page', 'Página no encontrada.', array( 'status' => 404 ) );
		}
		return $page;
	}

	public static function page_out( $p ) {
		$draft = json_decode( (string) $p->draft, true );
		return array(
			'id'          => (int) $p->id,
			'status'      => $p->status,
			'note'        => (string) $p->note,
			'layout'      => is_array( $draft ) ? $draft : APriv_Layout::empty_layout(),
			'hasApproved' => ! empty( $p->approved ),
			'updatedAt'   => $p->updated_at,
		);
	}

	public static function me() {
		$c       = self::$collab;
		$catalog = array();
		foreach ( APriv_Store::files_by_kind( 'catalog_bg' ) as $f ) {
			$catalog[] = (int) $f->id;
		}
		$own_bgs = array();
		foreach ( APriv_Store::files_of( $c->id ) as $f ) {
			if ( 'background' === $f->kind ) {
				$own_bgs[] = (int) $f->id;
			}
		}
		$pages = array_map( array( __CLASS__, 'page_out' ), APriv_Store::pages_of( $c->id ) );
		if ( ! $pages ) {
			$pid   = APriv_Store::add_page( $c->id );
			$pages = array( self::page_out( APriv_Store::page( $pid ) ) );
		}
		return array(
			'name'     => $c->name,
			'pages'    => $pages,
			'catalog'  => $catalog,
			'ownBgs'   => $own_bgs,
			'maxPages' => APriv_Store::max_pages( $c ),
		);
	}

	public static function upload( WP_REST_Request $req ) {
		$kind  = 'background' === $req->get_param( 'kind' ) ? 'background' : 'photo';
		$files = $req->get_file_params();
		$res   = APriv_Files::store_upload( $files['file'] ?? null, self::$collab->id, $kind );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public static function create_page() {
		$max = APriv_Store::max_pages( self::$collab );
		if ( count( APriv_Store::pages_of( self::$collab->id ) ) >= $max ) {
			return new WP_Error( 'apriv_max', sprintf( 'Puedes tener como máximo %d páginas.', $max ), array( 'status' => 400 ) );
		}
		$id = APriv_Store::add_page( self::$collab->id );
		return self::page_out( APriv_Store::page( $id ) );
	}

	public static function save_page( WP_REST_Request $req ) {
		$page = self::own_page( $req );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$layout = APriv_Layout::sanitize( $req->get_param( 'layout' ), self::$collab->id );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}
		$json = wp_json_encode( $layout );
		if ( $json === $page->draft ) {
			return self::page_out( $page ); // Sin cambios.
		}
		$status = ( 'pending' === $page->status ) ? 'pending' : 'draft';
		APriv_Store::update_page(
			$page->id,
			array(
				'draft'      => $json,
				'status'     => $status,
				'updated_at' => APriv_Store::now(),
			)
		);
		APriv_Store::garbage_collect( self::$collab->id );
		return self::page_out( APriv_Store::page( $page->id ) );
	}

	public static function submit_page( WP_REST_Request $req ) {
		$page = self::own_page( $req );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( 'approved' === $page->status ) {
			return self::page_out( $page );
		}
		$layout = json_decode( (string) $page->draft, true );
		if ( empty( $layout['items'] ) ) {
			return new WP_Error( 'apriv_empty', 'Añade al menos una foto o un texto antes de enviar la página.', array( 'status' => 400 ) );
		}
		$was_pending = ( 'pending' === $page->status );
		APriv_Store::update_page(
			$page->id,
			array(
				'status'     => 'pending',
				'note'       => '',
				'updated_at' => APriv_Store::now(),
			)
		);
		if ( ! $was_pending ) {
			self::notify_admin( self::$collab );
		}
		return self::page_out( APriv_Store::page( $page->id ) );
	}

	public static function split_page( WP_REST_Request $req ) {
		$page = self::own_page( $req );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		return self::do_split( $page, $req->get_param( 'layout' ), (array) $req->get_param( 'move' ), false );
	}

	public static function admin_split_page( WP_REST_Request $req ) {
		$page = APriv_Store::page( (int) $req['id'] );
		if ( ! $page ) {
			return new WP_Error( 'apriv_page', 'Página no encontrada.', array( 'status' => 404 ) );
		}
		$raw = $req->get_param( 'layout' );
		APriv_Layout::adopt( $raw, (int) $page->collaborator_id );
		return self::do_split( $page, $raw, (array) $req->get_param( 'move' ), true );
	}

	/**
	 * Separa una página en dos: los elementos de $move (posiciones en la lista de
	 * elementos) pasan a una página nueva justo detrás, con el mismo fondo y sección.
	 * Como colaborador ambas quedan como borrador; como administrador se publican.
	 */
	public static function do_split( $page, $raw, $move, $publish ) {
		$collab = APriv_Store::collaborator( $page->collaborator_id );
		$max    = APriv_Store::max_pages( $collab );
		$have   = count( APriv_Store::pages_of( $page->collaborator_id ) );
		if ( $have >= $max ) {
			return new WP_Error( 'apriv_max', sprintf( 'No se puede separar: ya hay %d páginas y el límite es %d. %s', $have, $max, $publish ? 'Súbelo en Colaboradores → Editar.' : 'Pide a quien organiza el álbum que te deje más páginas, o borra alguna.' ), array( 'status' => 400 ) );
		}
		$clean = APriv_Layout::sanitize( $raw, (int) $page->collaborator_id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$move  = array_flip( array_map( 'intval', $move ) );
		$keep  = array();
		$moved = array();
		foreach ( $clean['items'] as $i => $it ) {
			if ( isset( $move[ $i ] ) ) {
				$moved[] = $it;
			} else {
				$keep[] = $it;
			}
		}
		if ( ! $moved || ! $keep ) {
			return new WP_Error( 'apriv_split', 'Marca al menos un elemento para mover y deja alguno en esta página.', array( 'status' => 400 ) );
		}
		$a    = wp_json_encode( array( 'bg' => $clean['bg'], 'items' => $keep ) );
		$b    = wp_json_encode( array( 'bg' => $clean['bg'], 'items' => $moved ) );
		$now  = APriv_Store::now();
		$new  = APriv_Store::add_page( (int) $page->collaborator_id, (int) $page->id );
		$sort = (int) $page->album_sort;
		if ( $sort ) {
			APriv_Store::shift_album_after( $sort );
		}
		$files = function ( $json ) {
			$ids = APriv_Layout::file_ids( json_decode( $json, true ) );
			return $ids ? ',' . implode( ',', $ids ) . ',' : '';
		};
		if ( $publish ) {
			APriv_Store::update_page( $page->id, array( 'draft' => $a, 'approved' => $a, 'approved_files' => $files( $a ), 'status' => 'approved', 'note' => '', 'updated_at' => $now, 'approved_at' => $now ) );
			APriv_Store::update_page( $new, array( 'draft' => $b, 'approved' => $b, 'approved_files' => $files( $b ), 'status' => 'approved', 'section_id' => (int) $page->section_id, 'album_sort' => $sort ? $sort + 1 : APriv_Store::next_album_sort(), 'updated_at' => $now, 'approved_at' => $now ) );
		} else {
			APriv_Store::update_page( $page->id, array( 'draft' => $a, 'status' => 'pending' === $page->status ? 'pending' : 'draft', 'updated_at' => $now ) );
			APriv_Store::update_page( $new, array( 'draft' => $b, 'status' => 'draft', 'section_id' => (int) $page->section_id, 'album_sort' => $sort ? $sort + 1 : 0, 'updated_at' => $now ) );
		}
		return array(
			'current' => self::page_out( APriv_Store::page( $page->id ) ),
			'new'     => self::page_out( APriv_Store::page( $new ) ),
			'editUrl' => $publish ? admin_url( 'admin.php?page=apriv-pages&edit=' . $new ) : '',
		);
	}

	public static function discard_page( WP_REST_Request $req ) {
		$page = self::own_page( $req );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( empty( $page->approved ) ) {
			return new WP_Error( 'apriv_nothing', 'Esta página no tiene una versión publicada.', array( 'status' => 400 ) );
		}
		APriv_Store::update_page(
			$page->id,
			array(
				'draft'      => $page->approved,
				'status'     => 'approved',
				'note'       => '',
				'updated_at' => APriv_Store::now(),
			)
		);
		return self::page_out( APriv_Store::page( $page->id ) );
	}

	public static function delete_page( WP_REST_Request $req ) {
		$page = self::own_page( $req );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		APriv_Store::delete_page( $page->id );
		APriv_Store::garbage_collect( self::$collab->id );
		return array( 'deleted' => true );
	}

	public static function admin_upload( WP_REST_Request $req ) {
		$kind  = 'background' === $req->get_param( 'kind' ) ? 'section_bg' : 'section';
		$files = $req->get_file_params();
		$res   = APriv_Files::store_upload( $files['file'] ?? null, 0, $kind );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	public static function section_out( $s ) {
		$layout = json_decode( (string) $s->layout, true );
		return array(
			'id'          => (int) $s->id,
			'status'      => 'approved',
			'note'        => '',
			'layout'      => is_array( $layout ) ? $layout : APriv_Layout::empty_layout(),
			'hasApproved' => false,
		);
	}

	public static function admin_save_section( WP_REST_Request $req ) {
		$s = APriv_Store::section( (int) $req['id'] );
		if ( ! $s ) {
			return new WP_Error( 'apriv_section', 'Sección no encontrada.', array( 'status' => 404 ) );
		}
		$raw    = $req->get_param( 'layout' );
		$remap  = APriv_Layout::adopt( $raw, 0, 'section' );
		$layout = APriv_Layout::sanitize( $raw, 0, 'section' );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}
		APriv_Store::update_section( $s->id, array( 'layout' => wp_json_encode( $layout ) ) );
		APriv_Store::gc_section_files();
		$out = self::section_out( APriv_Store::section( $s->id ) );
		if ( $remap ) {
			$out['remap'] = $remap;
		}
		return $out;
	}

	private static function notify_admin( $collab ) {
		$to = get_option( 'apriv_notify_email', get_option( 'admin_email' ) );
		if ( ! is_email( $to ) ) {
			return;
		}
		// En el idioma del administrador que recibe el aviso.
		APriv_I18n::with_lang(
			APriv_I18n::lang_for_email( $to ),
			function () use ( $to, $collab ) {
				$title = get_option( 'apriv_title', __( 'Álbum', 'album-privado' ) );
				return wp_mail(
					$to,
					sprintf( __( '[%1$s] %2$s ha enviado una página para revisar', 'album-privado' ), $title, $collab->name ),
					sprintf( __( '%1$s ha enviado una página del álbum «%2$s».', 'album-privado' ), $collab->name, $title ) . "\n\n"
					. __( 'Puedes revisarla aquí:', 'album-privado' ) . "\n" . admin_url( 'admin.php?page=apriv-review' ) . "\n"
				);
			}
		);
	}
}
