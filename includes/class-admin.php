<?php
/**
 * Admin screen: Appearance > Starter Sites.
 *
 * @package LumenaStarter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starter sites admin page.
 */
class Lumena_Starter_Admin {

	const PAGE = 'lumena-starter';

	/**
	 * Hooks the admin page and form handlers.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_lumena_starter_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_lumena_starter_remove', array( __CLASS__, 'handle_remove' ) );
		add_action( 'admin_post_lumena_starter_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_lumena-starter/lumena-starter.php', array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability required to import or remove a starter.
	 *
	 * @return string
	 */
	private static function capability() {
		return 'edit_theme_options';
	}

	/**
	 * Registers the page under Appearance.
	 */
	public static function menu() {
		add_theme_page(
			__( 'Starter Sites', 'lumena-starter' ),
			__( 'Starter Sites', 'lumena-starter' ),
			self::capability(),
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Adds a link to the page in the plugins list.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Starter Sites', 'lumena-starter' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueues the page styles and script.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'appearance_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'lumena-starter-admin', LUMENA_STARTER_URL . '/assets/admin.css', array(), LUMENA_STARTER_VERSION );
		wp_enqueue_script( 'lumena-starter-admin', LUMENA_STARTER_URL . '/assets/admin.js', array(), LUMENA_STARTER_VERSION, true );
		wp_localize_script(
			'lumena-starter-admin',
			'lumenaStarter',
			array(
				'confirmImport' => __( "Import this starter site?\n\nIt adds new pages, images, fonts and a menu, sets the home page and may change the site colors and fonts. Your existing content is not changed, and you can remove the starter later.", 'lumena-starter' ),
				'confirmRemove' => __( "Remove the imported starter site?\n\nIts pages and menu are moved to the trash, its images and fonts are permanently deleted, and the previous settings, colors and fonts are restored. Pages and images you edited or use elsewhere are kept.", 'lumena-starter' ),
				'working'       => __( 'Working…', 'lumena-starter' ),
			)
		);
	}

