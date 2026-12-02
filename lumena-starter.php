<?php
/**
 * Plugin Name:       Lumena Starter
 * Description:       One-click starter sites for the Lumena theme: pages, menu, style variation and reading settings, with a clean undo, and export of the current site as a new starter.
 * Version:           1.3.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lumena-starter
 *
 * @package LumenaStarter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LUMENA_STARTER_VERSION', '1.3.0' );
define( 'LUMENA_STARTER_DIR', __DIR__ );
define( 'LUMENA_STARTER_URL', plugins_url( '', __FILE__ ) );

require_once __DIR__ . '/includes/class-registry.php';
require_once __DIR__ . '/includes/class-importer.php';
require_once __DIR__ . '/includes/class-exporter.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-admin.php';
	Lumena_Starter_Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-cli.php';
	WP_CLI::add_command( 'lumena-starter', 'Lumena_Starter_CLI' );
}
