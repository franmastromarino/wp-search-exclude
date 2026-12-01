<?php

namespace QuadLayers\QLSE\Controllers;

use QuadLayers\QLSE\Models\Settings as Models_Settings;
use QuadLayers\QLSE\Helpers;
use QuadLayers\QLSE\Api\Entities\Settings\Get as API_Settings_Get;
use QuadLayers\QLSE\Services\Entity_Options;


/**
 * Backend Class
 */
class Backend {

	protected static $instance;

	private function __construct() {
		/**
		 * Admin scripts
		 */

		add_action( 'admin_enqueue_scripts', array( $this, 'register_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_style' ) );
		/**
		* Admin menu
		*/
		add_action( 'admin_notices', array( $this, 'bulk_action_notices' ) );
		add_action( 'admin_init', array( $this, 'save_options' ) );
		/**
		 * Edit post metabox
		 */
		add_action( 'post_updated', array( $this, 'post_save' ) );
		add_action( 'edit_attachment', array( $this, 'post_save' ) );
		/**
		 * Add column to posts/pages list
		 */
		add_filter( 'manage_posts_columns', array( $this, 'add_column' ) );
		add_filter( 'manage_pages_columns', array( $this, 'add_column' ) );
		add_action( 'manage_posts_custom_column', array( $this, 'add_column_value' ), 10, 2 );
		add_action( 'manage_pages_custom_column', array( $this, 'add_column_value' ), 10, 2 );
		add_action( 'quick_edit_custom_box', array( $this, 'add_quick_edit_custom_box' ) );
		/**
		 * Add classic editor metabox
		 */
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		/**
		 * Add bulk edit actions
		 */
		add_action(
			'admin_init',
			function () {
				foreach ( get_post_types( array( 'show_ui' => true ), 'names' ) as $post_type ) {
					add_filter( "bulk_actions-edit-$post_type", array( $this, 'bulk_edit' ) );
					add_filter( "handle_bulk_actions-edit-$post_type", array( $this, 'bulk_action_handler' ), 10, 3 );
				}
			}
		);
		/**
		 * Display messages
		 */
		add_filter(
			'removable_query_args',
			function ( $args ) {
				$args[] = 'se_saved';
				return $args;
			}
		);

		/**
		 * Hook can be used outside the plugin.
		 *
		 * You can pass any post/page/custom_post ids in the array with first parameter.
		 * The second parameter specifies states of visibility in search to be set.
		 * Pass true if you want to hide posts/pages, or false - if you want show them in the search results.
		 *
		 * Example:
		 * Let's say you want "Exclude from Search Results" checkbox to be checked off by default
		 * for newly created posts, but not pages. In this case you can add following code
		 * to your theme's function.php:
		 *
		 * <code>
		 * add_filter('default_content', 'exclude_new_post_by_default', 10, 2);
		 * function exclude_new_post_by_default($content, $post)
		 * {
		 *      if ('post' === $post->post_type) {
		 *          do_action('searchexclude_hide_from_search', array($post->ID), true);
		 *      }
		 * }
		 * </code>
		 *
		 * @param array $post_ids array of post IDs
		 * @param bool $hide
		 */
		add_action( 'searchexclude_hide_from_search', array( $this, 'save_post_ids_to_search_exclude' ), 10, 2 );
	}



