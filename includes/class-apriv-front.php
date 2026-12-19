<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes:
 *   [album_privado_editor]  Página donde cada colaborador monta la suya (entra con su enlace).
 *   [album_privado]         El álbum: destinatario, colaboradores y administradores.
 */
class APriv_Front {

	public static function init() {
		add_shortcode( 'album_privado_editor', array( __CLASS__, 'editor' ) );
		add_shortcode( 'album_privado', array( __CLASS__, 'viewer' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ), 5 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ), 1 );
	}

	private static function is_album_page() {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_post();
		return $post && ( has_shortcode( $post->post_content, 'album_privado' ) || has_shortcode( $post->post_content, 'album_privado_editor' ) );
	}

	/** Estas páginas nunca se cachean (contenido distinto según quién entra). */
	public static function no_cache() {
		if ( self::is_album_page() ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			header( 'Referrer-Policy: same-origin' );
		}
	}

	public static function robots( $robots ) {
		if ( self::is_album_page() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	public static function register() {
		$v = APRIV_VERSION;
		wp_register_script( 'apriv-fabric', APRIV_URL . 'assets/vendor/fabric.min.js', array(), '5.3.0', true );
		wp_register_script( 'apriv-cropper', APRIV_URL . 'assets/vendor/cropper.min.js', array(), '1.6.2', true );
		wp_register_style( 'apriv-cropper', APRIV_URL . 'assets/vendor/cropper.min.css', array(), '1.6.2' );
		wp_register_script( 'apriv-render', APRIV_URL . 'assets/js/apriv-render.js', array( 'apriv-fabric' ), $v, true );
		wp_register_script( 'apriv-editor', APRIV_URL . 'assets/js/apriv-editor.js', array( 'apriv-render', 'apriv-cropper' ), $v, true );
		wp_register_script( 'apriv-viewer', APRIV_URL . 'assets/js/apriv-viewer.js', array( 'apriv-render' ), $v, true );
		wp_register_style( 'apriv', APRIV_URL . 'assets/css/apriv.css', array(), $v );
		wp_add_inline_style( 'apriv', self::font_css() );
	}

	public static function font_css() {
		$u = APRIV_URL . 'assets/fonts/';
		return "@font-face{font-family:'Caveat';font-style:normal;font-weight:400;font-display:swap;src:url('{$u}caveat-latin-400-normal.woff2') format('woff2');}"
			. "@font-face{font-family:'Playfair Display';font-style:normal;font-weight:400;font-display:swap;src:url('{$u}playfair-display-latin-400-normal.woff2') format('woff2');}";
	}

	/** JSON seguro para incrustar dentro de <script>. */
	public static function json( $data ) {
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
	}

	private static function box( $msg ) {
		return '<div class="apriv-box">' . $msg . '</div>';
	}

	/* ---------------- Editor ---------------- */

	public static function editor() {
		$collab = APriv_Auth::current_collaborator();
		// Un administrador sin ?ap= en la dirección edita desde el panel (todas las páginas),
		// aunque tenga guardada la cookie de un colaborador de alguna prueba anterior.
		if ( APriv_Auth::is_admin_user() && empty( $_GET['ap'] ) ) {
			$collab = null;
		}
		if ( ! $collab ) {
			if ( APriv_Auth::is_admin_user() ) {
				return self::box( '<strong>Eres administrador:</strong> puedes editar cualquier página del álbum desde <a href="' . esc_url( admin_url( 'admin.php?page=apriv-pages' ) ) . '">Álbum privado → Páginas</a>. Los colaboradores entran aquí con su enlace personal (lo tienes en <a href="' . esc_url( admin_url( 'admin.php?page=apriv-collaborators' ) ) . '">Colaboradores</a>).' );
			}
			return self::box( 'Para preparar tu página del álbum necesitas el <strong>enlace personal</strong> que te han enviado. Si lo has perdido, pide que te lo reenvíen.' );
		}

		wp_enqueue_style( 'apriv' );
		wp_enqueue_style( 'apriv-cropper' );
		wp_enqueue_script( 'apriv-editor' );

		$viewer = (int) get_option( 'apriv_viewer_page' );
		$config = array_merge(
			APriv_Layout::js_config(),
			array(
				'rest'      => esc_url_raw( rest_url( APriv_Rest::NS ) ),
				'token'     => $collab->token,
				'fileBase'  => APriv_Files::base_url( $collab->token ),
				'albumUrl'  => $viewer ? get_permalink( $viewer ) : '',
				'title'     => get_option( 'apriv_title', 'Álbum' ),
				'welcome'   => (string) get_option( 'apriv_welcome', '' ),
				'maxUpload' => APriv_Files::MAX_BYTES,
			)
		);

		return '<div id="apriv-editor" class="apriv apriv-editor"><p class="apriv-loading">Cargando tu página…</p></div>'
			. '<script type="application/json" id="apriv-editor-config">' . self::json( $config ) . '</script>';
	}

	/* ---------------- Visor ---------------- */

	public static function album_data() {
		$show  = (int) get_option( 'apriv_show_authors', 1 );
		$pages = array();
		foreach ( APriv_Store::approved_pages() as $p ) {
			$layout = json_decode( (string) $p->approved, true );
			if ( is_array( $layout ) ) {
				$pages[] = array(
					'author'  => $show ? $p->author : '',
					'section' => (int) $p->section,
					'layout'  => $layout,
				);
			}
		}
		return $pages;
	}

	/** Lista de reproducción: [ { id, title } ] (solo canciones que siguen existiendo). */
	public static function music_data() {
		$out = array();
		foreach ( (array) get_option( 'apriv_music', array() ) as $t ) {
			if ( ! empty( $t['id'] ) && APriv_Store::file( (int) $t['id'] ) ) {
				$out[] = array(
					'id'    => (int) $t['id'],
					'title' => (string) ( $t['title'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/** Secciones con alguna página publicada, con los datos de su portada intermedia. */
	public static function sections_data( $pages ) {
		$used = array();
		foreach ( $pages as $p ) {
			$used[ $p['section'] ] = true;
		}
		$out = array();
		foreach ( APriv_Store::sections() as $s ) {
			if ( empty( $used[ (int) $s->id ] ) ) {
				continue;
			}
			$layout = json_decode( (string) $s->layout, true );
			$image  = (int) $s->image_id;
			$out[]  = array(
				'id'     => (int) $s->id,
				'title'  => $s->title,
				'text'   => (string) $s->text,
				'style'  => ( 'image' === $s->style && ! $image ) ? 'text' : $s->style,
				'image'  => 'image' === $s->style ? $image : 0,
				'layout' => 'design' === $s->style && is_array( $layout ) ? $layout : null,
			);
		}
		return $out;
	}

	/** Datos de la portada: estilo, dedicatoria, imagen y fotos para el collage. */
	public static function cover_data( $pages ) {
		$style = get_option( 'apriv_cover_style', 'collage' );
		$image = (int) get_option( 'apriv_cover_image', 0 );
		if ( 'image' === $style && ( ! $image || ! APriv_Store::file( $image ) ) ) {
			$style = 'collage';
		}
		$photos = array();
		foreach ( $pages as $p ) {
			foreach ( (array) ( $p['layout']['items'] ?? array() ) as $it ) {
				if ( 'photo' === ( $it['type'] ?? '' ) && ! empty( $it['fileId'] ) ) {
					$photos[] = (int) $it['fileId'];
				}
			}
		}
		shuffle( $photos );
		return array(
			'style'  => in_array( $style, array( 'collage', 'image', 'plain' ), true ) ? $style : 'collage',
			'text'   => (string) get_option( 'apriv_cover_text', '' ),
			'image'  => 'image' === $style ? $image : 0,
			'photos' => array_slice( array_values( array_unique( $photos ) ), 0, 7 ),
		);
	}

	public static function viewer() {
		if ( ! APriv_Auth::can_view_album() ) {
			if ( ! is_user_logged_in() ) {
				return self::box( 'Este álbum es privado. <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Inicia sesión</a> para verlo.' );
			}
			return self::box( 'Este álbum es privado y tu usuario no tiene acceso.' );
		}

		wp_enqueue_style( 'apriv' );
		wp_enqueue_script( 'apriv-viewer' );

		$collab = APriv_Auth::current_collaborator();
		$token  = ( $collab && ! APriv_Auth::is_admin_user() && ! APriv_Auth::is_recipient() ) ? $collab->token : '';
		$editor = (int) get_option( 'apriv_editor_page' );
		$pages  = self::album_data();
		$data   = array_merge(
			APriv_Layout::js_config(),
			array(
				'title'     => get_option( 'apriv_title', 'Álbum' ),
				'fileBase'  => APriv_Files::base_url( $token ),
				'pages'     => $pages,
				'cover'     => self::cover_data( $pages ),
				'music'     => self::music_data(),
				'musicAutoplay' => (int) get_option( 'apriv_music_autoplay', 1 ),
				'slideSeconds'  => (int) get_option( 'apriv_slide_seconds', 8 ),
				'sections'  => self::sections_data( $pages ),
				'editorUrl' => ( $collab && $editor ) ? add_query_arg( 'ap', $collab->token, get_permalink( $editor ) ) : '',
			)
		);

		return '<div id="apriv-viewer" class="apriv apriv-viewer"></div>'
			. '<script type="application/json" id="apriv-viewer-config">' . self::json( $data ) . '</script>';
	}
}
