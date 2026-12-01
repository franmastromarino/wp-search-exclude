<?php
namespace QuadLayers\QLSE\Api\Entities\Settings;

use QuadLayers\QLSE\Models\Settings as Models_Settings;
use QuadLayers\QLSE\Api\Entities\Settings\Base;

/**
 * API_Rest_Settings_Get Class
 */
class Get extends Base {

	protected static $route_path = 'settings';

	/**
	 * Returns the plugin's current settings (excluded entries, taxonomies, and author state).
	 *
	 * @param \WP_REST_Request $request The current REST request (unused; this route takes no args).
	 * @return array|\WP_REST_Response The settings array, or a `code`/`message` response on error (see {@see Base::handle_response()}).
	 */
	public function callback( \WP_REST_Request $request ) {

		try {
			$settings = Models_Settings::instance()->get()->getProperties();
			return $this->handle_response( $settings );
		} catch ( \Throwable  $error ) {
			return $this->handle_response(
				array(
					'code'    => $error->getCode(),
					'message' => $error->getMessage(),
				)
			);
		}
	}

	public static function get_rest_args() {
		return array();
	}

	public static function get_rest_method() {
		return \WP_REST_Server::READABLE;
	}


	public function get_rest_permission() {
		$capability = apply_filters( 'searchexclude_filter_permissions', 'edit_others_pages' );

		if ( ! current_user_can( $capability ) ) {
			return false;
		}

		return true;
	}
}