	public function bulk_action_notices() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count, not used to perform any action.
		if ( empty( $_GET['se_saved'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count, not used to perform any action.
		$count   = (int) $_GET['se_saved'];
		$message = sprintf(
			// translators: %d: number of items updated.
			_n(
				'%d item updated.',
				'%d items updated.',
				$count,
				'search-exclude'
			),
			$count
		);

		?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo esc_html( $message ); ?></p>
			</div>
		<?php
	}

	public function bulk_action_handler( $redirect, $doaction, $object_ids ) {
		/**
		 * Let's remove query args first
		 */
		$redirect = remove_query_arg(
			array( 'se_saved' ),
			$redirect
		);

		if ( 'se_show' !== $doaction && 'se_hide' !== $doaction ) {
			return $redirect;
		}

		/**
		 * Do something for "Make Draft" bulk action
		 */
		$exclude = ( 'se_hide' === $doaction );

		$this->save_post_ids_to_search_exclude( $object_ids, $exclude );

		$redirect = add_query_arg(
			'se_saved', /* just a parameter for URL */
			count( $object_ids ), /* how many posts have been selected */
			$redirect
		);

		return $redirect;
	}

	public function bulk_edit( $bulk_array ) {
		$bulk_array['se_hide'] = esc_html__( 'Hide from Search', 'search-exclude' );
		$bulk_array['se_show'] = esc_html__( 'Show in Search', 'search-exclude' );

		return $bulk_array;
	}

	/**
	 *
	 * Save post meta
	 *
	 * @param int  $post_id The ID of the post.
	 * @param bool $exclude Whether the post should be excluded from the search results.
	 */
	protected function save_post_id_to_search_exclude( $post_id, $exclude ) {
		$this->save_post_ids_to_search_exclude( array( intval( $post_id ) ), $exclude );
	}

	/**
	 * Adds or removes a set of post IDs from the excluded-posts list for the
	 * current request's post type.
	 *
	 * Also the callback of the public `searchexclude_hide_from_search` action.
	 * The post type is taken from `$_REQUEST['post_type']`, not from each post,
	 * so callers outside a list-table request should not rely on it.
	 *
	 * @param int[] $post_ids Post IDs to add to or remove from the excluded list.
	 * @param bool  $exclude  True to exclude the given posts, false to re-include them.
	 */
	public function save_post_ids_to_search_exclude( $post_ids, $exclude ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- called only from post_save() (nonce verified above) and bulk_action_handler() (nonce verified by WP core's bulk-posts action), or directly by third-party code via the searchexclude_hide_from_search hook.
		$post_type = isset( $_REQUEST['post_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_type'] ) ) : '';

		$exclude = (bool) $exclude;
		$entries = Models_Settings::instance()->get()->get( 'entries' );

		if ( ! isset( $entries[ $post_type ] ) ) {
			$entries[ $post_type ] = array(
				'all' => false,
				'ids' => array(),
			);
		}

		$excluded = isset( $entries[ $post_type ]['ids'] ) && is_array( $entries[ $post_type ]['ids'] )
		? $entries[ $post_type ]['ids']
		: array();

		if ( $exclude ) {
			$entries[ $post_type ]['ids'] = array_values( array_unique( array_merge( $excluded, $post_ids ) ) );
		} else {
			$entries[ $post_type ]['ids'] = array_values( array_diff( $excluded, $post_ids ) );
		}

		Models_Settings::instance()->save( array( 'entries' => $entries ) );
	}

	/**
	 * Checks whether a post is currently excluded from search results.
	 *
	 * @param int $post_id The ID of the post to check.
	 * @return bool True if the post is excluded, false otherwise.
	 */
	protected function is_excluded( $post_id ) {
		$post_type = get_post_type( $post_id );

		$entries = Models_Settings::instance()->get()->get( 'entries' );

		if ( ! isset( $entries[ $post_type ] ) ) {
			return false;
		}

		if ( $entries[ $post_type ]['all'] ) {
			return true;
		}

		$excluded = isset( $entries[ $post_type ]['ids'] ) && is_array( $entries[ $post_type ]['ids'] )
			? $entries[ $post_type ]['ids']
			: array();

		return false !== array_search( $post_id, $excluded, true );
	}

	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $params is read as $params['key'] inside the included view file via PHP's include scope-sharing.
	protected function view( $view, $params = array() ) {
		include QLSE_PLUGIN_DIR . '/lib/views/' . $view . '.php';
	}

	public function register_scripts() {
		global $wp_version;

		$backend = include QLSE_PLUGIN_DIR . 'build/backend/js/index.asset.php';
		$store   = include QLSE_PLUGIN_DIR . 'build/store/js/index.asset.php';

		wp_register_script(
			'qlse-backend',
			plugins_url( '/build/backend/js/index.js', QLSE_PLUGIN_FILE ),
			array_merge(
				$backend['dependencies'],
				array( 'inline-edit-post' )
			),
			$backend['dependencies'],
			$backend['version'],
			true
		);

		wp_register_style(
			'qlse-backend',
			plugins_url( '/build/backend/css/style.css', QLSE_PLUGIN_FILE ),
			array(),
			QLSE_PLUGIN_VERSION
		);

		wp_register_script(
			'qlse-store',
			plugins_url( '/build/store/js/index.js', QLSE_PLUGIN_FILE ),
			$store['dependencies'],
			$store['version'],
			true
		);

		wp_localize_script(
			'qlse-store',
			'qlseStore',
			array(
				'WP_VERSION'      => $wp_version,
				'QLSE_REST_ROUTE' => API_Settings_Get::get_rest_path(),

			)
		);
	}

	public function enqueue_scripts() {
		$entity_options = Entity_Options::instance();
		$post_types     = $entity_options->get_entries();

		$allowed_screens = array( 'settings_page_search_exclude' );
		$current_screen  = get_current_screen()->id;

		foreach ( $post_types as $type ) {
			$allowed_screens = array_merge( $allowed_screens, array( 'edit-' . $type->name ) );
		}

		if (
			! in_array( $current_screen, $allowed_screens, true ) ) {
		return;
		}

		/**
		 * Load admin scripts
		 */
		wp_enqueue_media();
		wp_enqueue_script( 'qlse-backend' );
	}

	public function enqueue_style() {
		$entity_options  = Entity_Options::instance();
		$post_types      = $entity_options->get_entries();
		$current_screen  = get_current_screen()->id;
		$allowed_screens = array();

		foreach ( $post_types as $type ) {
			$allowed_screens[] = 'edit-' . $type->name;
		}

		if ( ! in_array( $current_screen, $allowed_screens, true ) ) {
			return;
		}

		wp_enqueue_style( 'qlse-backend' );
	}

	public function add_quick_edit_custom_box( $column_name ) {
		if ( 'search_exclude' === $column_name ) {
			$this->view( 'quick-edit' );
		}
	}

	public function add_column( $columns ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return $columns;
		}

		$entity_options = Entity_Options::instance();
		$post_types     = $entity_options->get_entries();

		if ( ! isset( $post_types[ $screen->post_type ] ) ) {
			return $columns;
		}

		$columns['search_exclude'] = esc_html__( 'Search Excluded', 'search-exclude' );
		return $columns;
	}

	public function add_column_value( $column_name, $post_id ) {
		if ( 'search_exclude' === $column_name ) {
			$this->view(
				'column-cell',
				array(
					'exclude' => $this->is_excluded( $post_id ),
					'post_id' => $post_id,
				)
			);
		}
	}

	/**
	 * Saves the "Exclude from Search Results" metabox checkbox state for a post.
	 *
	 * Hooked to `post_updated` and `edit_attachment`. Quick Edit saves go
	 * through `post_updated` too. Does nothing unless the request carries the
	 * `sep_metabox_nonce` nonce (rendered in both the classic metabox and the
	 * Quick Edit row) and the current user has the `edit_post` capability.
	 *
	 * @param int $post_id The ID of the post being saved.
	 * @return int The same post ID, unchanged.
	 */
	public function post_save( $post_id ) {
		if ( ! isset( $_POST['sep'] ) ) {
			return $post_id;
		}

		if ( ! isset( $_POST['metabox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['metabox_nonce'] ) ), 'sep_metabox_nonce' ) ) {
			return $post_id;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $post_id;
		}

		$sep     = map_deep( wp_unslash( $_POST['sep'] ), 'sanitize_text_field' );
		$exclude = ( isset( $sep['exclude'] ) ) ? filter_var( $sep['exclude'], FILTER_VALIDATE_BOOLEAN ) : false;

		$this->save_post_id_to_search_exclude( $post_id, $exclude );

		return $post_id;
	}

	public function options() {
		$excluded = Models_Settings::instance()->get()->get( 'excluded' );
		$query    = new \WP_Query(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'post__in'    => $excluded,
				'order'       => 'ASC',
				'nopaging'    => true,
			)
		);
		$this->view(
			'options',
			array(
				'excluded' => $excluded,
				'query'    => $query,
			)
		);
	}

	public function save_options() {
		if ( ! isset( $_POST['search_exclude_submit'] ) ) {
			return;
		}

		check_admin_referer( 'search_exclude_submit' );

		$this->check_permissions();

		$sep_exclude = isset( $_POST['sep_exclude'] ) ? map_deep( wp_unslash( $_POST['sep_exclude'] ), 'sanitize_text_field' ) : array();

		$excluded = Helpers::filter_posts_ids( $sep_exclude );

		Models_Settings::instance()->save( array( 'excluded' => $excluded ) );
	}

	/**
	 * Verifies the current user can manage the plugin's excluded-posts list,
	 * and halts the request with an error response if not. The status code is
	 * an implementation detail and may change (403 would be more precise than
	 * the current 401).
	 *
	 * The required capability defaults to `edit_others_pages` and can be
	 * changed via the `searchexclude_filter_permissions` filter.
	 */
	private function check_permissions() {
		$capability = apply_filters( 'searchexclude_filter_permissions', 'edit_others_pages' );

		if ( ! current_user_can( $capability ) ) {
			wp_die(
				esc_html__( 'Not enough permissions', 'search-exclude' ),
				'',
				array(
					'response' => 401,
					'exit'     => true,
				)
			);
		}
	}

	public function add_meta_box() {
		$current_screen = get_current_screen();
		// Do not show meta box on service pages.
		if ( empty( $current_screen->post_type ) ) {
			return;
		}
		// Check if this is the Gutenberg editor.
		if ( function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( $current_screen->post_type ) ) {
			// This is the Gutenberg editor, don't add the meta box.
			return;
		}
		add_meta_box(
			'sep_metabox_id',
			esc_html__( 'Search Exclude', 'search-exclude' ),
			function ( $post ) {
				wp_nonce_field( 'sep_metabox_nonce', 'metabox_nonce' );
				$this->view( 'metabox', array( 'exclude' => $this->is_excluded( $post->ID ) ) );
			},
			null,
			'side'
		);
	}

	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
}
