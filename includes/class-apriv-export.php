<?php
defined( 'ABSPATH' ) || exit;

/**
 * Álbum privado → Exportar: copia de seguridad, restauración, PDF / JPG y álbum sin conexión.
 *
 * Copia de seguridad (.zip):
 *   backup.json   tablas (colaboradores, páginas, secciones, ficheros) y ajustes
 *   files/…       las imágenes tal como están guardadas
 * Al restaurar se sustituye todo el álbum por el de la copia (los ID se conservan,
 * así que los enlaces de los colaboradores siguen funcionando).
 */
class APriv_Export {

	const SLUG    = 'apriv-export';
	const FORMAT  = 'apriv-backup';
	const VERSION = 1;

	private static $options = array( 'apriv_title', 'apriv_welcome', 'apriv_max_pages', 'apriv_cover_style', 'apriv_cover_text', 'apriv_cover_image', 'apriv_show_authors', 'apriv_import_keys', 'apriv_music', 'apriv_music_autoplay', 'apriv_slide_seconds', 'apriv_lt_enabled', 'apriv_lt_url' );

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 22 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'admin_post_apriv_backup', array( __CLASS__, 'download_backup' ) );
		add_action( 'admin_post_apriv_offline', array( __CLASS__, 'download_offline' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function menu() {
		add_submenu_page( 'apriv-review', __( 'Exportar y copia de seguridad', 'album-privado' ), __( 'Exportar', 'album-privado' ), APriv_Admin::CAP, self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_script( 'apriv-jspdf', APRIV_URL . 'assets/vendor/jspdf.umd.min.js', array(), '2.5.2', true );
		wp_enqueue_script( 'apriv-jszip', APRIV_URL . 'assets/vendor/jszip.min.js', array(), '3.10.1', true );
		wp_enqueue_script( 'apriv-export', APRIV_URL . 'assets/js/apriv-export.js', array( 'apriv-render', 'apriv-jspdf', 'apriv-jszip' ), APRIV_VERSION, true );
	}

	/* ---------------- Datos del álbum (como los ve el destinatario) ---------------- */

	public static function album_payload() {
		$pages = APriv_Front::album_data();
		return array_merge(
			APriv_Layout::js_config(),
			array(
				'title'    => get_option( 'apriv_title', __( 'Álbum', 'album-privado' ) ),
				'pages'    => $pages,
				'cover'    => APriv_Front::cover_data( $pages ),
				'sections' => APriv_Front::sections_data( $pages ),
				'music'         => APriv_Front::music_data(),
				'musicAutoplay' => (int) get_option( 'apriv_music_autoplay', 1 ),
				'slideSeconds'  => (int) get_option( 'apriv_slide_seconds', 8 ),
			)
		);
	}

	/** IDs de todos los ficheros que necesita el álbum publicado. */
	private static function payload_files( $data ) {
		$ids = array();
		foreach ( $data['pages'] as $p ) {
			$ids = array_merge( $ids, APriv_Layout::file_ids( $p['layout'] ) );
		}
		foreach ( $data['sections'] as $s ) {
			$ids = array_merge( $ids, APriv_Layout::file_ids( $s['layout'] ) );
			if ( $s['image'] ) {
				$ids[] = (int) $s['image'];
			}
		}
		$ids = array_merge( $ids, $data['cover']['photos'] );
		foreach ( $data['music'] as $t ) {
			$ids[] = (int) $t['id'];
		}
		if ( $data['cover']['image'] ) {
			$ids[] = (int) $data['cover']['image'];
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/* ---------------- Pantalla ---------------- */

	public static function page() {
		$data  = self::album_payload();
		$count = count( $data['pages'] );
		echo __( '<div class="wrap apriv-admin apriv-export"><h1>Exportar y copia de seguridad</h1>', 'album-privado' );
		if ( isset( $_GET['apriv_msg'] ) && 'restored' === $_GET['apriv_msg'] ) {
			echo __( '<div class="notice notice-success is-dismissible"><p>Álbum restaurado desde la copia de seguridad.</p></div>', 'album-privado' );
		}

		// PDF / JPG
		echo __( '<div class="apriv-card"><h2>📕 PDF o imágenes para imprimir</h2>', 'album-privado' );
		echo __( '<p>Genera el álbum publicado (', 'album-privado' ) . (int) $count . __( ' páginas, más la portada y las portadas de sección) en tu navegador. Puede tardar un par de minutos; no cierres la pestaña mientras tanto.</p>', 'album-privado' );
		echo __( '<p><label>Formato <select class="apriv-exp-size">', 'album-privado' );
		echo __( '<option value="book">Fotolibro 30 × 20 cm (3:2, sin bordes)</option>', 'album-privado' );
		echo __( '<option value="a4">A4 apaisado (con margen blanco)</option>', 'album-privado' );
		echo __( '<option value="screen">Pantalla (1800 × 1200 px)</option>', 'album-privado' );
		echo __( '</select></label> &nbsp; <label>Calidad <select class="apriv-exp-quality"><option value="2">Alta (2400 px de ancho)</option><option value="1.5">Media (1800 px, archivo más ligero)</option><option value="3">Máxima para imprenta (3600 px)</option></select></label></p>', 'album-privado' );
		echo __( '<p><label><input type="checkbox" class="apriv-exp-covers" checked> Incluir la portada y las portadas de sección</label></p>', 'album-privado' );
		echo __( '<p><button type="button" class="button button-primary apriv-exp-pdf">Descargar PDF</button> <button type="button" class="button apriv-exp-jpg">Descargar JPG de cada página (.zip)</button></p>', 'album-privado' );
		echo '<div class="apriv-exp-progress" hidden><progress max="100" value="0"></progress> <span></span></div></div>';
		echo '<script type="application/json" id="apriv-export-config">' . APriv_Front::json( array_merge( $data, array( 'fileBase' => APriv_Files::base_url() ) ) ) . '</script>';

		// Sin conexión
		echo __( '<div class="apriv-card"><h2>💾 Álbum para ver sin conexión</h2>', 'album-privado' );
		echo __( '<p>Un .zip con el mismo visor de la web y todas las fotos. Se descomprime y se abre <code>index.html</code> con doble clic: funciona sin internet y sin WordPress (ideal para un USB o para guardarlo en el ordenador).</p>', 'album-privado' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="apriv_offline">';
		wp_nonce_field( 'apriv_offline' );
		submit_button( __( 'Descargar álbum sin conexión (.zip)', 'album-privado' ), 'secondary', 'submit', false );
		echo '</form></div>';

		// Copia de seguridad
		echo __( '<div class="apriv-card"><h2>🛟 Copia de seguridad</h2>', 'album-privado' );
		echo __( '<p>Todo el álbum en un .zip: colaboradores (con sus enlaces), páginas (borradores y publicadas), secciones, fondos, fotos y ajustes. Guárdalo en un lugar seguro.</p>', 'album-privado' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="apriv_backup">';
		wp_nonce_field( 'apriv_backup' );
		submit_button( __( 'Descargar copia de seguridad', 'album-privado' ), 'primary', 'submit', false );
		echo '</form>';
		echo __( '<h3>Restaurar</h3><p><strong>Atención:</strong> restaurar sustituye <em>todo</em> el álbum actual por el de la copia. Si no estás seguro, descarga antes una copia del estado actual.</p>', 'album-privado' );
		echo '<div class="apriv-restore" data-rest="' . esc_attr( esc_url_raw( rest_url( APriv_Rest::NS . '/admin/restore' ) ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">';
		echo __( '<input type="file" accept=".zip,application/zip" class="apriv-restore-file"> <button type="button" class="button apriv-restore-go">Restaurar desde la copia</button> <span class="apriv-restore-status"></span></div>', 'album-privado' );
		echo '</div></div>';
	}

	/* ---------------- Descargas ---------------- */

	private static function send_zip( $path, $name ) {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore
		wp_delete_file( $path );
		exit;
	}

	private static function new_zip() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( __( 'El servidor no tiene la extensión ZIP de PHP.', 'album-privado' ) );
		}
		@set_time_limit( 600 ); // phpcs:ignore
		$path = wp_tempnam( 'apriv-export' );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::OVERWRITE ) ) {
			wp_die( __( 'No se ha podido crear el archivo.', 'album-privado' ) );
		}
		return array( $zip, $path );
	}

	private static function add_stored( $zip, $file, $name ) {
		$zip->addFile( $file, $name );
		if ( method_exists( $zip, 'setCompressionName' ) ) {
			$zip->setCompressionName( $name, ZipArchive::CM_STORE ); // las fotos ya están comprimidas
		}
	}

	private static function slug_name( $suffix ) {
		$t = sanitize_title( get_option( 'apriv_title', 'album' ) );
		return ( $t ? $t : 'album' ) . '-' . $suffix . '-' . gmdate( 'Y-m-d' ) . '.zip';
	}

	public static function download_backup() {
		if ( ! current_user_can( APriv_Admin::CAP ) ) {
			wp_die( __( 'No tienes permiso.', 'album-privado' ) );
		}
		check_admin_referer( 'apriv_backup' );
		global $wpdb;
		list( $zip, $path ) = self::new_zip();
		$p      = $wpdb->prefix . 'apriv_';
		$tables = array();
		foreach ( array( 'collaborators', 'pages', 'sections', 'files' ) as $t ) {
			$tables[ $t ] = $wpdb->get_results( "SELECT * FROM {$p}{$t} ORDER BY id ASC", ARRAY_A ); // phpcs:ignore
		}
		$opts = array();
		foreach ( self::$options as $o ) {
			$opts[ $o ] = get_option( $o );
		}
		$r    = get_user_by( 'id', (int) get_option( 'apriv_recipient' ) );
		$data = array(
			'format'          => self::FORMAT,
			'version'         => self::VERSION,
			'plugin'          => APRIV_VERSION,
			'created'         => gmdate( 'c' ),
			'site'            => home_url( '/' ),
			'recipient_login' => $r ? $r->user_login : '',
			'options'         => $opts,
			'tables'          => $tables,
		);
		$zip->addFromString( 'backup.json', wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
		$zip->addFromString( 'LEEME.txt', "Copia de seguridad del plugin «Álbum privado».\nPara recuperarla: Álbum privado → Exportar → Restaurar.\n" );
		$dir = APriv_Files::dir();
		foreach ( $tables['files'] as $f ) {
			$src = $dir . '/' . basename( $f['filename'] );
			if ( is_readable( $src ) ) {
				self::add_stored( $zip, $src, 'files/' . basename( $f['filename'] ) );
			}
		}
		$zip->close();
		self::send_zip( $path, self::slug_name( 'copia' ) );
	}

	public static function download_offline() {
		if ( ! current_user_can( APriv_Admin::CAP ) ) {
			wp_die( __( 'No tienes permiso.', 'album-privado' ) );
		}
		check_admin_referer( 'apriv_offline' );
		list( $zip, $path ) = self::new_zip();
		$data = self::album_payload();
		$map  = array();
		$ext  = array_merge(
			array(
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
				'image/webp' => 'webp',
			),
			array_flip( APriv_Files::$audio )
		);
		$dir  = APriv_Files::dir();
		foreach ( self::payload_files( $data ) as $id ) {
			$f = APriv_Store::file( $id );
			if ( ! $f ) {
				continue;
			}
			$name = 'img/' . $id . '.' . ( $ext[ $f->mime ] ?? 'jpg' );
			$src  = $dir . '/' . basename( $f->filename );
			if ( is_readable( $src ) ) {
				self::add_stored( $zip, $src, 'album/' . $name );
				$map[ $id ] = $name;
			}
		}
		$data['fileBase'] = 'img/';
		$data['fileMap']  = (object) $map;
		$data['editorUrl'] = '';
		foreach ( array( 'css/apriv.css', 'vendor/fabric.min.js', 'js/apriv-render.js', 'js/apriv-viewer.js', 'fonts/caveat-latin-400-normal.woff2', 'fonts/playfair-display-latin-400-normal.woff2' ) as $a ) {
			$zip->addFile( APRIV_DIR . 'assets/' . $a, 'album/assets/' . $a );
		}
		$title = esc_html( $data['title'] );
		$fonts = str_replace( APRIV_URL . 'assets/fonts/', 'assets/fonts/', APriv_Front::font_css() );
		$html  = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<title>' . $title . '</title><link rel="stylesheet" href="assets/css/apriv.css"><style>' . $fonts
			. 'body{margin:0;padding:24px 0;background:#ece7dd;font-family:system-ui,sans-serif}</style></head><body>'
			. '<div id="apriv-viewer" class="apriv apriv-viewer"></div>'
			. '<script type="application/json" id="apriv-viewer-config">' . APriv_Front::json( $data ) . '</script>'
			. '<script src="assets/vendor/fabric.min.js"></script><script src="assets/js/apriv-render.js"></script><script src="assets/js/apriv-viewer.js"></script>'
			. '</body></html>';
		$zip->addFromString( 'album/index.html', $html );
		$zip->addFromString( 'album/LEEME.txt', "Abre index.html con doble clic para ver el álbum.\nFunciona sin conexión a internet.\nUsa las flechas del teclado o los botones para pasar las páginas.\n" );
		$zip->close();
		self::send_zip( $path, self::slug_name( 'sin-conexion' ) );
	}

	/* ---------------- Restaurar (subida por trozos) ---------------- */

	public static function routes() {
		$admin = function () {
			return current_user_can( 'manage_options' ) ? true : new WP_Error( 'apriv_auth', __( 'No tienes permiso.', 'album-privado' ), array( 'status' => 403 ) );
		};
		register_rest_route( APriv_Rest::NS, '/admin/restore', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'restore_chunk' ), 'permission_callback' => $admin ) );
	}

	private static function tmp_path( $upload_id ) {
		return APriv_Files::dir() . '/restore-' . $upload_id . '.zip';
	}

	public static function restore_chunk( WP_REST_Request $req ) {
		$uid = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $req->get_param( 'upload' ) ) );
		if ( strlen( $uid ) < 8 ) {
			return new WP_Error( 'apriv_restore', __( 'Identificador de subida no válido.', 'album-privado' ), array( 'status' => 400 ) );
		}
		$path  = self::tmp_path( $uid );
		$index = (int) $req->get_param( 'index' );
		$files = $req->get_file_params();
		if ( ! empty( $files['chunk']['tmp_name'] ) && UPLOAD_ERR_OK === (int) $files['chunk']['error'] ) {
			if ( 0 === $index && file_exists( $path ) ) {
				wp_delete_file( $path );
			}
			$in  = fopen( $files['chunk']['tmp_name'], 'rb' ); // phpcs:ignore
			$out = fopen( $path, 'ab' ); // phpcs:ignore
			stream_copy_to_stream( $in, $out );
			fclose( $in ); // phpcs:ignore
			fclose( $out ); // phpcs:ignore
		}
		if ( ! $req->get_param( 'finish' ) ) {
			return array( 'ok' => true );
		}
		$res = self::restore( $path );
		wp_delete_file( $path );
		return $res;
	}

	private static function restore( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'apriv_restore', __( 'El servidor no tiene la extensión ZIP de PHP.', 'album-privado' ), array( 'status' => 500 ) );
		}
		@set_time_limit( 600 ); // phpcs:ignore
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'apriv_restore', __( 'El archivo no es un ZIP válido.', 'album-privado' ), array( 'status' => 400 ) );
		}
		$data = json_decode( (string) $zip->getFromName( 'backup.json' ), true );
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || empty( $data['tables'] ) ) {
			$zip->close();
			return new WP_Error( 'apriv_restore', __( 'Este ZIP no es una copia de seguridad del álbum.', 'album-privado' ), array( 'status' => 400 ) );
		}
		// Comprueba que están todas las imágenes antes de tocar nada.
		$files = (array) ( $data['tables']['files'] ?? array() );
		foreach ( $files as $f ) {
			$name = basename( (string) ( $f['filename'] ?? '' ) );
			if ( ! preg_match( '/^[a-f0-9]{32}\.(jpg|png|webp|mp3|m4a|aac|ogg|oga)$/', $name ) || false === $zip->locateName( 'files/' . $name ) ) {
				$zip->close();
				return new WP_Error( 'apriv_restore', __( 'La copia está incompleta (falta ', 'album-privado' ) . esc_html( $name ) . ').', array( 'status' => 400 ) );
			}
		}

		global $wpdb;
		$p   = $wpdb->prefix . 'apriv_';
		$dir = APriv_Files::dir();
		// Vacía el álbum actual.
		foreach ( APriv_Store::files_by_kind_all() as $f ) {
			$old = $dir . '/' . basename( $f->filename );
			if ( file_exists( $old ) ) {
				wp_delete_file( $old );
			}
		}
		foreach ( array( 'collaborators', 'pages', 'sections', 'files' ) as $t ) {
			$wpdb->query( "DELETE FROM {$p}{$t}" ); // phpcs:ignore
		}
		// Columnas permitidas por tabla.
		$cols = array(
			'collaborators' => array( 'id', 'name', 'email', 'token', 'active', 'max_pages', 'lang', 'created_at' ),
			'pages'         => array( 'id', 'collaborator_id', 'sort', 'draft', 'approved', 'approved_files', 'status', 'section_id', 'album_sort', 'note', 'updated_at', 'approved_at' ),
			'sections'      => array( 'id', 'title', 'text', 'style', 'image_id', 'layout', 'sort' ),
			'files'         => array( 'id', 'collaborator_id', 'kind', 'filename', 'mime', 'width', 'height', 'created_at' ),
		);
		$counts = array();
		foreach ( $cols as $t => $allowed ) {
			$counts[ $t ] = 0;
			foreach ( (array) ( $data['tables'][ $t ] ?? array() ) as $row ) {
				$row = array_intersect_key( (array) $row, array_flip( $allowed ) );
				if ( $wpdb->insert( $p . $t, $row ) ) {
					++$counts[ $t ];
				}
			}
		}
		foreach ( $files as $f ) {
			$name = basename( $f['filename'] );
			file_put_contents( $dir . '/' . $name, $zip->getFromName( 'files/' . $name ) );
		}
		$zip->close();
		foreach ( self::$options as $o ) {
			if ( array_key_exists( $o, (array) $data['options'] ) ) {
				update_option( $o, $data['options'][ $o ], 'apriv_import_keys' !== $o );
			}
		}
		if ( ! empty( $data['recipient_login'] ) ) {
			$u = get_user_by( 'login', $data['recipient_login'] );
			if ( $u ) {
				update_option( 'apriv_recipient', $u->ID );
			}
		}
		return array(
			'restored' => true,
			'counts'   => $counts,
			'created'  => $data['created'] ?? '',
		);
	}
}
