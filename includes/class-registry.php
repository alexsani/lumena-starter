<?php
/**
 * Starter site registry.
 *
 * Every starter is a folder with a starter.json file:
 *
 *     starters/<slug>/starter.json   definition (see readme.txt for the format)
 *     starters/<slug>/screenshot.png preview shown in the admin
 *     starters/<slug>/content/*.html block markup used by the pages
 *     starters/<slug>/media/*        images imported into the media library
 *
 * Other plugins can add folders with the "lumena_starter_directories" filter.
 *
 * @package LumenaStarter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads and validates starter definitions.
 */
class Lumena_Starter_Registry {

	/**
	 * Cached starters, keyed by slug.
	 *
	 * @var array|null
	 */
	private static $starters = null;

	/**
	 * Returns all valid starters, keyed by slug.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$starters ) {
			return self::$starters;
		}

		/**
		 * Filters the folders scanned for starter sites. Each folder contains
		 * one sub-folder per starter.
		 *
		 * @param string[] $directories Absolute paths.
		 */
		$directories = apply_filters( 'lumena_starter_directories', array( LUMENA_STARTER_DIR . '/starters' ) );

		self::$starters = array();
		foreach ( (array) $directories as $directory ) {
			foreach ( (array) glob( trailingslashit( $directory ) . '*/starter.json' ) as $file ) {
				$starter = self::load( $file );
				if ( $starter ) {
					self::$starters[ $starter['slug'] ] = $starter;
				}
			}
		}

		uasort(
			self::$starters,
			function ( $a, $b ) {
				return $a['order'] - $b['order'];
			}
		);

		return self::$starters;
	}

	/**
	 * Returns one starter, or null.
	 *
	 * @param string $slug Starter slug.
	 * @return array|null
	 */
	public static function get( $slug ) {
		$all = self::all();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * Reads and normalizes a starter.json file.
	 *
	 * @param string $file Absolute path of starter.json.
	 * @return array|null
	 */
	private static function load( $file ) {
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $data ) || empty( $data['title'] ) || empty( $data['pages'] ) || ! is_array( $data['pages'] ) ) {
			return null;
		}

		$dir  = dirname( $file );
		$slug = sanitize_key( basename( $dir ) );

		$pages = self::items( $data['pages'] );
		$posts = self::items( isset( $data['posts'] ) ? (array) $data['posts'] : array() );
		if ( ! $pages ) {
			return null;
		}

		$fonts = array();
		foreach ( isset( $data['fonts'] ) ? (array) $data['fonts'] : array() as $font ) {
			if ( empty( $font['name'] ) || empty( $font['faces'] ) ) {
				continue;
			}
			$faces = array();
			foreach ( (array) $font['faces'] as $face ) {
				if ( empty( $face['file'] ) ) {
					continue;
				}
				$faces[] = array(
					'file'   => (string) $face['file'],
					'weight' => isset( $face['weight'] ) ? (string) $face['weight'] : '400',
					'style'  => isset( $face['style'] ) && 'italic' === $face['style'] ? 'italic' : 'normal',
				);
			}
			if ( ! $faces ) {
				continue;
			}
			$name     = sanitize_text_field( $font['name'] );
			$fallback = isset( $font['fallback'] ) ? sanitize_text_field( $font['fallback'] ) : 'sans-serif';
			$fonts[]  = array(
				'name'       => $name,
				'slug'       => sanitize_title( isset( $font['slug'] ) ? $font['slug'] : $name ),
				'fontFamily' => ( false !== strpos( $name, ' ' ) ? '"' . $name . '"' : $name ) . ', ' . $fallback,
				'use'        => isset( $font['use'] ) && in_array( $font['use'], array( 'headings', 'body' ), true ) ? $font['use'] : '',
				'faces'      => $faces,
			);
		}

		// Optional global styles file (title, settings, styles), written by the exporter.
		$styles_file = '';
		if ( ! empty( $data['styles'] ) ) {
			$candidate = realpath( $dir . '/' . basename( (string) $data['styles'] ) );
			if ( $candidate && is_file( $candidate ) ) {
				$styles_file = $candidate;
			}
		}

		$screenshot = file_exists( $dir . '/screenshot.png' ) ? $dir . '/screenshot.png' : '';

		return array(
			'slug'           => $slug,
			'dir'            => $dir,
			'title'          => (string) $data['title'],
			'description'    => isset( $data['description'] ) ? (string) $data['description'] : '',
			'order'          => isset( $data['order'] ) ? (int) $data['order'] : 10,
			'theme'          => isset( $data['theme'] ) ? (string) $data['theme'] : 'lumena',
			'plugins'        => isset( $data['plugins'] ) ? array_map( 'strval', (array) $data['plugins'] ) : array(),
			'styleVariation' => isset( $data['styleVariation'] ) ? (string) $data['styleVariation'] : null,
			'media'          => isset( $data['media'] ) ? (array) $data['media'] : array(),
			'fonts'          => $fonts,
			'stylesFile'     => $styles_file,
			'pages'          => $pages,
			'posts'          => $posts,
			'frontPage'      => isset( $data['frontPage'] ) ? sanitize_key( $data['frontPage'] ) : '',
			'postsPage'      => isset( $data['postsPage'] ) ? sanitize_key( $data['postsPage'] ) : '',
			'menu'           => isset( $data['menu'] ) ? array_map( 'sanitize_key', (array) $data['menu'] ) : array(),
			'options'        => isset( $data['options'] ) ? (array) $data['options'] : array(),
			'screenshot'     => $screenshot,
			'screenshotUrl'  => $screenshot ? self::path_to_url( $screenshot ) : '',
		);
	}

	/**
	 * Normalizes a list of pages or posts.
	 *
	 * @param array $list Raw entries.
	 * @return array
	 */
	private static function items( $list ) {
		$items = array();
		foreach ( $list as $item ) {
			if ( empty( $item['key'] ) || empty( $item['title'] ) || empty( $item['content'] ) ) {
				continue;
			}
			$date = isset( $item['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $item['date'] ) ? $item['date'] : '';
			$items[] = array(
				'key'           => sanitize_key( $item['key'] ),
				'title'         => (string) $item['title'],
				'slug'          => isset( $item['slug'] ) ? sanitize_title( $item['slug'] ) : '',
				'template'      => isset( $item['template'] ) ? sanitize_key( $item['template'] ) : '',
				'content'       => (array) $item['content'],
				'date'          => $date,
				'excerpt'       => isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '',
				'featuredImage' => isset( $item['featuredImage'] ) ? sanitize_key( $item['featuredImage'] ) : '',
				'categories'    => isset( $item['categories'] ) ? array_map( 'strval', (array) $item['categories'] ) : array(),
				'tags'          => isset( $item['tags'] ) ? array_map( 'strval', (array) $item['tags'] ) : array(),
			);
		}
		return $items;
	}

	/**
	 * Converts a file path inside wp-content to a URL.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private static function path_to_url( $path ) {
		$path    = wp_normalize_path( $path );
		$content = wp_normalize_path( WP_CONTENT_DIR );
		if ( 0 !== strpos( $path, $content ) ) {
			return '';
		}
		return content_url( substr( $path, strlen( $content ) ) );
	}
}
