<?php
namespace QuadLayers\QLSE\Api\Entities\Settings;

use QuadLayers\QLSE\Models\Settings as Models_Settings;
use QuadLayers\QLSE\Api\Entities\Settings\Base;

/**
 * API_Rest_Settings_Post Class
 */
class Post extends Base {

	protected static $route_path = 'settings';

	public function callback( \WP_REST_Request $request ) {

		try {
			// throw new \Exception( esc_html__( 'Unknown error.', 'search-exclude' ), 500 );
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
