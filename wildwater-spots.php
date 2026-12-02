<?php
/**
 * Plugin Name:       Wildwater Spots
 * Plugin URI:        https://github.com/dominicjjohnson/wildwater-spots-plugin
 * Description:       Server-rendered, SEO-friendly water quality pages for open-water locations (beaches, lakes, rivers), synced nightly from open data sources such as the Environment Agency bathing water API. Includes a map block with distance search.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Miramedia
 * Author URI:        https://www.miramedia.co.uk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wildwater-spots
 */

defined( 'ABSPATH' ) || exit;

define( 'WWS_VERSION', '0.1.0' );
define( 'WWS_FILE', __FILE__ );
define( 'WWS_PATH', plugin_dir_path( __FILE__ ) );
define( 'WWS_URL', plugin_dir_url( __FILE__ ) );
define( 'WWS_POST_TYPE', 'wildwaterspot' );
define( 'WWS_TAX', 'wws_county' );

require_once WWS_PATH . 'includes/functions.php';
require_once WWS_PATH . 'includes/class-wws-settings.php';
require_once WWS_PATH . 'includes/class-wws-post-types.php';
require_once WWS_PATH . 'includes/sources/class-wws-source.php';
require_once WWS_PATH . 'includes/sources/class-wws-source-ea-bathing.php';
require_once WWS_PATH . 'includes/class-wws-sync.php';
require_once WWS_PATH . 'includes/class-wws-rest.php';
require_once WWS_PATH . 'includes/class-wws-blocks.php';
require_once WWS_PATH . 'includes/class-wws-templates.php';
require_once WWS_PATH . 'includes/class-wws-seo.php';
require_once WWS_PATH . 'includes/class-wws-meta-box.php';

WWS_Settings::init();
WWS_Post_Types::init();
WWS_Sync::init();
WWS_Rest::init();
WWS_Blocks::init();
WWS_Templates::init();
WWS_SEO::init();
WWS_Meta_Box::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WWS_PATH . 'includes/class-wws-cli.php';
	WP_CLI::add_command( 'wildwater', 'WWS_CLI' );
}

register_activation_hook( __FILE__, 'wws_activate' );
register_deactivation_hook( __FILE__, 'wws_deactivate' );

/**
 * Activation: register types so their rewrite rules exist, then flush.
 */
function wws_activate() {
	WWS_Post_Types::register();
	flush_rewrite_rules();
	WWS_Sync::schedule();
}

/**
 * Deactivation: remove the scheduled sync and our rewrite rules.
 */
function wws_deactivate() {
	wp_clear_scheduled_hook( WWS_Sync::CRON_HOOK );
	flush_rewrite_rules();
}
