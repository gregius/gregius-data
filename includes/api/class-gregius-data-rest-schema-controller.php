<?php
/**
 * REST API Controller for Schema Management
 *
 * @package Gregius_Data
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * REST API Controller for Schema Management
 *
 * Handles REST API endpoints for PostgreSQL schema operations
 */
class Gregius_Data_REST_Schema_Controller extends WP_REST_Controller {

	use Gregius_Data_Inactive_Connection;

	/**
	 * The namespace of this controller's route.
	 *
	 * @var string
	 */
	protected $namespace = 'gregius-data/v1';

	/**
	 * The base of this controller's route.
	 *
	 * @var string
	 */
	protected $rest_base = 'schema';

	/**
	 * Settings manager instance
	 *
	 * @var Gregius_Data_Settings_Manager
	 */
	private $settings_manager;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Initialize settings manager lazily.
		$this->settings_manager = null;
	}

	/**
	 * Get settings manager instance (lazy initialization)
	 *
	 * @return Gregius_Data_Settings_Manager
	 */
	private function get_settings_manager() {
		if ( null === $this->settings_manager ) {
			$this->settings_manager = new Gregius_Data_Settings_Manager();
		}
		return $this->settings_manager;
	}

	/**
	 * Canonical inactive determination for a named connection.
	 *
	 * @param string $connection_name Connection name.
	 * @return bool True when the connection is inactive.
	 */
	private function is_connection_inactive( $connection_name ) {
		return $this->get_settings_manager()->is_connection_inactive( $connection_name );
	}

	/**
	 * Register the routes for the schema endpoints
	 */
	public function register_routes() {

		// GET /gregius-data/v1/schema/status - Get schema status.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'connection' => array(
						'description' => 'Connection name to check status for',
						'type'        => 'string',
						'default'     => 'default',
						'required'    => false,
					),
				),
			)
		);

		// POST /gregius-data/v1/schema/create - Create schema.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/create',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_schema' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'connection' => array(
						'description' => 'Connection name to create schema for',
						'type'        => 'string',
						'default'     => 'default',
						'required'    => false,
					),
				),
			)
		);

		// POST /gregius-data/v1/schema/upgrade - Upgrade schema.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/upgrade',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upgrade_schema' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'connection' => array(
						'description' => 'Connection name to upgrade schema for',
						'type'        => 'string',
						'default'     => 'default',
						'required'    => false,
					),
				),
			)
		);

		// POST /gregius-data/v1/schema/verify - Verify schema exists (Supabase).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/verify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'verify_schema' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'connection' => array(
						'description' => 'Connection name to verify schema for',
						'type'        => 'string',
						'required'    => true,
					),
				),
			)
		);

		// GET /gregius-data/v1/schema/sql - Download SQL file (Supabase).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/sql',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'download_sql' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'connection' => array(
						'description' => 'Connection name to get SQL for',
						'type'        => 'string',
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * Get schema status
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_status( $request ) {
		try {
			// Get connection name from request parameter.
			$connection_name = $request->get_param( 'connection' ) ? $request->get_param( 'connection' ) : 'default';

			// Inactive connections are a deliberate, known state — not a server error.
			if ( $this->is_connection_inactive( $connection_name ) ) {
				return $this->inactive_response();
			}

			// Get connection config.
			$settings_manager = $this->get_settings_manager();
			$connections      = $settings_manager->get_all_connections();

			if ( ! isset( $connections[ $connection_name ] ) ) {
				return new WP_Error(
					'connection_not_found',
					/* translators: %s: connection name */
					sprintf( __( 'Connection "%s" not found', 'gregius-data' ), $connection_name ),
					array( 'status' => 404 )
				);
			}

			$config = $connections[ $connection_name ];

			// Handle PostgREST differently from direct PostgreSQL.
			if ( 'postgrest' === $config['type'] ) {
				// Delegate to the schema manager so Supabase and PDO share ONE status path.
				$schema_manager = new Gregius_Data_Schema_Manager();

				return new WP_REST_Response( $schema_manager->get_schema_status( $connection_name ), 200 );
			} else {
				// For PDO connections, use schema manager.
				$schema_manager = new Gregius_Data_Schema_Manager();
				$status         = $schema_manager->get_schema_status( $connection_name );

				return new WP_REST_Response( $status, 200 );
			}
		} catch ( Exception $e ) {
			return new WP_Error(
				'schema_error',
				'Error getting schema status: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Create schema
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function create_schema( $request ) {
		try {
			// Get connection name from request parameter.
			$connection_name = $request->get_param( 'connection' ) ? $request->get_param( 'connection' ) : 'default';

			// Inactive connections are a deliberate, known state — not a server error.
			if ( $this->is_connection_inactive( $connection_name ) ) {
				return $this->inactive_response();
			}

			// Get schema manager instance.
			$schema_manager = new Gregius_Data_Schema_Manager();

			// Create the schema for the specified connection.
			$result = $schema_manager->create_all_tables( $connection_name );

			if ( $result['success'] ) {
				return new WP_REST_Response(
					array(
						'success' => true,
						/* translators: %s: connection name */
						'message' => sprintf( __( 'Schema created successfully for connection "%s"', 'gregius-data' ), $connection_name ),
						'data'    => $result,
					),
					200
				);
			} else {
				return new WP_Error(
					'schema_create_failed',
					$result['message'] ?? __( 'Failed to create schema', 'gregius-data' ),
					array(
						'status' => 500,
						'data'   => $result,
					)
				);
			}
		} catch ( Exception $e ) {
			return new WP_Error(
				'schema_error',
				'Error creating schema: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Upgrade schema
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function upgrade_schema( $request ) {
		try {
			// Get connection name from request parameter.
			$connection_name = $request->get_param( 'connection' ) ? $request->get_param( 'connection' ) : 'default';

			// Inactive connections are a deliberate, known state — not a server error.
			if ( $this->is_connection_inactive( $connection_name ) ) {
				return $this->inactive_response();
			}

			// Get schema manager instance.
			$schema_manager = new Gregius_Data_Schema_Manager();

			// Upgrade the schema for the specified connection.
			$result = $schema_manager->upgrade_schema_to_latest( $connection_name );

			if ( $result['success'] ) {
				return new WP_REST_Response(
					array(
						'success' => true,
						/* translators: %s: connection name */
						'message' => sprintf( __( 'Schema upgraded successfully for connection "%s"', 'gregius-data' ), $connection_name ),
						'data'    => $result,
					),
					200
				);
			} else {
				return new WP_Error(
					'schema_upgrade_failed',
					$result['message'] ?? __( 'Failed to upgrade schema', 'gregius-data' ),
					array(
						'status' => 500,
						'data'   => $result,
					)
				);
			}
		} catch ( Exception $e ) {
			return new WP_Error(
				'schema_error',
				'Error upgrading schema: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Verify schema exists (Supabase only)
	 *
	 * Checks if gregius_data_schema_meta table exists and returns current version.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function verify_schema( $request ) {
		try {
			$connection_name = $request->get_param( 'connection' );

			// Inactive connections are a deliberate, known state — not a server error.
			if ( $this->is_connection_inactive( $connection_name ) ) {
				return $this->inactive_response();
			}

			// Get connection config.
			$settings_manager = $this->get_settings_manager();
			$connections      = $settings_manager->get_all_connections();

			if ( ! isset( $connections[ $connection_name ] ) ) {
				return new WP_Error(
					'connection_not_found',
					/* translators: %s: connection name */
					sprintf( __( 'Connection "%s" not found', 'gregius-data' ), $connection_name ),
					array( 'status' => 404 )
				);
			}

			$config = $connections[ $connection_name ];

			// Only for Supabase connections.
			if ( 'postgrest' !== $config['type'] && 'supabase' !== $config['type'] ) {
				return new WP_Error(
					'invalid_connection_type',
					__( 'Schema verification is only available for Supabase connections', 'gregius-data' ),
					array( 'status' => 400 )
				);
			}

			// Load PostgREST provider.
			require_once plugin_dir_path( __FILE__ ) . '../providers/class-gregius-data-postgrest-provider.php';
			$provider       = new Gregius_Data_PostgREST_Provider( $config );           // Check schema version.
			$version_result = $provider->get_schema_version();

			$expected_version = $request->get_param( 'expected_version' );
			if ( empty( $expected_version ) ) {
				$expected_version = GREGIUS_DATA_SCHEMA_VERSION;
			}

			$version = ( ! empty( $version_result['success'] ) && ! empty( $version_result['version'] ) )
				? $version_result['version']
				: '0.0.0';

			// Not created / unreachable.
			if ( '0.0.0' === $version || 'unknown' === $version ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'message' => __( 'Schema not found. Please run the SQL file in Supabase SQL Editor.', 'gregius-data' ),
						'version' => '0.0.0',
						'status'  => 'not_created',
					),
					200
				);
			}

			// Still on an older schema.
			if ( version_compare( $version, $expected_version, '<' ) ) {
				return new WP_REST_Response(
					array(
						'success'          => false,
						'message'          => sprintf(
							/* translators: 1: current version, 2: required version */
							__( 'Schema is still on version %1$s. This plugin requires %2$s. Re-run the updated SQL file.', 'gregius-data' ),
							$version,
							$expected_version
						),
						'version'          => $version,
						'required_version' => $expected_version,
						'status'           => 'outdated',
					),
					200
				);
			}

			// Newer than this plugin understands (rollback / shared project).
			if ( version_compare( $version, $expected_version, '>' ) ) {
				return new WP_REST_Response(
					array(
						'success'          => true,
						'message'          => sprintf(
							/* translators: 1: current version, 2: expected version */
							__( 'Schema is on version %1$s, newer than this plugin expects (%2$s).', 'gregius-data' ),
							$version,
							$expected_version
						),
						'version'          => $version,
						'required_version' => $expected_version,
						'status'           => 'newer',
					),
					200
				);
			}

			// Up to date.
			$config['schema_version'] = $version;
			$config['schema_status']  = 'ready';
			$settings_manager->save_connection( $connection_name, $config );

			return new WP_REST_Response(
				array(
					'success'          => true,
					'message'          => sprintf(
						/* translators: %s: schema version number */
						__( 'Schema verified successfully. Version: %s', 'gregius-data' ),
						$version
					),
					'version'          => $version,
					'required_version' => $expected_version,
					'status'           => 'ready',
				),
				200
			);
		} catch ( Exception $e ) {
			return new WP_Error(
				'verification_error',
				'Error verifying schema: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Download SQL file (Supabase only)
	 *
	 * Returns the SQL file content for manual execution in Supabase SQL Editor.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function download_sql( $request ) {
		try {
			$connection_name = $request->get_param( 'connection' );

			// Get connection config.
			$settings_manager = $this->get_settings_manager();
			$connections      = $settings_manager->get_all_connections();

			if ( ! isset( $connections[ $connection_name ] ) ) {
				return new WP_Error(
					'connection_not_found',
					/* translators: %s: connection name */
					sprintf( __( 'Connection "%s" not found', 'gregius-data' ), $connection_name ),
					array( 'status' => 404 )
				);
			}

			$config = $connections[ $connection_name ];

			// Only for Supabase connections.
			if ( 'postgrest' !== $config['type'] && 'supabase' !== $config['type'] ) {
				return new WP_Error(
					'invalid_connection_type',
					__( 'SQL download is only available for Supabase connections', 'gregius-data' ),
					array( 'status' => 400 )
				);
			}

			// Get SQL file path.
			$sql_file = plugin_dir_path( __FILE__ ) . '../sql/postgrest-schema.sql';

			if ( ! file_exists( $sql_file ) ) {
				return new WP_Error(
					'sql_file_not_found',
					__( 'SQL file not found', 'gregius-data' ),
					array( 'status' => 404 )
				);
			}

			// Read SQL content.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local SQL file, not a remote URL.
			$sql_content = file_get_contents( $sql_file );

			if ( false === $sql_content ) {
				return new WP_Error(
					'sql_read_error',
					__( 'Failed to read SQL file', 'gregius-data' ),
					array( 'status' => 500 )
				);
			}

			// Substitute the site search language into the search-vector trigger
			// and backfill (the shipped SQL defaults to 'english').
			require_once plugin_dir_path( __FILE__ ) . '../search/class-gregius-data-search-language.php';
			$site_language = Gregius_Data_Search_Language::get_site_search_language();
			if ( ! Gregius_Data_Search_Language::is_language_supported( $site_language ) ) {
				$site_language = 'simple';
			}
			$sql_content = str_replace(
				"to_tsvector('english',",
				"to_tsvector('{$site_language}',",
				$sql_content
			);

			// Extract project ref for dashboard URL.
			$project_ref = '';
			if ( preg_match( '/https:\/\/([^\.]+)\.supabase\.co/', $config['project_url'], $matches ) ) {
				$project_ref = $matches[1];
			}

			// Return SQL content with instructions.
			return new WP_REST_Response(
				array(
					'success'       => true,
					'sql'           => $sql_content,
					'filename'      => 'postgrest-schema.sql',
					'instructions'  => array(
						'1. Copy the SQL content below',
						'2. Open Supabase SQL Editor: https://supabase.com/dashboard/project/' . $project_ref . '/sql',
						'3. Create a new query',
						'4. Paste the SQL content',
						'5. Click "Run" to execute',
						'6. Wait for completion (30-60 seconds)',
						'7. Return here and click "Verify Schema"',
					),
					'dashboard_url' => $project_ref ? 'https://supabase.com/dashboard/project/' . $project_ref . '/sql' : '',
				),
				200
			);
		} catch ( Exception $e ) {
			return new WP_Error(
				'download_error',
				'Error downloading SQL: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Check if a given request has access to get items
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_Error|bool True if the request has read access, WP_Error object otherwise.
	 */
	public function get_items_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}
}
