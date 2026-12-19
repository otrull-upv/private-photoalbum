<?php
/**
 * Solo borra datos si se marcó la opción en Ajustes.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! (int) get_option( 'apriv_delete_data' ) ) {
	return;
}

require_once __DIR__ . '/includes/class-apriv-store.php';
require_once __DIR__ . '/includes/class-apriv-files.php';

APriv_Files::delete_all();
APriv_Store::drop_all();

foreach ( array( 'apriv_title', 'apriv_welcome', 'apriv_music', 'apriv_music_autoplay', 'apriv_slide_seconds', 'apriv_import_keys', 'apriv_cover_style', 'apriv_cover_text', 'apriv_cover_image', 'apriv_show_authors', 'apriv_recipient', 'apriv_notify_email', 'apriv_max_pages', 'apriv_delete_data', 'apriv_dir', 'apriv_db_version', 'apriv_editor_page', 'apriv_viewer_page', 'apriv_lt_enabled', 'apriv_lt_url', 'apriv_lt_lang' ) as $o ) {
	delete_option( $o );
}
delete_metadata( 'user', 0, 'apriv_lang', '', true );
