<?php
defined( 'ABSPATH' ) || exit;

/**
 * Quién es quién: administrador, destinatario o colaborador (por enlace personal).
 */
class APriv_Auth {

	const COOKIE = 'apriv_t';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'capture_token' ), 1 );
	}

	/**
	 * Si se entra con ?ap=TOKEN válido, se guarda en una cookie para que el
	 * colaborador pueda ver el álbum y sus fotos sin volver a usar el enlace.
	 */
	public static function capture_token() {
		if ( empty( $_GET['ap'] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['ap'] ) );
		if ( APriv_Store::collaborator_by_token( $token ) && ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$token,
				array(
					'expires'  => time() + 180 * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$_COOKIE[ self::COOKIE ] = $token;
		}
	}

	/** Token presente en la petición (URL, parámetro t o cookie). */
	public static function request_token() {
		foreach ( array( 'ap', 't' ) as $k ) {
			if ( ! empty( $_GET[ $k ] ) ) {
				return sanitize_text_field( wp_unslash( $_GET[ $k ] ) );
			}
		}
		if ( ! empty( $_COOKIE[ self::COOKIE ] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}
		return '';
	}

	/** Colaborador identificado por URL o cookie (solo para lectura). */
	public static function current_collaborator() {
		static $cache = false;
		if ( false === $cache ) {
			$cache = APriv_Store::collaborator_by_token( self::request_token() );
		}
		return $cache;
	}

	public static function is_admin_user() {
		return current_user_can( 'manage_options' );
	}

	public static function is_recipient() {
		$r = (int) get_option( 'apriv_recipient' );
		return $r && is_user_logged_in() && get_current_user_id() === $r;
	}

	public static function can_view_album() {
		return self::is_admin_user() || self::is_recipient() || (bool) self::current_collaborator();
	}
}
