<?php
/**
 * Plugin Name:       MusicMap
 * Plugin URI:        https://jongle.me/musicmap
 * Description:       Location-aware music player. Add the [musicmap] shortcode to any page. Settings and data live under the MusicMap admin menu.
 * Version:           1.48.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Jongle
 * Author URI:        https://jongle.me
 * License:           MusicMap Source Available License
 * Text Domain:       musicmap
 * Update URI:        https://github.com/Jongle23/musicmap
 */

defined( 'ABSPATH' ) || exit;

define( 'MUSICMAP_VERSION', '1.48.0' );
define( 'MUSICMAP_FILE', __FILE__ );
define( 'MUSICMAP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MUSICMAP_URL', plugin_dir_url( __FILE__ ) );

require_once MUSICMAP_DIR . 'includes/class-musicmap-settings.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-store.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-api.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-shortcode.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-channels.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-preview.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-reports.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-sync.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-popular.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-tours.php';
require_once MUSICMAP_DIR . 'includes/class-musicmap-updater.php';

register_activation_hook( __FILE__, array( 'MusicMap_Store', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MusicMap_Store', 'unschedule' ) );

add_action( 'plugins_loaded', array( 'MusicMap_Store', 'maybe_upgrade' ) );
add_action( 'init', array( 'MusicMap_Store', 'schedule' ) );

MusicMap_Settings::init();
MusicMap_Updater::init();
MusicMap_Api::init();
MusicMap_Tours::init();
MusicMap_Shortcode::init();
MusicMap_Channels::init();
MusicMap_Preview::init();
MusicMap_Reports::init();
MusicMap_Sync::init();
MusicMap_Popular::init();

if ( is_admin() ) {
	require_once MUSICMAP_DIR . 'includes/class-musicmap-admin-data.php';
	MusicMap_Admin_Data::init();
}
