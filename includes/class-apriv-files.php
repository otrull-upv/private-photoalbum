<?php
defined( 'ABSPATH' ) || exit;

/**
 * Almacenamiento protegido. Las fotos no se guardan en la biblioteca de medios:
 * van a una carpeta con nombre aleatorio, bloqueada por .htaccess, con nombres de
 * fichero aleatorios, y solo se sirven a través de PHP comprobando permisos.
 */
class APriv_Files {

	const MAX_BYTES = 10485760; // 10 MB.
	const MAX_SIDE  = 2400;

	private static $mimes = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_serve' ), 20 );
	}

	/** Carpeta protegida (se crea si no existe). */
	public static function dir() {
		$sub = get_option( 'apriv_dir' );
		if ( ! $sub ) {
			$sub = 'album-privado-' . strtolower( wp_generate_password( 20, false, false ) );
			update_option( 'apriv_dir', $sub, false );
		}
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . $sub;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\nOptions -Indexes\n" );
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			file_put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
		}
		return $dir;
	}

	public static function path( $file ) {
		return self::dir() . '/' . basename( $file->filename );
	}

	/** URL pública (pasa por PHP). */
	public static function base_url( $token = '' ) {
		$url = home_url( '/' );
		if ( $token ) {
			$url = add_query_arg( 't', $token, $url );
		}
		// El ID se añade al final desde JS/PHP: …&apriv_file=123.
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'apriv_file=';
	}

	/**
	 * Guarda una imagen subida. Se vuelve a codificar siempre (elimina EXIF y
	 * cualquier contenido extraño) y se limita el lado mayor a 2400 px.
	 *
	 * @return array|WP_Error
	 */
	public static function store_upload( $upload, $collab_id, $kind, $trusted_local = false ) {
		if ( empty( $upload ) || ! isset( $upload['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $upload['error'] ) {
			return new WP_Error( 'apriv_upload', 'No se ha recibido ningún archivo válido.', array( 'status' => 400 ) );
		}
		// $trusted_local: fichero extraído por el propio plugin (importación), no subido por el navegador.
		if ( ! $trusted_local && ! is_uploaded_file( $upload['tmp_name'] ) && ! defined( 'APRIV_TESTING' ) ) {
			return new WP_Error( 'apriv_upload', 'Subida no válida.', array( 'status' => 400 ) );
		}
		if ( (int) $upload['size'] > self::MAX_BYTES ) {
			return new WP_Error( 'apriv_size', 'La imagen supera los 10 MB.', array( 'status' => 413 ) );
		}
		$info = @getimagesize( $upload['tmp_name'] ); // phpcs:ignore
		if ( ! $info || ! isset( self::$mimes[ $info['mime'] ] ) ) {
			return new WP_Error( 'apriv_type', 'Formato no admitido. Usa JPG, PNG o WEBP.', array( 'status' => 415 ) );
		}
		$mime   = $info['mime'];
		$editor = wp_get_image_editor( $upload['tmp_name'] );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'apriv_editor', 'El servidor no puede procesar esta imagen.', array( 'status' => 500 ) );
		}
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$editor->maybe_exif_rotate();
		}
		$size = $editor->get_size();
		if ( max( $size['width'], $size['height'] ) > self::MAX_SIDE ) {
			$editor->resize( self::MAX_SIDE, self::MAX_SIDE, false );
		}
		$editor->set_quality( 88 );

		$dir   = self::dir();
		$name  = bin2hex( random_bytes( 16 ) );
		$saved = $editor->save( $dir . '/' . $name . '.' . self::$mimes[ $mime ], $mime );
		if ( is_wp_error( $saved ) && 'image/jpeg' !== $mime ) {
			$mime  = 'image/jpeg';
			$saved = $editor->save( $dir . '/' . $name . '.jpg', $mime );
		}
		if ( is_wp_error( $saved ) ) {
			return new WP_Error( 'apriv_save', 'No se ha podido guardar la imagen.', array( 'status' => 500 ) );
		}
		// GD ya descarta los metadatos; con Imagick hay que quitarlos (EXIF, GPS…).
		if ( $editor instanceof WP_Image_Editor_Imagick && class_exists( 'Imagick' ) ) {
			try {
				$im = new Imagick( $saved['path'] );
				$im->stripImage();
				$im->writeImage( $saved['path'] );
				$im->clear();
			} catch ( Exception $e ) { // phpcs:ignore
				// Si falla, la imagen sigue siendo válida.
			}
		}

		$id = APriv_Store::add_file(
			array(
				'collaborator_id' => (int) $collab_id,
				'kind'            => $kind,
				'filename'        => basename( $saved['path'] ),
				'mime'            => $saved['mime-type'],
				'width'           => (int) $saved['width'],
				'height'          => (int) $saved['height'],
			)
		);
		return array(
			'id'     => $id,
			'width'  => (int) $saved['width'],
			'height' => (int) $saved['height'],
		);
	}

	/** Formatos de audio admitidos: extensión => tipo MIME. */
	public static $audio = array(
		'mp3' => 'audio/mpeg',
		'm4a' => 'audio/mp4',
		'aac' => 'audio/aac',
		'ogg' => 'audio/ogg',
		'oga' => 'audio/ogg',
	);

	/**
	 * Guarda una canción para la música del álbum.
	 *
	 * @return array|WP_Error
	 */
	public static function store_audio( $upload, $trusted_local = false ) {
		if ( empty( $upload ) || UPLOAD_ERR_OK !== (int) $upload['error'] ) {
			return new WP_Error( 'apriv_upload', 'No se ha recibido el archivo de audio (¿supera el límite de subida del servidor?).' );
		}
		if ( ! $trusted_local && ! is_uploaded_file( $upload['tmp_name'] ) && ! defined( 'APRIV_TESTING' ) ) {
			return new WP_Error( 'apriv_upload', 'Subida no válida.' );
		}
		$ext = strtolower( pathinfo( (string) $upload['name'], PATHINFO_EXTENSION ) );
		if ( ! isset( self::$audio[ $ext ] ) ) {
			return new WP_Error( 'apriv_type', 'Formato de audio no admitido. Usa MP3, M4A, AAC u OGG.' );
		}
		// Comprueba el contenido, no solo la extensión.
		$fh   = fopen( $upload['tmp_name'], 'rb' ); // phpcs:ignore
		$head = $fh ? fread( $fh, 12 ) : ''; // phpcs:ignore
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore
		}
		if ( strlen( (string) $head ) < 12 ) {
			return new WP_Error( 'apriv_type', 'El archivo no parece de audio.' );
		}
		$ok = ( 'ID3' === substr( $head, 0, 3 ) ) || ( "\xFF" === $head[0] && ( ord( $head[1] ) & 0xE0 ) === 0xE0 ) // MP3 / AAC ADTS
			|| ( 'ftyp' === substr( $head, 4, 4 ) )  // M4A
			|| ( 'OggS' === substr( $head, 0, 4 ) ); // OGG
		if ( ! $ok ) {
			return new WP_Error( 'apriv_type', 'El archivo no parece de audio.' );
		}
		$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		if ( ! @copy( $upload['tmp_name'], self::dir() . '/' . $name ) ) { // phpcs:ignore
			return new WP_Error( 'apriv_save', 'No se ha podido guardar el audio.' );
		}
		$id = APriv_Store::add_file(
			array(
				'collaborator_id' => 0,
				'kind'            => 'music',
				'filename'        => $name,
				'mime'            => self::$audio[ $ext ],
				'width'           => 0,
				'height'          => 0,
			)
		);
		return array(
			'id'    => $id,
			'title' => sanitize_text_field( preg_replace( '/\.[^.]+$/', '', (string) $upload['name'] ) ),
		);
	}

	/** Copia física de una imagen para otro dueño o tipo (pegar entre páginas como administrador). */
	public static function clone_file( $file, $owner, $kind ) {
		$src = self::path( $file );
		if ( ! is_readable( $src ) || 0 !== strpos( (string) $file->mime, 'image/' ) ) {
			return 0;
		}
		$ext  = pathinfo( $file->filename, PATHINFO_EXTENSION );
		$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		if ( ! @copy( $src, self::dir() . '/' . $name ) ) { // phpcs:ignore
			return 0;
		}
		return APriv_Store::add_file(
			array(
				'collaborator_id' => (int) $owner,
				'kind'            => $kind,
				'filename'        => $name,
				'mime'            => $file->mime,
				'width'           => (int) $file->width,
				'height'          => (int) $file->height,
			)
		);
	}

	public static function delete_file( $file ) {
		$path = self::path( $file );
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		APriv_Store::delete_file_row( $file->id );
	}

	/** ¿Puede la petición actual ver este fichero? */
	public static function can_access( $file ) {
		if ( APriv_Auth::is_admin_user() ) {
			return true;
		}
		$collab = APriv_Auth::current_collaborator();
		if ( $collab && (int) $collab->id === (int) $file->collaborator_id ) {
			return true; // Sus propias fotos, aunque no estén aprobadas.
		}
		if ( ! APriv_Auth::can_view_album() ) {
			return false;
		}
		if ( in_array( $file->kind, array( 'catalog_bg', 'cover', 'section', 'section_bg', 'section_img', 'music' ), true ) ) {
			return true;
		}
		return APriv_Store::file_is_approved( $file->id );
	}

	public static function maybe_serve() {
		if ( ! isset( $_GET['apriv_file'] ) ) {
			return;
		}
		$id   = absint( $_GET['apriv_file'] );
		$file = $id ? APriv_Store::file( $id ) : null;
		if ( ! $file || ! self::can_access( $file ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		$path = self::path( $file );
		if ( ! is_readable( $path ) ) {
			status_header( 404 );
			exit;
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		$etag = '"' . md5( $file->id . $file->filename ) . '"';
		$size = filesize( $path );
		header( 'Content-Type: ' . $file->mime );
		header( 'Cache-Control: private, max-age=604800' );
		header( 'ETag: ' . $etag );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline' );
		header( 'Accept-Ranges: bytes' );
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) === $etag ) {
			status_header( 304 );
			exit;
		}
		// Peticiones parciales: el audio las necesita (Safari/iPhone no reproduce sin ellas).
		if ( isset( $_SERVER['HTTP_RANGE'] ) && preg_match( '/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m ) ) {
			$start = '' === $m[1] ? max( 0, $size - (int) $m[2] ) : (int) $m[1];
			$end   = ( '' === $m[1] || '' === $m[2] ) ? $size - 1 : min( (int) $m[2], $size - 1 );
			if ( $start > $end || $start >= $size ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
			header( 'Content-Length: ' . ( $end - $start + 1 ) );
			$fh = fopen( $path, 'rb' ); // phpcs:ignore
			fseek( $fh, $start );
			$left = $end - $start + 1;
			while ( $left > 0 && ! feof( $fh ) ) {
				$chunk = fread( $fh, min( 65536, $left ) ); // phpcs:ignore
				echo $chunk; // phpcs:ignore
				$left -= strlen( $chunk );
			}
			fclose( $fh ); // phpcs:ignore
			exit;
		}
		header( 'Content-Length: ' . $size );
		readfile( $path ); // phpcs:ignore
		exit;
	}

	/** Borra la carpeta entera (desinstalación). */
	public static function delete_all() {
		$sub = get_option( 'apriv_dir' );
		if ( ! $sub ) {
			return;
		}
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . $sub;
		if ( is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $f ) {
				if ( is_file( $f ) ) {
					unlink( $f ); // phpcs:ignore
				}
			}
			rmdir( $dir ); // phpcs:ignore
		}
	}
}
