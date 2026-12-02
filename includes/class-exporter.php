<?php
/**
 * Exports the current site as a starter folder or zip.
 *
 * Exported: the chosen pages (content and template), the latest posts
 * (with categories, tags and featured images), the images they use,
 * the navigation menu (page links), the home and posts pages, the tagline,
 * and optionally the global styles and the Font Library fonts they use.
 * IDs and URLs are replaced with tokens, so the starter works on any site.
 *
 * @package LumenaStarter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starter exporter.
 */
class Lumena_Starter_Exporter {

	/**
	 * Messages collected during the export.
	 *
	 * @var string[]
	 */
	private $notes = array();

	/**
	 * Pages to export: ID => key.
	 *
	 * @var array
	 */
	private $page_keys = array();

	/**
	 * Posts to export: ID => key.
	 *
	 * @var array
	 */
	private $post_keys = array();

	/**
	 * Exported media: attachment ID => key.
	 *
	 * @var array
	 */
	private $media_keys = array();

	/**
	 * Media entries for starter.json.
	 *
	 * @var array
	 */
	private $media = array();

	/**
	 * Target folder of the starter.
	 *
	 * @var string
	 */
	private $dir = '';

	/**
	 * Pages offered by default: the ones in the current menu plus the home
	 * and posts pages.
	 *
	 * @return int[]
	 */
	public static function default_page_ids() {
		$ids = array();
		$nav = self::current_navigation();
		if ( $nav ) {
			foreach ( self::navigation_page_ids( $nav ) as $id ) {
				$ids[] = $id;
			}
		}
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
			$id = (int) get_option( $option );
			if ( $id && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * The navigation menu used by navigation blocks without a menu: the most
	 * recently created one.
	 *
	 * @return WP_Post|null
	 */
	public static function current_navigation() {
		$posts = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		return $posts ? $posts[0] : null;
	}

	/**
	 * Page IDs linked from a navigation menu, in order.
	 *
	 * @param WP_Post $nav Navigation post.
	 * @return int[]
	 */
	private static function navigation_page_ids( $nav ) {
		$ids  = array();
		$walk = function ( $blocks ) use ( &$walk, &$ids ) {
			foreach ( $blocks as $block ) {
				if ( in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true ) && ! empty( $block['attrs']['id'] ) && 'page' === ( isset( $block['attrs']['type'] ) ? $block['attrs']['type'] : '' ) ) {
					$ids[] = (int) $block['attrs']['id'];
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $nav->post_content ) );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Writes the starter folder.
	 *
	 * @param array  $args {
	 *     @type string $title       Starter title.
	 *     @type string $slug        Folder name.
	 *     @type string $description Description.
	 *     @type int[]  $pages       Page IDs.
	 *     @type bool   $styles      Include global styles and fonts.
	 *     @type bool   $tagline     Include the site tagline.
 *     @type int    $posts       Number of latest posts to include (0 for none).
	 * }
	 * @param string $parent Folder that will contain the starter folder.
	 * @return array|WP_Error { dir, notes } or an error.
	 */
	public function export( $args, $parent ) {
		$args = wp_parse_args(
			$args,
			array(
				'title'       => '',
				'slug'        => '',
				'description' => '',
				'pages'       => array(),
				'styles'      => true,
				'tagline'     => true,
				'posts'       => 0,
			)
		);
		$title = sanitize_text_field( $args['title'] );
		$slug  = sanitize_key( $args['slug'] ? $args['slug'] : sanitize_title( $title ) );
		if ( '' === $title || '' === $slug ) {
			return new WP_Error( 'lumena_starter_export_title', __( 'Enter a title for the starter.', 'lumena-starter' ) );
		}

		$pages = array();
		foreach ( (array) $args['pages'] as $id ) {
			$post = get_post( (int) $id );
			if ( $post && 'page' === $post->post_type && 'publish' === $post->post_status ) {
				$pages[] = $post;
			}
		}
		if ( ! $pages ) {
			return new WP_Error( 'lumena_starter_export_pages', __( 'Choose at least one published page.', 'lumena-starter' ) );
		}

		$this->dir = trailingslashit( $parent ) . $slug;
		if ( file_exists( $this->dir ) ) {
			/* translators: %s: Folder path. */
			return new WP_Error( 'lumena_starter_export_exists', sprintf( __( 'The folder %s already exists.', 'lumena-starter' ), $this->dir ) );
		}
		if ( ! wp_mkdir_p( $this->dir . '/content' ) ) {
			return new WP_Error( 'lumena_starter_export_dir', __( 'The export folder could not be created.', 'lumena-starter' ) );
		}

		// Page keys from slugs, unique.
		foreach ( $pages as $page ) {
			$key = sanitize_key( $page->post_name ? $page->post_name : 'page-' . $page->ID );
			$base = $key;
			$i    = 2;
			while ( in_array( $key, $this->page_keys, true ) ) {
				$key = $base . '-' . $i++;
			}
			$this->page_keys[ $page->ID ] = $key;
		}

		// Latest published posts, keyed by slug.
		$posts = array();
		if ( (int) $args['posts'] > 0 ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => min( 100, (int) $args['posts'] ),
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
		}
		foreach ( $posts as $post ) {
			$key  = sanitize_key( $post->post_name ? $post->post_name : 'post-' . $post->ID );
			$base = $key;
			$i    = 2;
			while ( in_array( $key, $this->post_keys, true ) ) {
				$key = $base . '-' . $i++;
			}
			$this->post_keys[ $post->ID ] = $key;
		}

		$starter = array(
			'title'       => $title,
			'description' => sanitize_text_field( $args['description'] ),
			'theme'       => get_stylesheet(),
		);

		$page_entries = array();
		foreach ( $pages as $page ) {
			$key     = $this->page_keys[ $page->ID ];
			$content = $this->tokenize( $page->post_content );
			file_put_contents( $this->dir . '/content/' . $key . '.html', $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$entry = array(
				'key'     => $key,
				'title'   => $page->post_title,
				'slug'    => $page->post_name,
				'content' => array( 'file:' . $key . '.html' ),
			);
			$template = get_page_template_slug( $page );
			if ( $template ) {
				$entry['template'] = $template;
			}
			$thumbnail = (int) get_post_thumbnail_id( $page );
			if ( $thumbnail ) {
				$entry['featuredImage'] = $this->media_key( $thumbnail );
			}
			$page_entries[] = $entry;
		}

		$post_entries    = array();
		$default_category = (int) get_option( 'default_category' );
		foreach ( $posts as $post ) {
			$key = $this->post_keys[ $post->ID ];
			file_put_contents( $this->dir . '/content/post-' . $key . '.html', $this->tokenize( $post->post_content ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$entry = array(
				'key'     => $key,
				'title'   => $post->post_title,
				'slug'    => $post->post_name,
				'date'    => $post->post_date,
				'content' => array( 'file:post-' . $key . '.html' ),
			);
			if ( '' !== $post->post_excerpt ) {
				$entry['excerpt'] = $post->post_excerpt;
			}
			$categories = array();
			foreach ( get_the_category( $post->ID ) as $category ) {
				if ( (int) $category->term_id !== $default_category ) {
					$categories[] = $category->name;
				}
			}
			if ( $categories ) {
				$entry['categories'] = $categories;
			}
			$tags = wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) );
			if ( $tags ) {
				$entry['tags'] = $tags;
			}
			$thumbnail = (int) get_post_thumbnail_id( $post );
			if ( $thumbnail ) {
				$entry['featuredImage'] = $this->media_key( $thumbnail );
			}
			$post_entries[] = $entry;
		}

		if ( ! empty( $args['styles'] ) ) {
			$this->export_styles( $starter );
		}

		if ( $this->media ) {
			$starter['media'] = $this->media;
		}
		$starter['pages'] = $page_entries;
		if ( $post_entries ) {
			$starter['posts'] = $post_entries;
		}

		foreach ( array( 'page_on_front' => 'frontPage', 'page_for_posts' => 'postsPage' ) as $option => $field ) {
			$id = (int) get_option( $option );
			if ( 'page' === get_option( 'show_on_front' ) && isset( $this->page_keys[ $id ] ) ) {
				$starter[ $field ] = $this->page_keys[ $id ];
			}
		}

		$nav = self::current_navigation();
		if ( $nav ) {
			$menu = array();
			foreach ( self::navigation_page_ids( $nav ) as $id ) {
				if ( isset( $this->page_keys[ $id ] ) ) {
					$menu[] = $this->page_keys[ $id ];
				} else {
					/* translators: %s: Page title. */
					$this->notes[] = sprintf( __( 'Menu item not exported (page not selected): %s.', 'lumena-starter' ), get_the_title( $id ) );
				}
			}
			if ( $menu ) {
				$starter['menu'] = $menu;
			}
			if ( preg_match( '/wp:navigation-link\s+\{[^}]*"kind":"custom"/', $nav->post_content ) ) {
				$this->notes[] = __( 'Custom links in the menu are not exported, only links to pages.', 'lumena-starter' );
			}
		}

		if ( ! empty( $args['tagline'] ) && get_option( 'blogdescription' ) ) {
			$starter['options'] = array( 'blogdescription' => get_option( 'blogdescription' ) );
		}

		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->dir . '/starter.json',
			wp_json_encode( $starter, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"
		);

		if ( $this->media ) {
			/* translators: %d: Number of images. */
			$this->notes[] = sprintf( _n( '%d image included. Check that its license allows redistribution.', '%d images included. Check that their licenses allow redistribution.', count( $this->media ), 'lumena-starter' ), count( $this->media ) );
		}
		$this->notes[] = __( 'Add a 1200×900 screenshot.png to the folder to show a preview.', 'lumena-starter' );

		return array(
			'dir'   => $this->dir,
			'notes' => $this->notes,
		);
	}

	/**
	 * Builds a zip of a starter folder.
	 *
	 * @param string $dir Starter folder.
	 * @return string|WP_Error Zip path.
	 */
	public static function zip( $dir ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'lumena_starter_zip', __( 'The ZipArchive PHP extension is not available.', 'lumena-starter' ) );
		}
		$zip_path = untrailingslashit( $dir ) . '.zip';
		$zip      = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'lumena_starter_zip', __( 'The zip file could not be created.', 'lumena-starter' ) );
		}
		$root  = basename( $dir );
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$relative = substr( wp_normalize_path( $file->getPathname() ), strlen( wp_normalize_path( $dir ) ) + 1 );
			$zip->addFile( $file->getPathname(), $root . '/' . $relative );
		}
		$zip->close();
		return $zip_path;
	}

	/**
	 * Deletes a folder and its contents.
	 *
	 * @param string $dir Folder.
	 */
	public static function delete_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Replaces media and page references with starter tokens, copying the
	 * images into the starter.
	 *
	 * @param string $content Block markup.
	 * @return string
	 */
	private function tokenize( $content ) {
		$uploads = wp_upload_dir();
		$base    = preg_quote( untrailingslashit( $uploads['baseurl'] ), '#' );
		$found   = array();
		if ( preg_match_all( '#' . $base . '/[^"\'\s)<>\\\\]+\.(?:jpe?g|png|gif|webp|avif|svg)#i', $content, $matches ) ) {
			foreach ( array_unique( $matches[0] ) as $url ) {
				$id = $this->attachment_id( $url );
				if ( $id ) {
					$found[ $url ] = $id;
				} else {
					/* translators: %s: URL. */
					$this->notes[] = sprintf( __( 'Image not in the media library, left as is: %s.', 'lumena-starter' ), $url );
				}
			}
		}

		// Longest URLs first, so a full-size URL does not break a resized one.
		uksort(
			$found,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$ids = array();
		foreach ( $found as $url => $id ) {
			$key           = $this->media_key( $id );
			$ids[ $id ]    = $key;
			$content       = str_replace( $url, '{{media:' . $key . '}}', $content );
		}

		if ( $ids ) {
			// Attachment IDs in block attributes ("id", "mediaId", "bgImageId"...) and classes.
			$content = preg_replace_callback(
				'/"(\w*(?:id|Id|ID))":(\d+)\b/',
				function ( $m ) use ( $ids ) {
					return isset( $ids[ (int) $m[2] ] ) ? '"' . $m[1] . '":{{media-id:' . $ids[ (int) $m[2] ] . '}}' : $m[0];
				},
				$content
			);
			$content = preg_replace_callback(
				'/\bwp-image-(\d+)\b/',
				function ( $m ) use ( $ids ) {
					return isset( $ids[ (int) $m[1] ] ) ? 'wp-image-{{media-id:' . $ids[ (int) $m[1] ] . '}}' : $m[0];
				},
				$content
			);
		}

		// Links to exported pages: whole URLs only (the home page URL is a
		// prefix of every other URL), longest first.
		$links = array();
		foreach ( array( 'page' => $this->page_keys, 'post' => $this->post_keys ) as $type => $keys ) {
			foreach ( $keys as $id => $key ) {
				$link = get_permalink( $id );
				if ( $link ) {
					$links[ untrailingslashit( $link ) ] = '{{' . $type . ':' . $key . '}}';
				}
			}
		}
		uksort(
			$links,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $links as $link => $token ) {
			$content = preg_replace( '#' . preg_quote( $link, '#' ) . '/?(?=["\'\#?\s<])#', $token, $content );
		}

		return $content;
	}

	/**
	 * Finds the attachment of an uploads URL, also for resized images.
	 *
	 * @param string $url Image URL.
	 * @return int
	 */
	private function attachment_id( $url ) {
		$id = attachment_url_to_postid( $url );
		if ( ! $id ) {
			$original = preg_replace( '/-(?:\d+x\d+|scaled)(\.\w+)$/', '$1', $url );
			if ( $original !== $url ) {
				$id = attachment_url_to_postid( $original );
				if ( ! $id ) {
					$id = attachment_url_to_postid( preg_replace( '/(\.\w+)$/', '-scaled$1', $original ) );
				}
			}
		}
		return (int) $id;
	}

	/**
	 * Copies an attachment into the starter and returns its media key.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private function media_key( $id ) {
		if ( isset( $this->media_keys[ $id ] ) ) {
			return $this->media_keys[ $id ];
		}
		$file = wp_get_original_image_path( $id );
		if ( ! $file ) {
			$file = get_attached_file( $id );
		}
		$name = sanitize_file_name( basename( $file ) );
		$key  = sanitize_key( pathinfo( $name, PATHINFO_FILENAME ) );
		$base = $key;
		$i    = 2;
		while ( in_array( $key, $this->media_keys, true ) ) {
			$key = $base . '-' . $i++;
		}
		wp_mkdir_p( $this->dir . '/media' );
		$target = $this->dir . '/media/' . $key . '.' . pathinfo( $name, PATHINFO_EXTENSION );
		if ( $file && is_file( $file ) ) {
			copy( $file, $target );
		}
		$entry = array(
			'key'   => $key,
			'file'  => 'media/' . basename( $target ),
			'title' => get_the_title( $id ),
		);
		$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
		if ( $alt ) {
			$entry['alt'] = $alt;
		}
		$this->media[]           = $entry;
		$this->media_keys[ $id ] = $key;
		return $key;
	}

	/**
	 * Exports the user global styles and the Font Library fonts they use.
	 *
	 * @param array $starter Starter definition, updated in place.
	 */
	private function export_styles( &$starter ) {
		$user = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$data = ! empty( $user['post_content'] ) ? json_decode( $user['post_content'], true ) : null;
		if ( ! is_array( $data ) ) {
			return;
		}
		$data = array_intersect_key( $data, array_flip( array( 'title', 'settings', 'styles' ) ) );

		// Installed fonts become starter fonts; the styles keep their references.
		$families = isset( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : array();
		$custom   = isset( $families['custom'] ) ? $families['custom'] : ( isset( $families[0] ) ? $families : array() );
		$fonts    = array();
		if ( $custom && function_exists( 'wp_get_font_dir' ) ) {
			$font_dir = wp_get_font_dir();
			foreach ( $custom as $family ) {
				$font = $this->export_font( $family, $font_dir );
				if ( $font ) {
					$fonts[] = $font;
				}
			}
		}
		if ( isset( $families['custom'] ) ) {
			unset( $families['custom'] );
		} elseif ( isset( $families[0] ) ) {
			$families = array();
		}
		if ( $families ) {
			$data['settings']['typography']['fontFamilies'] = $families;
		} else {
			unset( $data['settings']['typography']['fontFamilies'] );
			if ( empty( $data['settings']['typography'] ) ) {
				unset( $data['settings']['typography'] );
			}
			if ( empty( $data['settings'] ) ) {
				unset( $data['settings'] );
			}
		}

		if ( $fonts ) {
			$starter['fonts'] = $fonts;
		}
		if ( ! empty( $data['settings'] ) || ! empty( $data['styles'] ) ) {
			// Keep the URL-free form: font sources are rebuilt on import.
			file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$this->dir . '/styles.json',
				wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"
			);
			$starter['styles'] = 'styles.json';
		} else {
			$starter['styleVariation'] = 'default';
		}
	}

	/**
	 * Copies the files of one installed font family into the starter.
	 *
	 * @param array $family   Font family from global styles.
	 * @param array $font_dir Result of wp_get_font_dir().
	 * @return array|null Starter font entry.
	 */
	private function export_font( $family, $font_dir ) {
		if ( empty( $family['name'] ) || empty( $family['fontFace'] ) ) {
			return null;
		}
		$faces = array();
		foreach ( (array) $family['fontFace'] as $face ) {
			$srcs = isset( $face['src'] ) ? (array) $face['src'] : array();
			foreach ( $srcs as $src ) {
				if ( 0 !== strpos( $src, $font_dir['url'] ) ) {
					continue;
				}
				$source = $font_dir['path'] . substr( $src, strlen( $font_dir['url'] ) );
				if ( ! is_file( $source ) ) {
					continue;
				}
				wp_mkdir_p( $this->dir . '/fonts' );
				$name = sanitize_file_name( basename( $source ) );
				copy( $source, $this->dir . '/fonts/' . $name );
				$faces[] = array(
					'file'   => 'fonts/' . $name,
					'weight' => isset( $face['fontWeight'] ) ? (string) $face['fontWeight'] : '400',
					'style'  => isset( $face['fontStyle'] ) ? (string) $face['fontStyle'] : 'normal',
				);
				break;
			}
		}
		if ( ! $faces ) {
			/* translators: %s: Font name. */
			$this->notes[] = sprintf( __( 'Font not exported (files not found on this site): %s.', 'lumena-starter' ), $family['name'] );
			return null;
		}
		$stack    = isset( $family['fontFamily'] ) ? explode( ',', $family['fontFamily'], 2 ) : array();
		$fallback = isset( $stack[1] ) ? trim( $stack[1] ) : 'sans-serif';
		/* translators: %s: Font name. */
		$this->notes[] = sprintf( __( 'Font included: %s. Check that its license allows redistribution.', 'lumena-starter' ), $family['name'] );
		return array(
			'name'     => $family['name'],
			'slug'     => isset( $family['slug'] ) ? $family['slug'] : sanitize_title( $family['name'] ),
			'fallback' => $fallback,
			'faces'    => $faces,
		);
	}
}
