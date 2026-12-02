<?php
/**
 * WP-CLI commands.
 *
 * @package LumenaStarter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage Lumena starter sites.
 */
class Lumena_Starter_CLI {

	/**
	 * Lists the available starter sites.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lumena-starter list
	 *
	 * @subcommand list
	 */
	public function list_() {
		$state = Lumena_Starter_Importer::state();
		$rows  = array();
		foreach ( Lumena_Starter_Registry::all() as $starter ) {
			$rows[] = array(
				'slug'   => $starter['slug'],
				'title'  => $starter['title'],
				'pages'  => count( $starter['pages'] ),
				'status' => $state && $state['slug'] === $starter['slug'] ? 'imported' : '',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'slug', 'title', 'pages', 'status' ) );
	}

	/**
	 * Imports a starter site.
	 *
	 * ## OPTIONS
	 *
	 * <slug>
	 * : Starter slug.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lumena-starter import studio
	 *
	 * @param array $args Positional arguments.
	 */
	public function import( $args ) {
		$result = Lumena_Starter_Importer::import( $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		foreach ( $result['notes'] as $note ) {
			WP_CLI::warning( $note );
		}
		WP_CLI::success( sprintf( 'Imported "%s": %d pages, %d images.', $args[0], count( $result['pages'] ), $result['media'] ) );
	}

	/**
	 * Exports the current site as a starter folder.
	 *
	 * ## OPTIONS
	 *
	 * --title=<title>
	 * : Starter title.
	 *
	 * [--slug=<slug>]
	 * : Folder name. Default: from the title.
	 *
	 * [--description=<description>]
	 * : Starter description.
	 *
	 * [--pages=<ids>]
	 * : Comma-separated page IDs. Default: the pages in the current menu, the home page and the posts page.
	 *
	 * [--dir=<dir>]
	 * : Folder that will contain the starter folder. Default: the current folder.
	 *
	 * [--no-styles]
	 * : Do not export colors, typography and fonts.
	 *
	 * [--no-tagline]
	 * : Do not export the site tagline.
	 *
	 * [--posts=<number>]
	 * : Number of latest blog posts to include. Use 0 for none.
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--zip]
	 * : Also create a zip file next to the folder.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lumena-starter export --title="Bakery" --dir=wp-content/plugins/lumena-starter/starters
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 */
	public function export( $args, $assoc_args ) {
		$pages = isset( $assoc_args['pages'] )
			? array_filter( array_map( 'absint', explode( ',', $assoc_args['pages'] ) ) )
			: Lumena_Starter_Exporter::default_page_ids();
		$dir   = isset( $assoc_args['dir'] ) ? $assoc_args['dir'] : getcwd();
		if ( ! is_dir( $dir ) ) {
			WP_CLI::error( sprintf( 'Folder not found: %s', $dir ) );
		}
		$exporter = new Lumena_Starter_Exporter();
		$result   = $exporter->export(
			array(
				'title'       => $assoc_args['title'],
				'slug'        => isset( $assoc_args['slug'] ) ? $assoc_args['slug'] : '',
				'description' => isset( $assoc_args['description'] ) ? $assoc_args['description'] : '',
				'pages'       => $pages,
				'styles'      => WP_CLI\Utils\get_flag_value( $assoc_args, 'styles', true ),
				'tagline'     => WP_CLI\Utils\get_flag_value( $assoc_args, 'tagline', true ),
				'posts'       => isset( $assoc_args['posts'] ) ? absint( $assoc_args['posts'] ) : 10,
			),
			realpath( $dir )
		);
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		foreach ( $result['notes'] as $note ) {
			WP_CLI::log( '- ' . $note );
		}
		if ( ! empty( $assoc_args['zip'] ) ) {
			$zip = Lumena_Starter_Exporter::zip( $result['dir'] );
			if ( is_wp_error( $zip ) ) {
				WP_CLI::error( $zip->get_error_message() );
			}
			WP_CLI::log( 'Zip: ' . $zip );
		}
		WP_CLI::success( 'Starter exported to ' . $result['dir'] );
	}

	/**
	 * Removes the imported starter site and restores the previous settings.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lumena-starter remove
	 */
	public function remove() {
		$result = Lumena_Starter_Importer::remove();
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		foreach ( $result['notes'] as $note ) {
			WP_CLI::warning( $note );
		}
		WP_CLI::success( sprintf( 'Starter removed: %d items moved to the trash.', $result['trashed'] ) );
	}
}
