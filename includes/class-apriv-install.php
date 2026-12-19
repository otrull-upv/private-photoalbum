<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tablas, opciones por defecto y páginas iniciales.
 */
class APriv_Install {

	const DB_VERSION = '4';

	public static function activate() {
		self::create_tables();
		add_option( 'apriv_title', 'Nuestro álbum' );
		add_option( 'apriv_recipient', 0 );
		add_option( 'apriv_notify_email', get_option( 'admin_email' ) );
		add_option( 'apriv_max_pages', 3 );
		add_option( 'apriv_welcome', '' );
		add_option( 'apriv_cover_style', 'collage' );
		add_option( 'apriv_cover_text', '' );
		add_option( 'apriv_cover_image', 0 );
		add_option( 'apriv_show_authors', 1 );
		add_option( 'apriv_delete_data', 0 );
		self::create_pages();
		APriv_Files::dir(); // Crea la carpeta protegida.
	}

	public static function maybe_upgrade() {
		if ( get_option( 'apriv_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$p}apriv_collaborators (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			email varchar(190) NOT NULL DEFAULT '',
			token char(48) NOT NULL,
			active tinyint(1) NOT NULL DEFAULT 1,
			max_pages int(11) NOT NULL DEFAULT 0,
			lang varchar(5) NOT NULL DEFAULT 'es',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$p}apriv_pages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			collaborator_id bigint(20) unsigned NOT NULL,
			sort int(11) NOT NULL DEFAULT 0,
			draft longtext NULL,
			approved longtext NULL,
			approved_files text NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			section_id bigint(20) unsigned NOT NULL DEFAULT 0,
			album_sort int(11) NOT NULL DEFAULT 0,
			note text NULL,
			updated_at datetime NOT NULL,
			approved_at datetime NULL,
			PRIMARY KEY  (id),
			KEY collaborator_id (collaborator_id)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$p}apriv_files (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			collaborator_id bigint(20) unsigned NOT NULL DEFAULT 0,
			kind varchar(20) NOT NULL,
			filename varchar(100) NOT NULL,
			mime varchar(50) NOT NULL,
			width int(11) NOT NULL DEFAULT 0,
			height int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY collaborator_id (collaborator_id)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$p}apriv_sections (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(190) NOT NULL DEFAULT '',
			text text NULL,
			style varchar(20) NOT NULL DEFAULT 'text',
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			layout longtext NULL,
			sort int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
			) $charset;"
		);

		update_option( 'apriv_db_version', self::DB_VERSION );
	}

	/**
	 * Crea las páginas del editor y del visor si no existen.
	 */
	public static function create_pages() {
		$pages = array(
			'apriv_editor_page' => array( 'Álbum – mi página', '[album_privado_editor]' ),
			'apriv_viewer_page' => array( 'Álbum', '[album_privado]' ),
		);
		foreach ( $pages as $option => $def ) {
			$id = (int) get_option( $option );
			if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_title'   => $def[0],
					'post_content' => $def[1],
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				update_option( $option, $id );
			}
		}
	}
}
