<?php
/**
 * Imports and removes starter sites.
 *
 * Import never edits or deletes existing content: it only adds pages, images,
 * fonts and a navigation menu, and changes a few settings (reading settings, global
 * styles, allowed options) after saving their previous values. Removal puts
 * back those values and trashes what the import created, keeping anything the
 * user has edited since.
 *
 * @package LumenaStarter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starter site importer.
 */
class Lumena_Starter_Importer {

	/**
	 * Option that stores what the active starter created and changed.
	 */
	const STATE_OPTION = 'lumena_starter_state';

	/**
	 * Site options a starter may set.
	 *
	 * @var string[]
	 */
	private static $allowed_options = array( 'blogdescription', 'posts_per_page' );

	/**
	 * Messages collected during the last operation.
	 *
	 * @var string[]
	 */
	private static $notes = array();

	/**
	 * Returns the state of the imported starter, or null.
	 *
	 * @return array|null
	 */
	public static function state() {
		$state = get_option( self::STATE_OPTION );
		return is_array( $state ) && ! empty( $state['slug'] ) ? $state : null;
	}

	/**
	 * Checks whether a starter can be imported.
	 *
	 * @param array $starter Starter definition.
	 * @return true|WP_Error
	 */
	public static function can_import( $starter ) {
		if ( self::state() ) {
			return new WP_Error( 'lumena_starter_active', __( 'A starter site is already imported. Remove it first.', 'lumena-starter' ) );
		}
		if ( $starter['theme'] && get_stylesheet() !== $starter['theme'] && get_template() !== $starter['theme'] ) {
			/* translators: %s: Theme name. */
			return new WP_Error( 'lumena_starter_theme', sprintf( __( 'This starter needs the %s theme to be active.', 'lumena-starter' ), ucfirst( $starter['theme'] ) ) );
		}
		return true;
	}

	/**
	 * Returns the recommended plugins of a starter that are not active.
	 *
	 * @param array $starter Starter definition.
	 * @return string[] Plugin files.
	 */
	public static function missing_plugins( $starter ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return array_values(
			array_filter(
				$starter['plugins'],
				function ( $file ) {
					return ! is_plugin_active( $file );
				}
			)
		);
	}

