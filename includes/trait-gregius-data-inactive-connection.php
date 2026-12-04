<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Shared inactive-connection response contract for REST controllers.
 *
 * @package Gregius_Data
 */

trait Gregius_Data_Inactive_Connection {

	/**
	 * Canonical graceful response for an inactive connection.
	 *
	 * An inactive connection is a deliberate, known state — not a server error —
	 * so usage endpoints return HTTP 200 with this body (never a 500) and do not
	 * attempt a database connection.
	 *
	 * @since 1.2.2
	 *
	 * @return WP_REST_Response
	 */
	protected function inactive_response() {
		return new WP_REST_Response(
			array(
				'success' => false,
				'reason'  => 'inactive',
				'error'   => 'Connection is inactive',
			),
			200
		);
	}
}
