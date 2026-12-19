<?php
defined( 'ABSPATH' ) || exit;

/**
 * Acceso a datos.
 */
class APriv_Store {

	private static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'apriv_' . $name;
	}

	public static function now() {
		return current_time( 'mysql', true );
	}

	/* ---------- Colaboradores ---------- */

	public static function new_token() {
		return bin2hex( random_bytes( 24 ) );
	}

	public static function collaborators() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'collaborators' ) . ' ORDER BY id ASC' );
	}

	public static function collaborator( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'collaborators' ) . ' WHERE id = %d', $id ) );
	}

	public static function collaborator_by_token( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{48}$/', $token ) ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'collaborators' ) . ' WHERE token = %s AND active = 1', $token ) );
		return ( $row && hash_equals( $row->token, $token ) ) ? $row : null;
	}

	public static function add_collaborator( $name, $email ) {
		global $wpdb;
		$wpdb->insert(
			self::t( 'collaborators' ),
			array(
				'name'       => $name,
				'email'      => $email,
				'token'      => self::new_token(),
				'active'     => 1,
				'created_at' => self::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update_collaborator( $id, $data ) {
		global $wpdb;
		return $wpdb->update( self::t( 'collaborators' ), $data, array( 'id' => $id ) );
	}

	public static function delete_collaborator( $id ) {
		global $wpdb;
		foreach ( self::files_of( $id ) as $f ) {
			APriv_Files::delete_file( $f );
		}
		$wpdb->delete( self::t( 'pages' ), array( 'collaborator_id' => $id ) );
		$wpdb->delete( self::t( 'collaborators' ), array( 'id' => $id ) );
	}

	/* ---------- Páginas ---------- */

	public static function page( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'pages' ) . ' WHERE id = %d', $id ) );
	}

	public static function pages_of( $collab_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'pages' ) . ' WHERE collaborator_id = %d ORDER BY sort ASC, id ASC', $collab_id ) );
	}

	public static function pages_by_status( $status ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'pages' ) . ' WHERE status = %s ORDER BY updated_at ASC', $status ) );
	}

	/**
	 * Páginas con versión aprobada, en el orden del álbum: por sección (las que no
	 * tienen sección van al final) y, dentro de cada una, por el orden que fijes.
	 * section_id se devuelve a 0 si la sección ya no existe.
	 */
	public static function approved_pages() {
		global $wpdb;
		$p = self::t( 'pages' );
		$c = self::t( 'collaborators' );
		$s = self::t( 'sections' );
		return $wpdb->get_results(
			"SELECT p.*, c.name AS author, COALESCE(s.id, 0) AS section
			 FROM $p p INNER JOIN $c c ON c.id = p.collaborator_id
			 LEFT JOIN $s s ON s.id = p.section_id
			 WHERE p.approved IS NOT NULL AND p.approved <> ''
			 ORDER BY CASE WHEN s.id IS NULL THEN 1 ELSE 0 END ASC, s.sort ASC, s.id ASC, p.album_sort ASC, c.id ASC, p.sort ASC, p.id ASC"
		);
	}

	public static function next_album_sort() {
		global $wpdb;
		return 1 + (int) $wpdb->get_var( 'SELECT COALESCE(MAX(album_sort),0) FROM ' . self::t( 'pages' ) );
	}

	/**
	 * Cuántas páginas o portadas usan cada fichero: id => número.
	 * Cuenta borradores y versiones publicadas (una vez por página), portadas de
	 * sección e imagen de la portada principal.
	 */
	public static function file_usage() {
		global $wpdb;
		$count = array();
		$add   = function ( $ids ) use ( &$count ) {
			foreach ( array_unique( $ids ) as $id ) {
				$count[ $id ] = ( $count[ $id ] ?? 0 ) + 1;
			}
		};
		foreach ( $wpdb->get_results( 'SELECT draft, approved FROM ' . self::t( 'pages' ) ) as $p ) {
			$add(
				array_merge(
					APriv_Layout::file_ids( json_decode( (string) $p->draft, true ) ),
					APriv_Layout::file_ids( json_decode( (string) $p->approved, true ) )
				)
			);
		}
		foreach ( self::sections() as $s ) {
			$ids = APriv_Layout::file_ids( json_decode( (string) $s->layout, true ) );
			if ( $s->image_id ) {
				$ids[] = (int) $s->image_id;
			}
			$add( $ids );
		}
		$cover = (int) get_option( 'apriv_cover_image', 0 );
		if ( $cover ) {
			$add( array( $cover ) );
		}
		return $count;
	}

	/* ---------- Secciones ---------- */

	public static function sections() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'sections' ) . ' ORDER BY sort ASC, id ASC' );
	}

	public static function section( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'sections' ) . ' WHERE id = %d', $id ) );
	}

	public static function add_section( $title ) {
		global $wpdb;
		$sort = 1 + (int) $wpdb->get_var( 'SELECT COALESCE(MAX(sort),0) FROM ' . self::t( 'sections' ) );
		$wpdb->insert(
			self::t( 'sections' ),
			array(
				'title'  => $title,
				'text'   => '',
				'style'  => 'text',
				'layout' => wp_json_encode( APriv_Layout::empty_layout() ),
				'sort'   => $sort,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update_section( $id, $data ) {
		global $wpdb;
		return $wpdb->update( self::t( 'sections' ), $data, array( 'id' => $id ) );
	}

	/** Borra la sección; sus páginas pasan a «sin sección». */
	public static function delete_section( $id ) {
		global $wpdb;
		$wpdb->update( self::t( 'pages' ), array( 'section_id' => 0 ), array( 'section_id' => $id ) );
		$wpdb->delete( self::t( 'sections' ), array( 'id' => $id ) );
		self::gc_section_files( 0 );
	}

	/** Borra ficheros de portadas de sección que ya no se usan. */
	public static function gc_section_files( $min_age = HOUR_IN_SECONDS ) {
		$used = array();
		foreach ( self::sections() as $s ) {
			$used   = array_merge( $used, APriv_Layout::file_ids( json_decode( (string) $s->layout, true ) ) );
			$used[] = (int) $s->image_id;
		}
		$used  = array_flip( $used );
		$limit = gmdate( 'Y-m-d H:i:s', time() - $min_age );
		foreach ( array( 'section', 'section_bg', 'section_img' ) as $kind ) {
			foreach ( self::files_by_kind( $kind ) as $f ) {
				if ( ! isset( $used[ (int) $f->id ] ) && $f->created_at <= $limit ) {
					APriv_Files::delete_file( $f );
				}
			}
		}
	}

	public static function count_pending() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'pages' ) . " WHERE status = 'pending'" );
	}

	/** Límite de páginas de un colaborador: el suyo propio o, si no tiene, el general. */
	public static function max_pages( $collab ) {
		$own = $collab ? (int) ( $collab->max_pages ?? 0 ) : 0;
		return $own > 0 ? $own : (int) get_option( 'apriv_max_pages', 3 );
	}

	/** Hace hueco en el orden del álbum justo después de $album_sort. */
	public static function shift_album_after( $album_sort ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'pages' ) . ' SET album_sort = album_sort + 1 WHERE album_sort > %d', $album_sort ) );
	}

	/** Crea una página vacía al final o, con $after_id, justo detrás de esa página. */
	public static function add_page( $collab_id, $after_id = 0 ) {
		global $wpdb;
		$after = $after_id ? self::page( $after_id ) : null;
		if ( $after && (int) $after->collaborator_id === (int) $collab_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'pages' ) . ' SET sort = sort + 1 WHERE collaborator_id = %d AND sort > %d', $collab_id, $after->sort ) );
			$sort = (int) $after->sort;
		} else {
			$sort = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(sort),0) FROM ' . self::t( 'pages' ) . ' WHERE collaborator_id = %d', $collab_id ) );
		}
		$wpdb->insert(
			self::t( 'pages' ),
			array(
				'collaborator_id' => $collab_id,
				'sort'            => $sort + 1,
				'draft'           => wp_json_encode( APriv_Layout::empty_layout() ),
				'status'          => 'draft',
				'updated_at'      => self::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update_page( $id, $data ) {
		global $wpdb;
		return $wpdb->update( self::t( 'pages' ), $data, array( 'id' => $id ) );
	}

	public static function delete_page( $id ) {
		global $wpdb;
		return $wpdb->delete( self::t( 'pages' ), array( 'id' => $id ) );
	}

	/* ---------- Ficheros ---------- */

	public static function file( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'files' ) . ' WHERE id = %d', $id ) );
	}

	public static function files_of( $collab_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'files' ) . ' WHERE collaborator_id = %d', $collab_id ) );
	}

	public static function files_by_kind_all() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'files' ) );
	}

	public static function files_by_kind( $kind ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'files' ) . ' WHERE kind = %s ORDER BY id ASC', $kind ) );
	}

	public static function add_file( $data ) {
		global $wpdb;
		$data['created_at'] = self::now();
		$wpdb->insert( self::t( 'files' ), $data );
		return (int) $wpdb->insert_id;
	}

	public static function delete_file_row( $id ) {
		global $wpdb;
		return $wpdb->delete( self::t( 'files' ), array( 'id' => $id ) );
	}

	/** ¿Aparece el fichero en alguna página aprobada? */
	public static function file_is_approved( $file_id ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( ',' . (int) $file_id . ',' ) . '%';
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'pages' ) . ' WHERE approved_files LIKE %s LIMIT 1', $like ) );
	}

	/**
	 * Borra ficheros de un colaborador que ya no usa ninguna página
	 * (ni borrador ni versión aprobada) y que tienen más de una hora.
	 */
	public static function garbage_collect( $collab_id, $min_age = HOUR_IN_SECONDS ) {
		$used = array();
		foreach ( self::pages_of( $collab_id ) as $p ) {
			foreach ( array( $p->draft, $p->approved ) as $json ) {
				$used = array_merge( $used, APriv_Layout::file_ids( json_decode( (string) $json, true ) ) );
			}
		}
		$used  = array_flip( $used );
		$limit = gmdate( 'Y-m-d H:i:s', time() - $min_age );
		foreach ( self::files_of( $collab_id ) as $f ) {
			if ( ! isset( $used[ (int) $f->id ] ) && $f->created_at <= $limit ) {
				APriv_Files::delete_file( $f );
			}
		}
	}

	/** Borra todas las tablas (desinstalación). */
	public static function drop_all() {
		global $wpdb;
		foreach ( array( 'collaborators', 'pages', 'files', 'sections' ) as $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::t( $t ) ); // phpcs:ignore
		}
	}
}
