<?php
/**
 * Corrector ortográfico y gramatical (LanguageTool) para el administrador.
 *
 * Revisa los textos de una página (pendiente o ya publicada) o de todo el álbum:
 * comentarios de fotos, textos libres, portadas de sección y textos de la portada.
 * Cada corrección se aplica al momento sobre el texto exacto que se revisó.
 *
 * Cada texto revisable se identifica con una clave:
 *   page:{id}:{draft|approved}:{item}:{campo}   página (borrador o versión publicada)
 *   sec:{id}:title | sec:{id}:text | sec:{id}:layout:{item}:{campo}   portada de sección
 *   opt:{opción}                                  título, dedicatoria o bienvenida
 */

defined( 'ABSPATH' ) || exit;

class APriv_Spell {

	const DEFAULT_URL = 'https://api.languagetool.org/v2/check';
	const SEP         = "\n\n";
	const CHUNK_CHARS = 12000; // el servicio público admite 20 KB por petición
	const OPTIONS     = array(
		'apriv_title'      => 'Portada · título del álbum',
		'apriv_cover_text' => 'Portada · dedicatoria',
		'apriv_welcome'    => 'Editor · mensaje de bienvenida a los colaboradores',
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function url() {
		$u = trim( (string) get_option( 'apriv_lt_url', self::DEFAULT_URL ) );
		return $u ? $u : self::DEFAULT_URL;
	}

	public static function enabled() {
		return (int) get_option( 'apriv_lt_enabled', 1 ) === 1;
	}

	public static function routes() {
		$admin = function () {
			return current_user_can( APriv_Admin::CAP );
		};
		register_rest_route( APriv_Rest::NS, '/admin/spell/all', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'check_all' ), 'permission_callback' => $admin ) );
		register_rest_route( APriv_Rest::NS, '/admin/spell/apply', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apply' ), 'permission_callback' => $admin ) );
		register_rest_route(
			APriv_Rest::NS,
			'/admin/spell/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'check_page' ),
				'permission_callback' => $admin,
				'args'                => array(
					'id' => array(
						'validate_callback' => function ( $v ) {
							return is_numeric( $v );
						},
					),
				),
			)
		);
	}

	/* ---------- posiciones en UTF-16 (como LanguageTool y JavaScript) ---------- */

	private static function u16( $s ) {
		return mb_convert_encoding( (string) $s, 'UTF-16LE', 'UTF-8' );
	}

	private static function len16( $s ) {
		return intdiv( strlen( self::u16( $s ) ), 2 );
	}

	private static function sub16( $s, $start, $len = null ) {
		$b = self::u16( $s );
		$b = null === $len ? substr( $b, $start * 2 ) : substr( $b, $start * 2, $len * 2 );
		return mb_convert_encoding( (string) $b, 'UTF-8', 'UTF-16LE' );
	}

	/** Textos de un diseño: item => [ campo => texto ]. */
	private static function layout_texts( $layout ) {
		$out = array();
		foreach ( (array) ( is_array( $layout ) ? ( $layout['items'] ?? array() ) : array() ) as $i => $it ) {
			$type  = $it['type'] ?? '';
			$field = 'photo' === $type ? 'caption' : ( 'text' === $type ? 'text' : '' );
			if ( $field && '' !== trim( (string) ( $it[ $field ] ?? '' ) ) ) {
				$out[ (int) $i ] = array(
					'field' => $field,
					'text'  => (string) $it[ $field ],
				);
			}
		}
		return $out;
	}

	/* ---------- qué se revisa ---------- */

	/**
	 * Textos de una página: los de la versión publicada y, si hay cambios enviados a revisión,
	 * los del borrador que sean distintos (al corregir uno se corrigen ambas versiones si coinciden).
	 */
	private static function page_targets( $p, $label, $link ) {
		$out      = array();
		$approved = $p->approved ? json_decode( (string) $p->approved, true ) : null;
		$draft    = json_decode( (string) $p->draft, true );
		$pub      = self::layout_texts( $approved );
		foreach ( $pub as $i => $t ) {
			$out[] = array( 'key' => "page:{$p->id}:approved:{$i}:{$t['field']}", 'text' => $t['text'], 'group' => 'page:' . $p->id, 'label' => $label, 'link' => $link, 'page' => (int) $p->id );
		}
		if ( 'pending' === $p->status || ! $approved ) {
			foreach ( self::layout_texts( $draft ) as $i => $t ) {
				if ( isset( $pub[ $i ] ) && $pub[ $i ]['text'] === $t['text'] && $pub[ $i ]['field'] === $t['field'] ) {
					continue;
				}
				$out[] = array( 'key' => "page:{$p->id}:draft:{$i}:{$t['field']}", 'text' => $t['text'], 'group' => 'page:' . $p->id, 'label' => $label . ( $approved ? __( ' · cambios pendientes', 'album-privado' ) : '' ), 'link' => $link, 'page' => (int) $p->id );
			}
		}
		return $out;
	}

	private static function page_label( $p, $sections, $n = 0 ) {
		$c      = APriv_Store::collaborator( $p->collaborator_id );
		$author = $c ? $c->name : '¿?';
		$sec    = isset( $sections[ (int) $p->section_id ] ) ? $sections[ (int) $p->section_id ] : '';
		if ( 'pending' === $p->status && ! $p->approved ) {
			return $author . __( ' · página pendiente de revisión', 'album-privado' );
		}
		return $author . ( $sec ? ' · «' . $sec . '»' : '' ) . ( $n ? __( ' · página ', 'album-privado' ) . $n . __( ' del álbum', 'album-privado' ) : '' );
	}

	/** Todos los textos del álbum, siempre en el mismo orden. */
	public static function all_targets() {
		$out      = array();
		$sections = array();
		foreach ( APriv_Store::sections() as $s ) {
			$sections[ (int) $s->id ] = $s->title;
		}
		foreach ( self::OPTIONS as $opt => $label ) {
			$v = (string) get_option( $opt, '' );
			if ( '' !== trim( $v ) ) {
				$out[] = array( 'key' => 'opt:' . $opt, 'text' => $v, 'group' => 'opt', 'label' => __( 'Portada y textos generales', 'album-privado' ), 'link' => admin_url( 'admin.php?page=apriv-settings' ), 'sub' => __( $label, 'album-privado' ) );
			}
		}
		$link_org = admin_url( 'admin.php?page=apriv-organize' );
		foreach ( APriv_Store::sections() as $s ) {
			$g     = 'sec:' . $s->id;
			$label = __( 'Sección «', 'album-privado' ) . $s->title . __( '» · portada', 'album-privado' );
			if ( '' !== trim( (string) $s->title ) ) {
				$out[] = array( 'key' => "sec:{$s->id}:title", 'text' => (string) $s->title, 'group' => $g, 'label' => $label, 'link' => $link_org, 'sub' => __( 'Título', 'album-privado' ) );
			}
			if ( '' !== trim( (string) $s->text ) ) {
				$out[] = array( 'key' => "sec:{$s->id}:text", 'text' => (string) $s->text, 'group' => $g, 'label' => $label, 'link' => $link_org, 'sub' => __( 'Texto', 'album-privado' ) );
			}
			foreach ( self::layout_texts( json_decode( (string) $s->layout, true ) ) as $i => $t ) {
				$out[] = array( 'key' => "sec:{$s->id}:layout:{$i}:{$t['field']}", 'text' => $t['text'], 'group' => $g, 'label' => $label, 'link' => $link_org, 'sub' => __( 'Diseño', 'album-privado' ) );
			}
		}
		$n    = 0;
		$seen = array();
		foreach ( APriv_Store::approved_pages() as $p ) {
			++$n;
			$seen[ (int) $p->id ] = true;
			$out = array_merge( $out, self::page_targets( $p, self::page_label( $p, $sections, $n ), admin_url( 'admin.php?page=apriv-pages&edit=' . $p->id ) ) );
		}
		foreach ( APriv_Store::pages_by_status( 'pending' ) as $p ) {
			if ( empty( $seen[ (int) $p->id ] ) ) {
				$out = array_merge( $out, self::page_targets( $p, self::page_label( $p, $sections ), admin_url( 'admin.php?page=apriv-review' ) ) );
			}
		}
		return $out;
	}

	/* ---------- llamada a LanguageTool ---------- */

	/** Revisa una lista de textos con una sola petición. Devuelve los avisos de cada texto (mismo índice). */
	private static function lt( $texts ) {
		$joined = '';
		$ranges = array();
		foreach ( $texts as $k => $t ) {
			if ( $k ) {
				$joined .= self::SEP;
			}
			$start    = self::len16( $joined );
			$joined  .= $t;
			$ranges[] = array( $start, $start + self::len16( $t ) );
		}
		$res = wp_remote_post(
			self::url(),
			array(
				'timeout' => 30,
				'body'    => array(
					'text'     => $joined,
					'language' => (string) get_option( 'apriv_lt_lang', 'es' ),
					'level'    => 'default',
				),
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'apriv_spell_net', __( 'No se ha podido contactar con el corrector: ', 'album-privado' ) . $res->get_error_message(), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 429 === $code ) {
			return new WP_Error( 'apriv_spell_busy', __( 'El corrector gratuito admite pocas revisiones por minuto. Espera un momento y vuelve a probar.', 'album-privado' ), array( 'status' => 429 ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			return new WP_Error( 'apriv_spell_bad', __( 'El corrector ha respondido con un error (', 'album-privado' ) . $code . ').', array( 'status' => 502 ) );
		}
		$out = array_fill( 0, count( $texts ), array() );
		foreach ( (array) ( $data['matches'] ?? array() ) as $m ) {
			$off = (int) ( $m['offset'] ?? -1 );
			$len = (int) ( $m['length'] ?? 0 );
			foreach ( $ranges as $k => $r ) {
				if ( $off >= $r[0] && $off + $len <= $r[1] ) {
					$rel  = $off - $r[0];
					$repl = array();
					foreach ( array_slice( (array) ( $m['replacements'] ?? array() ), 0, 4 ) as $rp ) {
						if ( isset( $rp['value'] ) ) {
							$repl[] = (string) $rp['value'];
						}
					}
					$out[ $k ][] = array(
						'offset'  => $rel,
						'length'  => $len,
						'bad'     => self::sub16( $texts[ $k ], $rel, $len ),
						'message' => wp_strip_all_tags( (string) ( $m['message'] ?? '' ) ),
						'repl'    => $repl,
					);
					break;
				}
			}
		}
		return $out;
	}

	/** Revisa los objetivos dados y devuelve solo los que tienen avisos. */
	private static function run( $targets ) {
		if ( ! $targets ) {
			return array();
		}
		$found = self::lt( array_column( $targets, 'text' ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$out = array();
		foreach ( $targets as $k => $t ) {
			if ( $found[ $k ] ) {
				$t['matches'] = $found[ $k ];
				$out[]        = $t;
			}
		}
		return $out;
	}

	/* ---------- endpoints ---------- */

	public static function check_page( WP_REST_Request $req ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'apriv_spell_off', __( 'El corrector está desactivado en Ajustes.', 'album-privado' ), array( 'status' => 400 ) );
		}
		$p = APriv_Store::page( (int) $req['id'] );
		if ( ! $p ) {
			return new WP_Error( 'apriv_page', __( 'Página no encontrada.', 'album-privado' ), array( 'status' => 404 ) );
		}
		$targets = self::page_targets( $p, '', admin_url( 'admin.php?page=apriv-pages&edit=' . $p->id ) );
		$res     = self::run( $targets );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'checked' => count( $targets ),
			'targets' => $res,
			'stamp'   => $p->updated_at,
		);
	}

	/** Revisa todo el álbum por tandas: from = primer texto de la tanda. */
	public static function check_all( WP_REST_Request $req ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'apriv_spell_off', __( 'El corrector está desactivado en Ajustes.', 'album-privado' ), array( 'status' => 400 ) );
		}
		$all   = self::all_targets();
		$from  = max( 0, (int) $req->get_param( 'from' ) );
		$batch = array();
		$size  = 0;
		for ( $i = $from; $i < count( $all ); $i++ ) {
			$l = strlen( $all[ $i ]['text'] ) + 2;
			if ( $batch && $size + $l > self::CHUNK_CHARS ) {
				break;
			}
			$batch[] = $all[ $i ];
			$size   += $l;
		}
		$res = self::run( $batch );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$next = $from + count( $batch );
		return array(
			'total'   => count( $all ),
			'done'    => $next,
			'next'    => $next < count( $all ) ? $next : null,
			'targets' => $res,
		);
	}

	/** Aplica una corrección a un texto concreto. */
	public static function apply( WP_REST_Request $req ) {
		$key  = (string) $req->get_param( 'key' );
		$off  = (int) $req->get_param( 'offset' );
		$len  = (int) $req->get_param( 'length' );
		$bad  = (string) $req->get_param( 'bad' );
		$new  = sanitize_textarea_field( (string) $req->get_param( 'replacement' ) );
		$cur  = self::get_text( $key );
		$fail = new WP_Error( 'apriv_spell_stale', __( 'Ese texto ha cambiado desde la revisión. Vuelve a revisar.', 'album-privado' ), array( 'status' => 409 ) );
		if ( null === $cur || $off < 0 || self::sub16( $cur, $off, $len ) !== $bad ) {
			return $fail;
		}
		$fixed = self::sub16( $cur, 0, $off ) . $new . self::sub16( $cur, $off + $len );
		$out   = self::set_text( $key, $cur, $fixed );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$out['text'] = $fixed;
		return $out;
	}

	/* ---------- leer y escribir un texto por su clave ---------- */

	private static function parse( $key ) {
		return explode( ':', $key );
	}

	public static function get_text( $key ) {
		$k = self::parse( $key );
		if ( 'opt' === $k[0] && isset( self::OPTIONS[ $k[1] ?? '' ] ) ) {
			return (string) get_option( $k[1], '' );
		}
		if ( 'sec' === $k[0] ) {
			$s = APriv_Store::section( (int) ( $k[1] ?? 0 ) );
			if ( ! $s ) {
				return null;
			}
			if ( in_array( $k[2] ?? '', array( 'title', 'text' ), true ) ) {
				return (string) $s->{$k[2]};
			}
			$l = json_decode( (string) $s->layout, true );
			return isset( $k[4] ) && isset( $l['items'][ (int) $k[3] ][ $k[4] ] ) ? (string) $l['items'][ (int) $k[3] ][ $k[4] ] : null;
		}
		if ( 'page' === $k[0] && count( $k ) === 5 && in_array( $k[2], array( 'draft', 'approved' ), true ) && in_array( $k[4], array( 'caption', 'text' ), true ) ) {
			$p = APriv_Store::page( (int) $k[1] );
			$l = $p ? json_decode( (string) $p->{$k[2]}, true ) : null;
			return isset( $l['items'][ (int) $k[3] ][ $k[4] ] ) ? (string) $l['items'][ (int) $k[3] ][ $k[4] ] : null;
		}
		return null;
	}

	private static function set_text( $key, $old, $new ) {
		$k = self::parse( $key );
		if ( 'opt' === $k[0] ) {
			update_option( $k[1], 'apriv_title' === $k[1] ? sanitize_text_field( $new ) : $new );
			return array();
		}
		if ( 'sec' === $k[0] ) {
			$s = APriv_Store::section( (int) $k[1] );
			if ( in_array( $k[2], array( 'title', 'text' ), true ) ) {
				APriv_Store::update_section( $s->id, array( $k[2] => 'title' === $k[2] ? sanitize_text_field( $new ) : $new ) );
				return array();
			}
			$l = json_decode( (string) $s->layout, true );
			$l['items'][ (int) $k[3] ][ $k[4] ] = $new;
			$clean = APriv_Layout::sanitize( $l, 0, 'section' );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			APriv_Store::update_section( $s->id, array( 'layout' => wp_json_encode( $clean ) ) );
			return array();
		}
		// Página: se corrige la versión revisada y también la otra si tiene exactamente el mismo texto.
		$p     = APriv_Store::page( (int) $k[1] );
		$item  = (int) $k[3];
		$field = $k[4];
		$upd   = array();
		$out   = array( 'page' => (int) $p->id );
		foreach ( array( 'draft', 'approved' ) as $v ) {
			$l = $p->$v ? json_decode( (string) $p->$v, true ) : null;
			if ( ! is_array( $l ) || ! isset( $l['items'][ $item ][ $field ] ) ) {
				continue;
			}
			if ( $v !== $k[2] && (string) $l['items'][ $item ][ $field ] !== $old ) {
				continue;
			}
			$l['items'][ $item ][ $field ] = $new;
			$clean = APriv_Layout::sanitize( $l, (int) $p->collaborator_id );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$upd[ $v ]       = wp_json_encode( $clean );
			$out[ $v . 'Layout' ] = $clean;
		}
		if ( isset( $upd['draft'] ) ) {
			$upd['updated_at'] = APriv_Store::now(); // cambia la versión: el botón de aprobar debe conocerla
			$out['stamp']      = $upd['updated_at'];
		}
		if ( $upd ) {
			APriv_Store::update_page( $p->id, $upd );
		}
		return $out;
	}
}