	/**
	 * URL of the admin page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'themes.php' ) );
	}

	/**
	 * Handles the import form.
	 */
	public static function handle_import() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lumena-starter' ), 403 );
		}
		check_admin_referer( 'lumena_starter_import' );
		$slug   = isset( $_POST['starter'] ) ? sanitize_key( wp_unslash( $_POST['starter'] ) ) : '';
		$result = Lumena_Starter_Importer::import( $slug );
		self::redirect_with_result( 'import', $result );
	}

	/**
	 * Handles the remove form.
	 */
	public static function handle_remove() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lumena-starter' ), 403 );
		}
		check_admin_referer( 'lumena_starter_remove' );
		$result = Lumena_Starter_Importer::remove();
		self::redirect_with_result( 'remove', $result );
	}

	/**
	 * Handles the export form: builds the starter in a temporary folder and
	 * sends it as a zip download.
	 */
	public static function handle_export() {
		if ( ! current_user_can( self::capability() ) || ! current_user_can( 'export' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lumena-starter' ), 403 );
		}
		check_admin_referer( 'lumena_starter_export' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		$args = array(
			'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'description' => isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '',
			'pages'       => isset( $_POST['pages'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['pages'] ) ) : array(),
			'styles'      => ! empty( $_POST['styles'] ),
			'tagline'     => ! empty( $_POST['tagline'] ),
			'posts'       => ! empty( $_POST['posts'] ) && isset( $_POST['posts_count'] ) ? absint( $_POST['posts_count'] ) : 0,
		);
		// phpcs:enable

		$temp = trailingslashit( get_temp_dir() ) . 'lumena-starter-' . wp_generate_password( 12, false );
		if ( ! wp_mkdir_p( $temp ) ) {
			self::redirect_with_result( 'export', new WP_Error( 'lumena_starter_export_dir', __( 'The export folder could not be created.', 'lumena-starter' ) ) );
		}
		$exporter = new Lumena_Starter_Exporter();
		$result   = $exporter->export( $args, $temp );
		if ( is_wp_error( $result ) ) {
			Lumena_Starter_Exporter::delete_dir( $temp );
			self::redirect_with_result( 'export', $result );
		}

		// The notes travel with the starter, since the download replaces the page.
		file_put_contents( $result['dir'] . '/export-notes.txt', implode( "\n", $result['notes'] ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$zip = Lumena_Starter_Exporter::zip( $result['dir'] );
		if ( is_wp_error( $zip ) ) {
			Lumena_Starter_Exporter::delete_dir( $temp );
			self::redirect_with_result( 'export', $zip );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . basename( $zip ) . '"' );
		header( 'Content-Length: ' . filesize( $zip ) );
		readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		Lumena_Starter_Exporter::delete_dir( $temp );
		exit;
	}

	/**
	 * Stores the result for the next page load and redirects back.
	 *
	 * @param string         $action "import" or "remove".
	 * @param array|WP_Error $result Operation result.
	 */
	private static function redirect_with_result( $action, $result ) {
		$notice = array(
			'action' => $action,
			'error'  => is_wp_error( $result ) ? $result->get_error_message() : '',
			'notes'  => is_wp_error( $result ) ? array() : $result['notes'],
		);
		set_transient( 'lumena_starter_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Prints the result notice of the last operation.
	 */
	private static function render_notice() {
		$key    = 'lumena_starter_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );

		if ( $notice['error'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $notice['error'] ) . '</p></div>';
			return;
		}
		$message = 'import' === $notice['action']
			? __( 'Starter site imported. Visit the site or open the pages to start editing.', 'lumena-starter' )
			: __( 'Starter site removed and previous settings restored.', 'lumena-starter' );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p>';
		foreach ( $notice['notes'] as $note ) {
			echo '<p class="lumena-starter-note">' . esc_html( $note ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Renders the page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$starters = Lumena_Starter_Registry::all();
		$state    = Lumena_Starter_Importer::state();
		?>
		<div class="wrap lumena-starter">
			<h1><?php esc_html_e( 'Starter Sites', 'lumena-starter' ); ?></h1>
			<p class="lumena-starter__intro"><?php esc_html_e( 'Start from a ready-made site: pages, menu, colors and home page in one click. Your existing content stays untouched, and you can remove a starter at any time.', 'lumena-starter' ); ?></p>

			<?php self::render_notice(); ?>

			<?php if ( $state ) : ?>
				<div class="lumena-starter__active">
					<div>
						<strong>
							<?php
							/* translators: %s: Starter site title. */
							echo esc_html( sprintf( __( 'Active starter: %s', 'lumena-starter' ), $state['title'] ) );
							?>
						</strong>
						<span>
							<?php
							/* translators: %s: Human readable time difference. */
							echo esc_html( sprintf( __( 'Imported %s ago', 'lumena-starter' ), human_time_diff( $state['time'] ) ) );
							?>
						</span>
					</div>
					<div class="lumena-starter__active-actions">
						<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View site', 'lumena-starter' ); ?></a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="remove">
							<input type="hidden" name="action" value="lumena_starter_remove" />
							<?php wp_nonce_field( 'lumena_starter_remove' ); ?>
							<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Remove starter', 'lumena-starter' ); ?></button>
						</form>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! $starters ) : ?>
				<p><?php esc_html_e( 'No starter sites found.', 'lumena-starter' ); ?></p>
			<?php else : ?>
				<div class="lumena-starter__grid">
					<?php foreach ( $starters as $starter ) : ?>
						<?php self::render_card( $starter, $state ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php self::render_export(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the export form.
	 */
	private static function render_export() {
		if ( ! current_user_can( 'export' ) ) {
			return;
		}
		$pages    = get_pages( array( 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) );
		$selected = Lumena_Starter_Exporter::default_page_ids();
		?>
		<details class="lumena-starter__export">
			<summary><?php esc_html_e( 'Export this site as a starter', 'lumena-starter' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lumena_starter_export" />
				<?php wp_nonce_field( 'lumena_starter_export' ); ?>
				<p class="lumena-starter__intro"><?php esc_html_e( 'Download the pages, blog posts, images, menu, colors and fonts of this site as a starter folder (zip). Put it in the starters folder of this plugin, or of another plugin, to offer it as a one-click starter.', 'lumena-starter' ); ?></p>
				<p>
					<label for="lumena-starter-title"><?php esc_html_e( 'Title', 'lumena-starter' ); ?></label><br />
					<input type="text" id="lumena-starter-title" name="title" class="regular-text" required />
				</p>
				<p>
					<label for="lumena-starter-description"><?php esc_html_e( 'Description', 'lumena-starter' ); ?></label><br />
					<input type="text" id="lumena-starter-description" name="description" class="large-text" />
				</p>
				<fieldset>
					<legend><?php esc_html_e( 'Pages', 'lumena-starter' ); ?></legend>
					<div class="lumena-starter__pagelist">
						<?php foreach ( $pages as $page ) : ?>
							<label>
								<input type="checkbox" name="pages[]" value="<?php echo esc_attr( $page->ID ); ?>" <?php checked( in_array( $page->ID, $selected, true ) ); ?> />
								<?php echo esc_html( $page->post_title ? $page->post_title : __( '(no title)', 'lumena-starter' ) ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e( 'Preselected: the pages in the current menu, the home page and the posts page.', 'lumena-starter' ); ?></p>
				</fieldset>
				<p>
					<label><input type="checkbox" name="styles" value="1" checked /> <?php esc_html_e( 'Include colors, typography and installed fonts', 'lumena-starter' ); ?></label><br />
					<label><input type="checkbox" name="tagline" value="1" checked /> <?php esc_html_e( 'Include the site tagline', 'lumena-starter' ); ?></label><br />
					<label>
						<input type="checkbox" name="posts" value="1" checked />
						<?php
						printf(
							/* translators: %s: Number input. */
							esc_html__( 'Include the latest %s blog posts, with categories, tags and featured images', 'lumena-starter' ),
							'<input type="number" name="posts_count" value="10" min="1" max="100" class="small-text" aria-label="' . esc_attr__( 'Number of posts', 'lumena-starter' ) . '" />'
						);
						?>
					</label>
				</p>
				<p class="description"><?php esc_html_e( 'Only include images and fonts whose license allows redistribution. Comments, forms and content from other plugins are not exported.', 'lumena-starter' ); ?></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Download starter', 'lumena-starter' ); ?></button></p>
			</form>
		</details>
		<?php
	}

	/**
	 * Renders one starter card.
	 *
	 * @param array      $starter Starter definition.
	 * @param array|null $state   Active starter state.
	 */
	private static function render_card( $starter, $state ) {
		$is_active = $state && $state['slug'] === $starter['slug'];
		$check     = Lumena_Starter_Importer::can_import( $starter );
		$missing   = Lumena_Starter_Importer::missing_plugins( $starter );
		$pages     = wp_list_pluck( $starter['pages'], 'title' );
		?>
		<div class="lumena-starter__card<?php echo $is_active ? ' is-active' : ''; ?>">
			<div class="lumena-starter__shot">
				<?php if ( $starter['screenshotUrl'] ) : ?>
					<img src="<?php echo esc_url( $starter['screenshotUrl'] ); ?>" alt="" loading="lazy" />
				<?php endif; ?>
				<?php if ( $is_active ) : ?>
					<span class="lumena-starter__badge"><?php esc_html_e( 'Active', 'lumena-starter' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="lumena-starter__body">
				<h2><?php echo esc_html( $starter['title'] ); ?></h2>
				<?php if ( $starter['description'] ) : ?>
					<p><?php echo esc_html( $starter['description'] ); ?></p>
				<?php endif; ?>
				<p class="lumena-starter__pages">
					<?php
					/* translators: %s: Comma-separated page titles. */
					echo esc_html( sprintf( __( 'Pages: %s', 'lumena-starter' ), implode( ', ', $pages ) ) );
					?>
				</p>
				<?php if ( $starter['fonts'] ) : ?>
					<p class="lumena-starter__pages">
						<?php
						/* translators: %s: Comma-separated font names. */
						echo esc_html( sprintf( __( 'Fonts: %s', 'lumena-starter' ), implode( ', ', wp_list_pluck( $starter['fonts'], 'name' ) ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $missing ) : ?>
					<p class="lumena-starter__hint">
						<?php
						/* translators: %s: Plugin names. */
						echo esc_html( sprintf( __( 'Works best with: %s. Without it, simpler sections are used.', 'lumena-starter' ), implode( ', ', array_map( array( __CLASS__, 'plugin_name' ), $missing ) ) ) );
						?>
					</p>
				<?php endif; ?>
			</div>
			<div class="lumena-starter__footer">
				<?php if ( $is_active ) : ?>
					<span class="lumena-starter__status"><?php esc_html_e( 'Imported', 'lumena-starter' ); ?></span>
				<?php elseif ( is_wp_error( $check ) ) : ?>
					<span class="lumena-starter__status"><?php echo esc_html( $check->get_error_message() ); ?></span>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="import">
						<input type="hidden" name="action" value="lumena_starter_import" />
						<input type="hidden" name="starter" value="<?php echo esc_attr( $starter['slug'] ); ?>" />
						<?php wp_nonce_field( 'lumena_starter_import' ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Import', 'lumena-starter' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Human name of a plugin file, from its header when installed.
	 *
	 * @param string $file Plugin file.
	 * @return string
	 */
	public static function plugin_name( $file ) {
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( is_file( $path ) ) {
			$data = get_plugin_data( $path, false, false );
			if ( ! empty( $data['Name'] ) ) {
				return $data['Name'];
			}
		}
		return ucwords( str_replace( '-', ' ', dirname( $file ) ) );
	}
}
