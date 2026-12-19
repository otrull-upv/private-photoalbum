<?php
defined( 'ABSPATH' ) || exit;

/**
 * Importa páginas ya maquetadas desde paquetes ZIP (una página por paquete).
 *
 * Contenido del ZIP:
 *   page.json   { "format": "apriv-page", "version": 1, "key": "viajes-2018-04-roma-1",
 *                 "author": "Óscar", "section": "Viajes",
 *                 "layout": { "bg": { "type": "own", "file": "bg.jpg" }, "items": [ { "type": "photo", "file": "01.jpg", … } ] } }
 *   *.jpg       las imágenes que cita page.json
 *
 * Las páginas entran publicadas. Si se vuelve a importar un paquete con la misma
 * «key», se sustituye la página anterior en lugar de duplicarla.
 */
class APriv_Import {

	const MAX_FILES = 40;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			APriv_Rest::NS,
			'/admin/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' ) ? true : new WP_Error( 'apriv_auth', __( 'No tienes permiso.', 'album-privado' ), array( 'status' => 403 ) );
				},
			)
		);
	}

	private static function fail( $msg, $status = 400 ) {
		return new WP_Error( 'apriv_import', $msg, array( 'status' => $status ) );
	}

	public static function handle( WP_REST_Request $req ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::fail( __( 'El servidor no tiene la extensión ZIP de PHP.', 'album-privado' ), 500 );
		}
		$files = $req->get_file_params();
		$up    = $files['file'] ?? null;
		if ( ! $up || UPLOAD_ERR_OK !== (int) $up['error'] ) {
			$code = $up ? (int) $up['error'] : -1;
			if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
				return self::fail( __( 'El paquete supera el tamaño máximo de subida del servidor (', 'album-privado' ) . size_format( wp_max_upload_size() ) . ').', 413 );
			}
			return self::fail( __( 'No se ha recibido el paquete.', 'album-privado' ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $up['tmp_name'] ) ) {
			return self::fail( __( 'No es un archivo ZIP válido.', 'album-privado' ) );
		}
		$json = $zip->getFromName( 'page.json' );
		$data = $json ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) || 'apriv-page' !== ( $data['format'] ?? '' ) || empty( $data['layout'] ) ) {
			$zip->close();
			return self::fail( __( 'El ZIP no contiene una página del álbum (page.json).', 'album-privado' ) );
		}

		// Autor (colaborador) y sección: se reutilizan si ya existen.
		$author  = sanitize_text_field( $req->get_param( 'author' ) ? $req->get_param( 'author' ) : ( $data['author'] ?? 'Importado' ) );
		$section = sanitize_text_field( $req->get_param( 'section' ) ? $req->get_param( 'section' ) : ( $data['section'] ?? '' ) );
		$collab  = self::collaborator( $author );
		$sec_id  = $section ? self::section( $section ) : 0;

		// Extrae y guarda las imágenes citadas.
		$layout = $data['layout'];
		$map    = array();
		$tmpdir = trailingslashit( get_temp_dir() ) . 'apriv-import-' . wp_generate_password( 8, false, false );
		wp_mkdir_p( $tmpdir );
		$need = array();
		if ( ! empty( $layout['bg']['file'] ) ) {
			$need[ $layout['bg']['file'] ] = 'background';
		}
		foreach ( (array) ( $layout['items'] ?? array() ) as $it ) {
			if ( 'photo' === ( $it['type'] ?? '' ) && ! empty( $it['file'] ) ) {
				$need[ $it['file'] ] = 'photo';
			}
		}
		if ( count( $need ) > self::MAX_FILES ) {
			$zip->close();
			return self::fail( __( 'Demasiadas imágenes en una sola página.', 'album-privado' ) );
		}
		$error = null;
		foreach ( $need as $name => $kind ) {
			$name  = (string) $name;
			$bytes = ( false === strpos( $name, '..' ) ) ? $zip->getFromName( $name ) : false;
			if ( false === $bytes ) {
				$error = __( 'Falta la imagen «', 'album-privado' ) . $name . __( '» en el paquete.', 'album-privado' );
				break;
			}
			$path = $tmpdir . '/' . md5( $name ) . '.img';
			file_put_contents( $path, $bytes );
			$res = APriv_Files::store_upload(
				array(
					'tmp_name' => $path,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $bytes ),
					'name'     => basename( $name ),
				),
				$collab->id,
				$kind,
				true
			);
			wp_delete_file( $path );
			if ( is_wp_error( $res ) ) {
				$error = '«' . $name . '»: ' . $res->get_error_message();
				break;
			}
			$map[ $name ] = (int) $res['id'];
		}
		$zip->close();
		@rmdir( $tmpdir ); // phpcs:ignore
		if ( $error ) {
			foreach ( $map as $fid ) {
				$f = APriv_Store::file( $fid );
				if ( $f ) {
					APriv_Files::delete_file( $f );
				}
			}
			return self::fail( $error );
		}

		// Sustituye referencias a ficheros por IDs y valida como cualquier otra página.
		if ( ! empty( $layout['bg']['file'] ) ) {
			$layout['bg']['fileId'] = $map[ $layout['bg']['file'] ];
			$layout['bg']['type']   = 'own';
		}
		foreach ( $layout['items'] as &$it ) {
			if ( ! empty( $it['file'] ) && isset( $map[ $it['file'] ] ) ) {
				$it['fileId'] = $map[ $it['file'] ];
			}
		}
		unset( $it );
		$clean = APriv_Layout::sanitize( $layout, $collab->id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$json  = wp_json_encode( $clean );
		$ids   = APriv_Layout::file_ids( $clean );
		$key   = sanitize_key( $data['key'] ?? '' );
		$keys  = (array) get_option( 'apriv_import_keys', array() );
		$prev  = ( $key && ! empty( $keys[ $key ] ) ) ? APriv_Store::page( (int) $keys[ $key ] ) : null;
		$row   = array(
			'draft'          => $json,
			'approved'       => $json,
			'approved_files' => $ids ? ',' . implode( ',', $ids ) . ',' : '',
			'status'         => 'approved',
			'note'           => '',
			'section_id'     => $sec_id,
			'updated_at'     => APriv_Store::now(),
			'approved_at'    => APriv_Store::now(),
		);
		if ( $prev ) {
			APriv_Store::update_page( $prev->id, $row );
			$page_id  = (int) $prev->id;
			$replaced = true;
			APriv_Store::garbage_collect( (int) $prev->collaborator_id, 0 );
		} else {
			$page_id          = APriv_Store::add_page( $collab->id );
			$row['album_sort'] = APriv_Store::next_album_sort();
			APriv_Store::update_page( $page_id, $row );
			$replaced = false;
		}
		if ( $key ) {
			$keys[ $key ] = $page_id;
			update_option( 'apriv_import_keys', $keys, false );
		}
		return array(
			'page'     => $page_id,
			'title'    => sanitize_text_field( $data['title'] ?? '' ),
			'photos'   => count( $map ),
			'replaced' => $replaced,
		);
	}

	private static function collaborator( $name ) {
		foreach ( APriv_Store::collaborators() as $c ) {
			if ( 0 === strcasecmp( $c->name, $name ) ) {
				return $c;
			}
		}
		return APriv_Store::collaborator( APriv_Store::add_collaborator( $name, '' ) );
	}

	private static function section( $title ) {
		foreach ( APriv_Store::sections() as $s ) {
			if ( 0 === strcasecmp( $s->title, $title ) ) {
				return (int) $s->id;
			}
		}
		return APriv_Store::add_section( $title );
	}
}
