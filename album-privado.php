<?php
/**
 * Plugin Name:       Álbum privado
 * Description:       Álbum de fotos tipo scrapbook. Los colaboradores, con un enlace personal, montan su página (fotos, marcos, filtros, fondos y comentarios); tú las revisas y solo el destinatario (y los colaboradores) pueden ver el álbum.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Oscar Trull
 * License:           GPL-2.0-or-later
 * Text Domain:       album-privado
 */

defined( 'ABSPATH' ) || exit;

define( 'APRIV_VERSION', '2.0.0' );
define( 'APRIV_FILE', __FILE__ );
define( 'APRIV_DIR', plugin_dir_path( __FILE__ ) );
define( 'APRIV_URL', plugin_dir_url( __FILE__ ) );

require_once APRIV_DIR . 'includes/class-apriv-i18n.php';
require_once APRIV_DIR . 'includes/class-apriv-install.php';
require_once APRIV_DIR . 'includes/class-apriv-store.php';
require_once APRIV_DIR . 'includes/class-apriv-auth.php';
require_once APRIV_DIR . 'includes/class-apriv-files.php';
require_once APRIV_DIR . 'includes/class-apriv-layout.php';
require_once APRIV_DIR . 'includes/class-apriv-rest.php';
require_once APRIV_DIR . 'includes/class-apriv-front.php';
require_once APRIV_DIR . 'includes/class-apriv-admin.php';
require_once APRIV_DIR . 'includes/class-apriv-organize.php';
require_once APRIV_DIR . 'includes/class-apriv-import.php';
require_once APRIV_DIR . 'includes/class-apriv-pages.php';
require_once APRIV_DIR . 'includes/class-apriv-export.php';
require_once APRIV_DIR . 'includes/class-apriv-spell.php';

register_activation_hook( __FILE__, array( 'APriv_Install', 'activate' ) );

add_action(
	'plugins_loaded',
	function () {
		APriv_I18n::init();
		APriv_Install::maybe_upgrade();
		APriv_Auth::init();
		APriv_Files::init();
		APriv_Rest::init();
		APriv_Import::init();
		APriv_Pages_Admin::init();
		APriv_Export::init();
		APriv_Spell::init();
		APriv_Front::init();
		if ( is_admin() ) {
			APriv_Admin::init();
			APriv_Organize::init();
		}
	}
);
