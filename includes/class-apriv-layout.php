<?php
defined( 'ABSPATH' ) || exit;

/**
 * Formato de una página del scrapbook y su validación en el servidor.
 *
 * Página (lienzo lógico de 1200 × 800):
 * {
 *   "bg":    { "type": "none|color|catalog|own", "color": "#rrggbb", "fileId": 12 },
 *   "items": [
 *     { "type": "photo", "fileId": 5, "frame": "polaroid", "filter": "sepia",
 *       "caption": "…", "font": "caveat", "color": "#333333", "size": 26,
 *       "left": 600, "top": 400, "angle": -4, "scaleX": 1, "scaleY": 1 },
 *     { "type": "text", "text": "…", "font": "…", "color": "…", "size": 40,
 *       "width": 400, "left": …, "top": …, "angle": …, "scaleX": …, "scaleY": … }
 *   ]
 * }
 */
class APriv_Layout {

	const W         = 1200;
	const H         = 800;
	const MAX_ITEMS = 40;

	public static function frames() {
		return array(
			'none'     => 'Sin marco',
			'border'   => 'Borde blanco',
			'polaroid' => 'Polaroid',
			'shadow'   => 'Sombra',
			'rounded'  => 'Esquinas redondeadas',
			'tape'     => 'Con cinta adhesiva',
		);
	}

	public static function filters() {
		return array(
			'none'        => 'Original',
			'grayscale'   => 'Blanco y negro',
			'sepia'       => 'Sepia',
			'vintage'     => 'Vintage',
			'kodachrome'  => 'Kodachrome',
			'technicolor' => 'Technicolor',
			'brownie'     => 'Cálido',
		);
	}

	public static function fonts() {
		return array(
			'caveat'   => array( 'Manuscrita', 'Caveat, "Segoe Print", cursive' ),
			'playfair' => array( 'Elegante', '"Playfair Display", Georgia, serif' ),
			'georgia'  => array( 'Georgia', 'Georgia, "Times New Roman", serif' ),
			'arial'    => array( 'Arial', 'Arial, Helvetica, sans-serif' ),
			'trebuchet' => array( 'Trebuchet', '"Trebuchet MS", Tahoma, sans-serif' ),
			'courier'  => array( 'Máquina de escribir', '"Courier New", Courier, monospace' ),
			'comic'    => array( 'Informal', '"Comic Sans MS", "Comic Neue", cursive' ),
		);
	}

	public static function empty_layout() {
		return array(
			'bg'    => array(
				'type'  => 'color',
				'color' => '#f6f1e7',
			),
			'items' => array(),
		);
	}

	private static function num( $v, $min, $max, $def ) {
		if ( ! is_numeric( $v ) ) {
			return $def;
		}
		$v = (float) $v;
		return round( max( $min, min( $max, $v ) ), 3 );
	}

	private static function color( $v, $def ) {
		$c = sanitize_hex_color( is_string( $v ) ? $v : '' );
		return $c ? $c : $def;
	}

	private static function pick( $v, $allowed, $def ) {
		return ( is_string( $v ) && isset( $allowed[ $v ] ) ) ? $v : $def;
	}

	private static function text( $v, $max ) {
		$v = is_string( $v ) ? sanitize_textarea_field( $v ) : '';
		return mb_substr( $v, 0, $max );
	}

