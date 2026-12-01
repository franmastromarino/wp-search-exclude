<?php

namespace QuadLayers\QLSE\Api\Entities\Settings;

use QuadLayers\QLSE\Api\Entities\Settings\Routes_Library as Settings_Routes_Library;
use QuadLayers\QLSE\Api\Route as Route_Interface;

/**
 * Base class for the plugin's `/quadlayers/search-exclude/settings` REST route handlers.
 *
 * Concrete routes (see {@see Get}, {@see Post}) extend this to provide their
 * own HTTP method, args schema, and request callback.
 */
abstract class Base implements Route_Interface {
	protected static $route_path = null;

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_route' ) );
		Settings_Routes_Library::instance()->register( $this );
	}

	/**
	 * Registers this route with WordPress on `rest_api_init`.
	 */
	public function register_rest_route() {
		register_rest_route(
			Settings_Routes_Library::get_namespace(),
			static::get_rest_route(),
			array(
				'args'                => static::get_rest_args(),
				'methods'             => static::get_rest_method(),
				'callback'            => array( $this, 'callback' ),
				'permission_callback' => array( $this, 'get_rest_permission' ),
			)
		);
	}

	public static function get_rest_route() {
		return static::$route_path;
	}

	public static function get_name() {
		$path   = static::get_rest_path();
		$method = strtolower( static::get_rest_method() );
		return "$path/$method";
	}

	public static function get_rest_path() {
		$rest_namespace = Settings_Routes_Library::get_namespace();
		$rest_route     = self::get_rest_route();

		return "{$rest_namespace}/{$rest_route}";
	}

	public static function get_rest_args() {
		return array();
	}

	private static function get_error( $code, $message ) {
		return array(
			'code'    => $code,
			'message' => $message,
		);
	}

	/**
	 * Passes a route callback's return value through to the REST response.
	 *
	 * On success the value is returned unchanged (an array from {@see Get},
	 * a bool from {@see Post}). If it is an array containing `code` and
	 * `message` keys, it is instead wrapped by `rest_ensure_response()` in a
	 * plain `WP_REST_Response` carrying only those two keys. That response
	 * has HTTP status 200 and is not a `WP_Error`.
	 *
	 * @param mixed $response The raw value returned by the route's callback.
	 * @return mixed The unchanged value, or a `WP_REST_Response` for a `code`/`message` array.
	 */
	public function handle_response( $response ) {

		if ( isset( $response['code'], $response['message'] ) ) {
			return rest_ensure_response(
				self::get_error(
					$response['code'],
					$response['message']
				)
			);
		}

		return $response;
	}

	public static function get_rest_url() {

		$blog_id   = get_current_blog_id();
		$rest_path = self::get_rest_path();

		return get_rest_url( $blog_id, $rest_path );
	}

	/**
	 * Default REST permission check for this route.
	 *
	 * @return bool True if the current user has the required capability.
	 */
	public function get_rest_permission() {
		$capability = apply_filters( 'searchexclude_filter_permissions', 'edit_others_pages' );

		if ( ! current_user_can( $capability ) ) {
			return false;
		}

		return true;
	}
}
