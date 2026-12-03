<?php
/**
 * Plugin Name:       RankCiter: SEO & AI Visibility Checker
 * Description:       See when ChatGPT, Claude, Perplexity and other AI tools read your site, which visitors they send you, and how ready each page is to be quoted in AI answers.
 * Version:           1.0.6
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            RankCiter
 * Author URI:        https://rankciter.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rankciter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RANKCITER_VERSION', '1.0.6' );
define( 'RANKCITER_FILE', __FILE__ );
define( 'RANKCITER_DIR', plugin_dir_path( __FILE__ ) );
define( 'RANKCITER_URL', plugin_dir_url( __FILE__ ) );
// For testing against another server, define RANKCITER_API in wp-config.php.
if ( ! defined( 'RANKCITER_API' ) ) {
	define( 'RANKCITER_API', 'https://rankciter.com/api/connect' );
}

require_once RANKCITER_DIR . 'includes/class-rankciter-tracker.php';
require_once RANKCITER_DIR . 'includes/class-rankciter-ready.php';
require_once RANKCITER_DIR . 'includes/class-rankciter-checks.php';
require_once RANKCITER_DIR . 'includes/class-rankciter-fixes.php';
require_once RANKCITER_DIR . 'includes/class-rankciter-admin.php';
require_once RANKCITER_DIR . 'includes/class-rankciter-selftest.php';

register_activation_hook( __FILE__, array( 'RankCiter_Tracker', 'install' ) );
register_activation_hook( __FILE__, array( 'RankCiter_Fixes', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RankCiter_Tracker', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'RankCiter_Fixes', 'deactivate' ) );

RankCiter_Tracker::init();
RankCiter_Ready::init();
RankCiter_Fixes::init();
RankCiter_Admin::init();
RankCiter_SelfTest::init();