	/**
	 * Limpia y valida una página enviada por un colaborador.
	 *
	 * @return array|WP_Error
	 */
	public static function sanitize( $data, $collab_id, $mode = 'collab' ) {
		// En las portadas de sección (las diseñas tú) las fotos y fondos propios son de tipo «section».
		$photo_kind = 'section' === $mode ? 'section' : 'photo';
		$bg_kind    = 'section' === $mode ? 'section_bg' : 'background';
		$owner      = 'section' === $mode ? 0 : (int) $collab_id;
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'apriv_layout', 'Formato de página no válido.', array( 'status' => 400 ) );
		}
		$out = self::empty_layout();

		// Fondo.
		$bg = isset( $data['bg'] ) && is_array( $data['bg'] ) ? $data['bg'] : array();
		$type = self::pick( $bg['type'] ?? '', array_flip( array( 'none', 'color', 'catalog', 'own' ) ), 'color' );
		$out['bg'] = array(
			'type'  => $type,
			'color' => self::color( $bg['color'] ?? '', '#f6f1e7' ),
		);
		if ( 'catalog' === $type || 'own' === $type ) {
			$f    = APriv_Store::file( absint( $bg['fileId'] ?? 0 ) );
			$okay = $f && ( ( 'catalog' === $type && 'catalog_bg' === $f->kind )
				|| ( 'own' === $type && $bg_kind === $f->kind && (int) $f->collaborator_id === $owner ) );
			if ( ! $okay ) {
				return new WP_Error( 'apriv_layout', 'El fondo elegido no es válido.', array( 'status' => 400 ) );
			}
			$out['bg']['fileId'] = (int) $f->id;
		}

		// Elementos.
		$items = isset( $data['items'] ) && is_array( $data['items'] ) ? array_slice( $data['items'], 0, self::MAX_ITEMS ) : array();
		$fonts = self::fonts();
		foreach ( $items as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$common = array(
				'left'   => self::num( $it['left'] ?? 0, -self::W, 2 * self::W, self::W / 2 ),
				'top'    => self::num( $it['top'] ?? 0, -self::H, 2 * self::H, self::H / 2 ),
				'angle'  => self::num( $it['angle'] ?? 0, -360, 360, 0 ),
				'scaleX' => self::num( $it['scaleX'] ?? 1, 0.05, 8, 1 ),
				'scaleY' => self::num( $it['scaleY'] ?? 1, 0.05, 8, 1 ),
				'font'   => self::pick( $it['font'] ?? '', $fonts, 'caveat' ),
				'color'  => self::color( $it['color'] ?? '', '#333333' ),
				'size'   => self::num( $it['size'] ?? 26, 10, 120, 26 ),
			);
			$type = $it['type'] ?? '';
			if ( 'photo' === $type ) {
				$f = APriv_Store::file( absint( $it['fileId'] ?? 0 ) );
				if ( ! $f || $photo_kind !== $f->kind || (int) $f->collaborator_id !== $owner ) {
					continue; // Foto ajena o inexistente: se descarta.
				}
				$out['items'][] = array_merge(
					array(
						'type'    => 'photo',
						'fileId'  => (int) $f->id,
						'frame'   => self::pick( $it['frame'] ?? '', self::frames(), 'polaroid' ),
						'filter'  => self::pick( $it['filter'] ?? '', self::filters(), 'none' ),
						'caption' => self::text( $it['caption'] ?? '', 600 ),
					),
					$common
				);
			} elseif ( 'text' === $type ) {
				$text = self::text( $it['text'] ?? '', 1000 );
				if ( '' === trim( $text ) ) {
					continue;
				}
				$out['items'][] = array_merge(
					array(
						'type'  => 'text',
						'text'  => $text,
						'width' => self::num( $it['width'] ?? 400, 40, self::W * 2, 400 ),
					),
					$common
				);
			}
		}
		return $out;
	}

	/**
	 * Solo para el administrador: las fotos pegadas desde otra página que no pertenecen
	 * al dueño de esta (u otro tipo, p. ej. de una portada de sección) se copian para él.
	 * Modifica $data y devuelve el mapa id antiguo => id nuevo.
	 */
	public static function adopt( &$data, $owner, $mode = 'collab' ) {
		$photo_kind = 'section' === $mode ? 'section' : 'photo';
		$owner      = 'section' === $mode ? 0 : (int) $owner;
		$remap      = array();
		if ( ! is_array( $data ) || empty( $data['items'] ) || ! is_array( $data['items'] ) ) {
			return $remap;
		}
		foreach ( $data['items'] as &$it ) {
			if ( ! is_array( $it ) || 'photo' !== ( $it['type'] ?? '' ) || empty( $it['fileId'] ) ) {
				continue;
			}
			$old = absint( $it['fileId'] );
			if ( isset( $remap[ $old ] ) ) {
				$it['fileId'] = $remap[ $old ];
				continue;
			}
			$f = APriv_Store::file( $old );
			if ( ! $f || ( $photo_kind === $f->kind && (int) $f->collaborator_id === $owner ) ) {
				continue;
			}
			$new = APriv_Files::clone_file( $f, $owner, $photo_kind );
			if ( $new ) {
				$remap[ $old ] = $new;
				$it['fileId']  = $new;
			}
		}
		unset( $it );
		return $remap;
	}

	/** IDs de ficheros usados por una página. */
	public static function file_ids( $layout ) {
		$ids = array();
		if ( ! is_array( $layout ) ) {
			return $ids;
		}
		if ( ! empty( $layout['bg']['fileId'] ) ) {
			$ids[] = (int) $layout['bg']['fileId'];
		}
		foreach ( (array) ( $layout['items'] ?? array() ) as $it ) {
			if ( ! empty( $it['fileId'] ) ) {
				$ids[] = (int) $it['fileId'];
			}
		}
		return $ids;
	}

	/** Configuración que necesitan los scripts. */
	public static function js_config() {
		$fonts = array();
		foreach ( self::fonts() as $k => $f ) {
			$fonts[ $k ] = array(
				'label'  => $f[0],
				'family' => $f[1],
			);
		}
		return array(
			'W'       => self::W,
			'H'       => self::H,
			'frames'  => self::frames(),
			'filters' => self::filters(),
			'fonts'   => $fonts,
		);
	}
}
