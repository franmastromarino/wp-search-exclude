<?php
namespace QuadLayers\QLSE\Api\Entities\Settings;

use QuadLayers\QLSE\Models\Settings as Models_Settings;
use QuadLayers\QLSE\Api\Entities\Settings\Base;

/**
 * API_Rest_Settings_Post Class
 */
class Post extends Base {

	protected static $route_path = 'settings';

	/**
	 * Saves the settings payload sent in the request body as the plugin's
	 * new settings (excluded entries, taxonomies, and author state).
	 *
	 * @param \WP_REST_Request $request The current REST request; its raw JSON body is the new settings.
	 * @return bool|\WP_REST_Response The save result, or a `code`/`message` response on error (see {@see Base::handle_response()}).
	 */
	public function callback( \WP_REST_Request $request ) {

		try {
			$body = json_decode( $request->get_body(), true );

			if ( ! is_array( $body ) ) {
				return $this->handle_response(
					array(
						'code'    => 'invalid_body',
						'message' => esc_html__( 'Invalid request body.', 'search-exclude' ),
					)
				);
			}

			$status = Models_Settings::instance()->save( $body );
			return $this->handle_response( $status );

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
		return array(
			'entries'    => array(
				'type'              => 'object',
				'required'          => false,
				'validate_callback' => 'rest_validate_request_arg',
			),
			'taxonomies' => array(
				'type'              => 'object',
				'required'          => false,
				'validate_callback' => 'rest_validate_request_arg',
			),
			'author'     => array(
				'type'              => 'object',
				'required'          => false,
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	public static function get_rest_method() {
		return \WP_REST_Server::CREATABLE;
	}


	public function get_rest_permission() {
		$capability = apply_filters( 'searchexclude_filter_permissions', 'edit_others_pages' );

		if ( ! current_user_can( $capability ) ) {
			return false;
		}

		return true;
	}
}
