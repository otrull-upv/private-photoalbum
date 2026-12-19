<?php
/**
 * Idiomas del panel de administración y de los correos: español (original) e inglés.
 *
 * - Panel: cada administrador elige su idioma con el selector de las pantallas del álbum
 *   («Automático» sigue el idioma de su perfil de WordPress).
 * - Correos a colaboradores: en el idioma de cada colaborador (Colaboradores → Editar).
 * - Aviso de página pendiente: en el idioma del administrador que lo recibe.
 *
 * Los textos están escritos en español y la traducción inglesa vive en
 * languages/album-privado-en_US.mo.
 */

defined( 'ABSPATH' ) || exit;

class APriv_I18n {

	const DOMAIN = 'album-privado';
	const META   = 'apriv_lang';
	const LANGS  = array(
		'es' => 'Español',
		'en' => 'English',
	);

	private static $current = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_for_current_user' ), 1 );
		add_action( 'admin_post_apriv_set_lang', array( __CLASS__, 'handle_set_lang' ) );
		add_action( 'all_admin_notices', array( __CLASS__, 'maybe_switcher' ) );
	}

	/** Textos de los scripts del panel (los genera la herramienta de traducción en i18n-js.php). */
	public static function js_dictionary() {
		if ( 'es' === self::current() ) {
			return '';
		}
		$list = include APRIV_DIR . 'includes/i18n-js.php';
		$map  = array();
		foreach ( (array) $list as $msg ) {
			$t = __( $msg, 'album-privado' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			if ( $t !== $msg ) {
				$map[ $msg ] = $t;
			}
		}
		return ' window.APRIV_L10N = ' . wp_json_encode( $map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ';';
	}

	public static function maybe_switcher() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'apriv' ) && current_user_can( 'manage_options' ) ) {
			self::switcher();
		}
	}

	public static function mofile( $lang ) {
		return 'en' === $lang ? APRIV_DIR . 'languages/album-privado-en_US.mo' : '';
	}

	/** Idioma de un usuario: su elección en el plugin o, si no, el de su perfil. */
	public static function user_lang( $user_id ) {
		$v = (string) get_user_meta( (int) $user_id, self::META, true );
		if ( isset( self::LANGS[ $v ] ) ) {
			return $v;
		}
		$loc = $user_id ? get_user_locale( (int) $user_id ) : determine_locale();
		return 0 === strpos( (string) $loc, 'en' ) ? 'en' : 'es';
	}

	public static function current() {
		return null === self::$current ? 'es' : self::$current;
	}

	private static function load( $lang ) {
		unload_textdomain( self::DOMAIN );
		$mo = self::mofile( $lang );
		if ( $mo && is_readable( $mo ) ) {
			load_textdomain( self::DOMAIN, $mo );
		}
		self::$current = $lang;
	}

	public static function load_for_current_user() {
		self::load( self::user_lang( get_current_user_id() ) );
	}

	/** Ejecuta $fn con los textos del plugin en $lang y deja el idioma como estaba. */
	public static function with_lang( $lang, $fn ) {
		$prev = self::current();
		$lang = isset( self::LANGS[ $lang ] ) ? $lang : 'es';
		if ( $lang !== $prev ) {
			self::load( $lang );
		}
		try {
			return $fn();
		} finally {
			if ( $lang !== $prev ) {
				self::load( $prev );
			}
		}
	}

	/** Idioma para un correo electrónico: el del usuario con esa dirección, si existe. */
	public static function lang_for_email( $email ) {
		$u = get_user_by( 'email', $email );
		return $u ? self::user_lang( $u->ID ) : self::user_lang( 0 );
	}

	/* ---------- selector de idioma en las pantallas del álbum ---------- */

	public static function switcher() {
		$uid  = get_current_user_id();
		$mine = (string) get_user_meta( $uid, self::META, true );
		$back = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : admin_url();
		$opts = array( '' => __( 'Automático', 'album-privado' ) ) + self::LANGS;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="apriv-lang">';
		echo '<input type="hidden" name="action" value="apriv_set_lang"><input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		wp_nonce_field( 'apriv_set_lang' );
		echo '<label>🌐 ' . esc_html__( 'Idioma del panel', 'album-privado' ) . ' <select name="lang" onchange="this.form.submit()">';
		foreach ( $opts as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $mine, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label><noscript><button class="button button-small">OK</button></noscript></form>';
	}

	public static function handle_set_lang() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permiso.', 'album-privado' ) );
		}
		check_admin_referer( 'apriv_set_lang' );
		$lang = sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) );
		if ( isset( self::LANGS[ $lang ] ) ) {
			update_user_meta( get_current_user_id(), self::META, $lang );
		} else {
			delete_user_meta( get_current_user_id(), self::META );
		}
		$back = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ?? '' ) ), admin_url() );
		wp_safe_redirect( $back );
		exit;
	}
}