	/**
	 * Imports a starter site.
	 *
	 * @param string $slug Starter slug.
	 * @return array|WP_Error Summary { pages, media, notes } or an error.
	 */
	public static function import( $slug ) {
		self::$notes = array();
		$starter     = Lumena_Starter_Registry::get( $slug );
		if ( ! $starter ) {
			return new WP_Error( 'lumena_starter_unknown', __( 'Unknown starter site.', 'lumena-starter' ) );
		}
		$check = self::can_import( $starter );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$state = array(
			'slug'        => $slug,
			'title'       => $starter['title'],
			'time'        => time(),
			'pages'       => array(),
			'posts'       => array(),
			'existing'    => array(),
			'terms'       => array(),
			'modified'    => array(),
			'attachments' => array(),
			'navigation'  => 0,
			'fonts'       => array(),
			'options'     => array(),
			'styles'      => null,
		);
		// Save the state early, so a failed import can still be removed.
		update_option( self::STATE_OPTION, $state, false );

		// 1. Media.
		$media = self::import_media( $starter, $state );

		// 2. Pages and posts: create them first, so content can link to any of them.
		$items = array(
			'page' => $starter['pages'],
			'post' => $starter['posts'],
		);
		foreach ( $items as $type => $list ) {
			$bucket = 'page' === $type ? 'pages' : 'posts';
			foreach ( $list as $item ) {
				// A post that already exists (same slug and title, e.g. "Hello world!")
				// is linked to, not duplicated, and left in place on removal.
				if ( 'post' === $type && $item['slug'] ) {
					$existing = get_page_by_path( $item['slug'], OBJECT, 'post' );
					if ( $existing && 'publish' === $existing->post_status && $existing->post_title === $item['title'] ) {
						$state['existing'][ $item['key'] ] = (int) $existing->ID;
						continue;
					}
				}
				$postarr = array(
					'post_type'   => $type,
					'post_status' => 'publish',
					'post_title'  => $item['title'],
					'post_name'   => $item['slug'] ? wp_unique_post_slug( $item['slug'], 0, 'publish', $type, 0 ) : '',
				);
				if ( ! empty( $item['date'] ) ) {
					$postarr['post_date'] = $item['date'];
				}
				if ( ! empty( $item['excerpt'] ) ) {
					$postarr['post_excerpt'] = $item['excerpt'];
				}
				$id = wp_insert_post( wp_slash( $postarr ), true );
				if ( is_wp_error( $id ) ) {
					self::save_state( $state );
					return $id;
				}
				$state[ $bucket ][ $item['key'] ] = $id;
			}
		}
		self::save_state( $state );

		$tokens = self::tokens( $media, $state['pages'], $state['posts'] + $state['existing'] );
		foreach ( $items as $type => $list ) {
			$bucket = 'page' === $type ? 'pages' : 'posts';
			foreach ( $list as $item ) {
				if ( ! isset( $state[ $bucket ][ $item['key'] ] ) ) {
					continue;
				}
				$id      = $state[ $bucket ][ $item['key'] ];
				$content = strtr( self::build_content( $starter, $item['content'] ), $tokens );
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $content,
						)
					)
				);
				if ( ! empty( $item['template'] ) ) {
					update_post_meta( $id, '_wp_page_template', $item['template'] );
				}
				if ( ! empty( $item['featuredImage'] ) && isset( $media[ $item['featuredImage'] ] ) ) {
					set_post_thumbnail( $id, $media[ $item['featuredImage'] ]['id'] );
				}
				if ( 'post' === $type ) {
					foreach ( array( 'category' => 'categories', 'post_tag' => 'tags' ) as $taxonomy => $field ) {
						if ( ! empty( $item[ $field ] ) ) {
							wp_set_object_terms( $id, self::ensure_terms( $item[ $field ], $taxonomy, $state ), $taxonomy );
						}
					}
				}
				clean_post_cache( $id );
				$state['modified'][ $id ] = get_post_field( 'post_modified_gmt', $id );
			}
		}
		self::save_state( $state );

		// 3. Navigation menu. Navigation blocks without a menu use the most recent one.
		if ( $starter['menu'] ) {
			$state['navigation'] = self::create_navigation( $starter, $state['pages'] );
			if ( $state['navigation'] ) {
				$state['modified'][ $state['navigation'] ] = get_post_field( 'post_modified_gmt', $state['navigation'] );
			}
		}

		// 4. Reading settings and allowed options.
		$options = array();
		if ( $starter['frontPage'] && isset( $state['pages'][ $starter['frontPage'] ] ) ) {
			$options['show_on_front'] = 'page';
			$options['page_on_front'] = $state['pages'][ $starter['frontPage'] ];
		}
		if ( $starter['postsPage'] && isset( $state['pages'][ $starter['postsPage'] ] ) ) {
			$options['page_for_posts'] = $state['pages'][ $starter['postsPage'] ];
		}
		foreach ( $starter['options'] as $name => $value ) {
			if ( in_array( $name, self::$allowed_options, true ) && is_scalar( $value ) ) {
				$options[ $name ] = $value;
			}
		}
		foreach ( $options as $name => $value ) {
			$state['options'][ $name ] = array(
				'before' => get_option( $name ),
				'after'  => $value,
			);
			update_option( $name, $value );
		}

		// 5. Fonts (Font Library) and global styles: style variation and font choices.
		$fonts = self::import_fonts( $starter, $state );
		if ( null !== $starter['styleVariation'] || $fonts || $starter['stylesFile'] ) {
			$state['styles'] = self::apply_styles( $starter['styleVariation'], $fonts, $starter['stylesFile'] );
		}

		self::save_state( $state );

		return array(
			'pages' => $state['pages'],
			'posts' => $state['posts'],
			'media' => count( $state['attachments'] ),
			'notes' => self::$notes,
		);
	}

	/**
	 * Removes the imported starter: restores settings and trashes created
	 * content that has not been edited since.
	 *
	 * @return array|WP_Error Summary { trashed, kept, notes } or an error.
	 */
	public static function remove() {
		self::$notes = array();
		$state       = self::state();
		if ( ! $state ) {
			return new WP_Error( 'lumena_starter_none', __( 'No starter site is imported.', 'lumena-starter' ) );
		}

		$kept    = array();
		$trashed = 0;

		// Settings first, while the pages still exist.
		foreach ( $state['options'] as $name => $change ) {
			if ( (string) get_option( $name ) === (string) $change['after'] ) {
				update_option( $name, $change['before'] );
			} else {
				/* translators: %s: Option name. */
				self::$notes[] = sprintf( __( 'The "%s" setting was changed after the import and was left as it is.', 'lumena-starter' ), $name );
			}
		}

		$styles_restored = true;
		if ( ! empty( $state['styles'] ) ) {
			$post = get_post( $state['styles']['id'] );
			if ( $post && $post->post_content === $state['styles']['after'] ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $post->ID,
							'post_content' => $state['styles']['before'],
						)
					)
				);
				self::clean_styles_cache();
			} else {
				$styles_restored = false;
				self::$notes[]   = __( 'The global styles were changed after the import and were left as they are.', 'lumena-starter' );
			}
		}

		// Fonts are removed only when the styles that use them were restored.
		$font_ids = isset( $state['fonts'] ) ? (array) $state['fonts'] : array();
		if ( $font_ids && $styles_restored ) {
			foreach ( $font_ids as $family_id ) {
				self::delete_font_family( $family_id );
			}
		} elseif ( $font_ids ) {
			self::$notes[] = __( 'The fonts installed by the starter were kept, because the global styles may use them.', 'lumena-starter' );
		}

		$created = array_merge( array_values( $state['pages'] ), isset( $state['posts'] ) ? array_values( $state['posts'] ) : array() );
		if ( $state['navigation'] ) {
			$created[] = $state['navigation'];
		}
		foreach ( $created as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}
			$original = isset( $state['modified'][ $id ] ) ? $state['modified'][ $id ] : '';
			if ( $original && $post->post_modified_gmt !== $original ) {
				$kept[] = $post->post_title;
				continue;
			}
			if ( wp_trash_post( $id ) ) {
				++$trashed;
			}
		}

		// Images are deleted only when nothing else uses them.
		foreach ( $state['attachments'] as $id ) {
			if ( ! get_post( $id ) ) {
				continue;
			}
			if ( $kept || self::attachment_in_use( $id ) ) {
				$kept[] = get_the_title( $id );
				continue;
			}
			wp_delete_attachment( $id, true );
		}

		// Categories and tags created by the import, once no published post uses them.
		foreach ( isset( $state['terms'] ) ? $state['terms'] : array() as $term ) {
			clean_term_cache( $term['id'], $term['taxonomy'] );
			$current = get_term( $term['id'], $term['taxonomy'] );
			if ( $current && ! is_wp_error( $current ) && 0 === (int) $current->count ) {
				wp_delete_term( $term['id'], $term['taxonomy'] );
			}
		}

		if ( $kept ) {
			/* translators: %s: Comma-separated list of titles. */
			self::$notes[] = sprintf( __( 'Kept because they were edited or are in use: %s.', 'lumena-starter' ), implode( ', ', $kept ) );
		}

		delete_option( self::STATE_OPTION );

		return array(
			'trashed' => $trashed,
			'kept'    => $kept,
			'notes'   => self::$notes,
		);
	}

	/**
	 * Saves the import state.
	 *
	 * @param array $state State.
	 */
	private static function save_state( $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Imports the starter images into the media library.
	 *
	 * @param array $starter Starter definition.
	 * @param array $state   Import state, updated with the attachment IDs.
	 * @return array Map of media key => { id, url }.
	 */
	private static function import_media( $starter, &$state ) {
		$media = array();
		if ( ! $starter['media'] ) {
			return $media;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$base = realpath( $starter['dir'] );
		foreach ( $starter['media'] as $item ) {
			if ( empty( $item['key'] ) || empty( $item['file'] ) ) {
				continue;
			}
			$source = realpath( $starter['dir'] . '/' . $item['file'] );
			// Only files inside the starter folder.
			if ( ! $source || 0 !== strpos( $source, $base . DIRECTORY_SEPARATOR ) || ! is_file( $source ) ) {
				/* translators: %s: File name. */
				self::$notes[] = sprintf( __( 'Image not found: %s.', 'lumena-starter' ), $item['file'] );
				continue;
			}
			$tmp = wp_tempnam( basename( $source ) );
			if ( ! $tmp || ! copy( $source, $tmp ) ) {
				continue;
			}
			$title = isset( $item['title'] ) ? (string) $item['title'] : '';
			$id    = media_handle_sideload(
				array(
					'name'     => basename( $source ),
					'tmp_name' => $tmp,
				),
				0,
				$title
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $tmp );
				self::$notes[] = $id->get_error_message();
				continue;
			}
			if ( ! empty( $item['alt'] ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $item['alt'] ) );
			}
			$state['attachments'][]     = $id;
			$media[ sanitize_key( $item['key'] ) ] = array(
				'id'  => $id,
				'url' => wp_get_attachment_url( $id ),
			);
			self::save_state( $state );
		}
		return $media;
	}

	/**
	 * Returns term IDs for names, creating the missing terms (recorded in the
	 * state so they can be deleted on removal when no longer used).
	 *
	 * @param string[] $names    Term names.
	 * @param string   $taxonomy Taxonomy.
	 * @param array    $state    Import state.
	 * @return int[]
	 */
	private static function ensure_terms( $names, $taxonomy, &$state ) {
		$ids = array();
		foreach ( (array) $names as $name ) {
			$name = sanitize_text_field( $name );
			if ( '' === $name ) {
				continue;
			}
			$term = term_exists( $name, $taxonomy );
			if ( ! $term ) {
				$term = wp_insert_term( $name, $taxonomy );
				if ( is_wp_error( $term ) ) {
					continue;
				}
				$state['terms'][] = array(
					'id'       => (int) $term['term_id'],
					'taxonomy' => $taxonomy,
				);
			}
			$ids[] = (int) $term['term_id'];
		}
		return $ids;
	}

	/**
	 * Replacement tokens for page content.
	 *
	 * @param array $media Imported media.
	 * @param array $pages Created page IDs by key.
	 * @param array $posts Created post IDs by key.
	 * @return array
	 */
	private static function tokens( $media, $pages, $posts = array() ) {
		$tokens = array( '{{site-name}}' => esc_html( get_bloginfo( 'name' ) ) );
		foreach ( $media as $key => $item ) {
			$tokens[ '{{media:' . $key . '}}' ]    = esc_url( $item['url'] );
			$tokens[ '{{media-id:' . $key . '}}' ] = (string) (int) $item['id'];
		}
		foreach ( $pages as $key => $id ) {
			$tokens[ '{{page:' . $key . '}}' ]    = esc_url( get_permalink( $id ) );
			$tokens[ '{{page-id:' . $key . '}}' ] = (string) (int) $id;
		}
		foreach ( $posts as $key => $id ) {
			$tokens[ '{{post:' . $key . '}}' ]    = esc_url( get_permalink( $id ) );
			$tokens[ '{{post-id:' . $key . '}}' ] = (string) (int) $id;
		}
		return $tokens;
	}

	/**
	 * Builds the block markup of a page from its content list.
	 *
	 * Entries: "pattern:<slug>", "file:<name>.html", or
	 * { "pattern": "<slug>", "fallback": "<slug>" }.
	 *
	 * @param array $starter Starter definition.
	 * @param array $entries Content entries.
	 * @return string
	 */
	private static function build_content( $starter, $entries ) {
		$parts = array();
		foreach ( $entries as $entry ) {
			$markup = '';
			if ( is_array( $entry ) && ! empty( $entry['pattern'] ) ) {
				$markup = self::pattern_markup( $entry['pattern'] );
				if ( '' === $markup && ! empty( $entry['fallback'] ) ) {
					$markup = self::pattern_markup( $entry['fallback'] );
				}
			} elseif ( is_string( $entry ) && 0 === strpos( $entry, 'pattern:' ) ) {
				$markup = self::pattern_markup( substr( $entry, 8 ) );
			} elseif ( is_string( $entry ) && 0 === strpos( $entry, 'file:' ) ) {
				$markup = self::file_markup( $starter, substr( $entry, 5 ) );
			}
			if ( '' === $markup ) {
				/* translators: %s: Content entry. */
				self::$notes[] = sprintf( __( 'Skipped missing content: %s.', 'lumena-starter' ), is_string( $entry ) ? $entry : $entry['pattern'] );
				continue;
			}
			$parts[] = trim( $markup );
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Returns the markup of a registered pattern, with nested pattern
	 * references replaced by their blocks, so the page is fully editable.
	 *
	 * @param string $slug  Pattern name.
	 * @param int    $depth Nesting depth.
	 * @return string
	 */
	private static function pattern_markup( $slug, $depth = 0 ) {
		$registry = WP_Block_Patterns_Registry::get_instance();
		if ( $depth > 5 || ! $registry->is_registered( $slug ) ) {
			return '';
		}
		$pattern = $registry->get_registered( $slug );
		return serialize_blocks( self::expand_patterns( parse_blocks( $pattern['content'] ), $depth ) );
	}

	/**
	 * Replaces core/pattern blocks with the blocks of the referenced pattern.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param int   $depth  Nesting depth.
	 * @return array
	 */
	private static function expand_patterns( $blocks, $depth ) {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( 'core/pattern' === $block['blockName'] && ! empty( $block['attrs']['slug'] ) ) {
				$inner = self::pattern_markup( $block['attrs']['slug'], $depth + 1 );
				foreach ( parse_blocks( $inner ) as $child ) {
					if ( $child['blockName'] ) {
						$out[] = $child;
					}
				}
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::expand_patterns( $block['innerBlocks'], $depth );
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * Returns the markup of an HTML file in the starter content folder.
	 *
	 * @param array  $starter Starter definition.
	 * @param string $name    File name.
	 * @return string
	 */
	private static function file_markup( $starter, $name ) {
		$file = realpath( $starter['dir'] . '/content/' . basename( $name ) );
		$base = realpath( $starter['dir'] . '/content' );
		if ( ! $file || ! $base || 0 !== strpos( $file, $base . DIRECTORY_SEPARATOR ) || ! is_file( $file ) ) {
			return '';
		}
		return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Creates the navigation menu.
	 *
	 * @param array $starter Starter definition.
	 * @param array $pages   Created page IDs by key.
	 * @return int Navigation post ID, or 0.
	 */
	private static function create_navigation( $starter, $pages ) {
		$links = array();
		foreach ( $starter['menu'] as $key ) {
			if ( ! isset( $pages[ $key ] ) ) {
				continue;
			}
			$attrs   = array(
				'label' => get_the_title( $pages[ $key ] ),
				'type'  => 'page',
				'id'    => $pages[ $key ],
				'url'   => get_permalink( $pages[ $key ] ),
				'kind'  => 'post-type',
			);
			$links[] = '<!-- wp:navigation-link ' . wp_json_encode( $attrs ) . ' /-->';
		}
		if ( ! $links ) {
			return 0;
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_navigation',
					'post_status'  => 'publish',
					/* translators: %s: Starter site title. */
					'post_title'   => sprintf( __( '%s menu', 'lumena-starter' ), $starter['title'] ),
					'post_content' => implode( "\n\n", $links ),
				)
			),
			true
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Installs the starter fonts into the Font Library (wp_font_family and
	 * wp_font_face posts, files in the fonts folder). A family that is
	 * already installed with the same slug is reused and left in place.
	 *
	 * @param array $starter Starter definition.
	 * @param array $state   Import state, updated with the created family IDs.
	 * @return array Font family definitions for global styles, with a "use" key.
	 */
	private static function import_fonts( $starter, &$state ) {
		$defs = array();
		if ( empty( $starter['fonts'] ) || ! function_exists( 'wp_get_font_dir' ) ) {
			return $defs;
		}
		$font_dir = wp_get_font_dir();
		if ( ! wp_mkdir_p( $font_dir['path'] ) ) {
			self::$notes[] = __( 'The fonts folder could not be created, fonts were skipped.', 'lumena-starter' );
			return $defs;
		}
		$base = realpath( $starter['dir'] );

		foreach ( $starter['fonts'] as $font ) {
			$def = array(
				'name'       => $font['name'],
				'slug'       => $font['slug'],
				'fontFamily' => $font['fontFamily'],
				'fontFace'   => array(),
			);

			$existing = get_posts(
				array(
					'post_type'      => 'wp_font_family',
					'name'           => $font['slug'],
					'posts_per_page' => 1,
					'post_status'    => 'publish',
				)
			);
			if ( $existing ) {
				foreach ( get_children( array( 'post_parent' => $existing[0]->ID, 'post_type' => 'wp_font_face' ) ) as $face_post ) {
					$face = json_decode( $face_post->post_content, true );
					if ( is_array( $face ) ) {
						$def['fontFace'][] = $face;
					}
				}
			} else {
				$family_id = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => 'wp_font_family',
							'post_status'  => 'publish',
							'post_title'   => $font['name'],
							'post_name'    => $font['slug'],
							'post_content' => wp_json_encode( array( 'fontFamily' => $font['fontFamily'] ) ),
						)
					),
					true
				);
				if ( is_wp_error( $family_id ) ) {
					self::$notes[] = $family_id->get_error_message();
					continue;
				}
				$state['fonts'][] = $family_id;
				self::save_state( $state );

				foreach ( $font['faces'] as $face ) {
					$source = realpath( $starter['dir'] . '/' . $face['file'] );
					if ( ! $source || 0 !== strpos( $source, $base . DIRECTORY_SEPARATOR ) || ! is_file( $source ) ) {
						/* translators: %s: File name. */
						self::$notes[] = sprintf( __( 'Font file not found: %s.', 'lumena-starter' ), $face['file'] );
						continue;
					}
					$filename = wp_unique_filename( $font_dir['path'], basename( $source ) );
					$target   = trailingslashit( $font_dir['path'] ) . $filename;
					if ( ! copy( $source, $target ) ) {
						continue;
					}
					$settings = array(
						'fontFamily' => $font['name'],
						'fontStyle'  => $face['style'],
						'fontWeight' => $face['weight'],
						'src'        => trailingslashit( $font_dir['url'] ) . $filename,
					);
					$face_id  = wp_insert_post(
						wp_slash(
							array(
								'post_type'    => 'wp_font_face',
								'post_status'  => 'publish',
								'post_parent'  => $family_id,
								'post_title'   => WP_Font_Utils::get_font_face_slug( $settings ),
								'post_name'    => sanitize_title( WP_Font_Utils::get_font_face_slug( $settings ) ),
								'post_content' => wp_json_encode( $settings ),
							)
						),
						true
					);
					if ( is_wp_error( $face_id ) ) {
						wp_delete_file( $target );
						continue;
					}
					// Same relative path core uses, so deleting the face also deletes the file.
					$relative = ltrim( substr( wp_normalize_path( $target ), strlen( wp_normalize_path( untrailingslashit( $font_dir['basedir'] ) ) ) ), '/' );
					add_post_meta( $face_id, '_wp_font_face_file', $relative );
					$def['fontFace'][] = $settings;
				}
			}

			if ( $def['fontFace'] ) {
				$def['use'] = $font['use'];
				$defs[]     = $def;
			}
		}
		return $defs;
	}

	/**
	 * Deletes a font family created by the import, with its faces and files.
	 *
	 * @param int $family_id Font family post ID.
	 */
	private static function delete_font_family( $family_id ) {
		$family = get_post( $family_id );
		if ( ! $family || 'wp_font_family' !== $family->post_type ) {
			return;
		}
		foreach ( get_children( array( 'post_parent' => $family_id, 'post_type' => 'wp_font_face' ) ) as $face ) {
			wp_delete_post( $face->ID, true );
		}
		wp_delete_post( $family_id, true );
	}

	/**
	 * Writes the user global styles: a theme style variation and the starter
	 * fonts, activated for headings and body text.
	 *
	 * @param string|null $variation Variation file slug, "default" for the theme
	 *                               defaults, or null to keep the current styles.
	 * @param array       $fonts     Font family definitions from import_fonts().
	 * @param string      $file      Optional styles file; it replaces the variation.
	 * @return array|null { id, before, after } or null.
	 */
	private static function apply_styles( $variation, $fonts, $file = '' ) {
		$user = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		if ( empty( $user['ID'] ) ) {
			return null;
		}
		$before = (string) get_post_field( 'post_content', $user['ID'] );

		$data = array();
		if ( $file ) {
			$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$data    = is_array( $decoded ) ? array_intersect_key( $decoded, array_flip( array( 'title', 'settings', 'styles' ) ) ) : array();
		} elseif ( null === $variation ) {
			$current = json_decode( $before, true );
			$data    = is_array( $current ) ? array_intersect_key( $current, array_flip( array( 'title', 'settings', 'styles' ) ) ) : array();
		} elseif ( 'default' !== $variation ) {
			$file = '';
			foreach ( array( get_stylesheet_directory(), get_template_directory() ) as $dir ) {
				$candidate = $dir . '/styles/' . sanitize_file_name( $variation ) . '.json';
				if ( is_file( $candidate ) ) {
					$file = $candidate;
					break;
				}
			}
			$decoded = $file ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $decoded ) ) {
				$data = array_intersect_key( $decoded, array_flip( array( 'title', 'settings', 'styles' ) ) );
			} else {
				/* translators: %s: Style variation. */
				self::$notes[] = sprintf( __( 'Style variation not found: %s.', 'lumena-starter' ), $variation );
			}
		}

		if ( $fonts ) {
			// Installed fonts live in the "custom" origin, like fonts activated in the Font Library.
			$families = isset( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : array();
			if ( isset( $families[0] ) ) {
				$families = array( 'custom' => $families );
			}
			$custom = isset( $families['custom'] ) ? $families['custom'] : array();
			$slugs  = wp_list_pluck( $fonts, 'slug' );
			$custom = array_values(
				array_filter(
					$custom,
					function ( $family ) use ( $slugs ) {
						return empty( $family['slug'] ) || ! in_array( $family['slug'], $slugs, true );
					}
				)
			);
			foreach ( $fonts as $font ) {
				$use = $font['use'];
				unset( $font['use'] );
				$custom[] = $font;
				$value    = 'var:preset|font-family|' . $font['slug'];
				if ( 'body' === $use ) {
					$data['styles']['typography']['fontFamily'] = $value;
				} elseif ( 'headings' === $use ) {
					$data['styles']['elements']['heading']['typography']['fontFamily'] = $value;
				}
			}
			$families['custom']                                = $custom;
			$data['settings']['typography']['fontFamilies'] = $families;
		}

		$after = wp_json_encode(
			array_merge(
				array(
					'version'                     => 3,
					'isGlobalStylesUserThemeJSON' => true,
				),
				$data
			)
		);
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $user['ID'],
					'post_content' => $after,
				)
			)
		);
		self::clean_styles_cache();

		return array(
			'id'     => (int) $user['ID'],
			'before' => $before,
			'after'  => (string) get_post_field( 'post_content', $user['ID'] ),
		);
	}

	/**
	 * Clears the cached global styles.
	 */
	private static function clean_styles_cache() {
		if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
			WP_Theme_JSON_Resolver::clean_cached_data();
		}
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}
	}

	/**
	 * Whether an attachment is used in content outside the starter pages.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	private static function attachment_in_use( $id ) {
		global $wpdb;
		$state = self::state();
		$own   = $state ? array_map( 'intval', array_merge( array_values( $state['pages'] ), isset( $state['posts'] ) ? array_values( $state['posts'] ) : array() ) ) : array();
		$url   = wp_get_attachment_url( $id );
		if ( ! $url ) {
			return false;
		}
		$exclude = $own ? ' AND ID NOT IN (' . implode( ',', $own ) . ')' : '';
		$found   = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash','auto-draft','inherit') AND post_type NOT IN ('revision','attachment') AND post_content LIKE %s" . $exclude . ' LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'%' . $wpdb->esc_like( wp_basename( $url ) ) . '%'
			)
		);
		return (bool) $found;
	}
}
