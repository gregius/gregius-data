<?php
/**
 * REST API: Search Controller
 *
 * Handles search-related REST API endpoints.
 *
 * @package Gregius_Data
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Gregius_Data_REST_Search_Controller
 *
 * REST API controller for search health monitoring.
 */
class Gregius_Data_REST_Search_Controller extends WP_REST_Controller {

	use Gregius_Data_Inactive_Connection;

	/**
	 * Settings manager instance
	 *
	 * @var Gregius_Data_Settings_Manager
	 */
	private $settings;

	/**
	 * Search fallback instance (lazy loaded)
	 *
	 * @var Gregius_Data_Search_Fallback
	 */
	private $fallback;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->namespace = 'gregius-data/v1';
		$this->rest_base = 'search';
		$this->settings  = new Gregius_Data_Settings_Manager();
	}

	/**
	 * Get fallback instance (lazy load)
	 *
	 * @return Gregius_Data_Search_Fallback
	 */
	private function get_fallback() {
		if ( ! $this->fallback ) {
			$this->fallback = new Gregius_Data_Search_Fallback();
		}
		return $this->fallback;
	}

	/**
	 * Get search schema instance (lazy load)
	 *
	 * @return Gregius_Data_Search_Schema
	 */
	private function get_search_schema() {
		static $search_schema = null;
		if ( ! $search_schema ) {
			$search_schema = new Gregius_Data_Search_Schema();
		}
		return $search_schema;
	}

	/**
	 * Get database instance (lazy load)
	 *
	 * @return Gregius_Data_DB
	 */
	private function get_db() {
		static $db = null;
		if ( ! $db ) {
			$db = new Gregius_Data_DB();
		}
		return $db;
	}

	/**
	 * Get canonical search settings scope.
	 *
	 * @return string
	 */
	private function get_search_settings_scope() {
		if ( defined( 'GREGIUS_DATA_SEARCH_SETTINGS_CONNECTION' ) ) {
			return GREGIUS_DATA_SEARCH_SETTINGS_CONNECTION;
		}

		return '__global__';
	}

	/**
	 * Register routes
	 */
	public function register_routes() {
		// GET /gregius-data/v1/search/health - Get search health status.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/health',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_health' ),
					'permission_callback' => array( $this, 'get_health_permissions_check' ),
				),
			)
		);

		// POST /gregius-data/v1/search/health/check - Run manual health check.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/health/check',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'check_health' ),
					'permission_callback' => array( $this, 'update_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'required'    => false,
						),
					),
				),
			)
		);

		// POST /gregius-data/v1/search/health/reset - Reset health metrics.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/health/reset',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reset_health' ),
					'permission_callback' => array( $this, 'update_health_permissions_check' ),
				),
			)
		);

		// GET /gregius-data/v1/search/status - Get search function status.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_status' ),
					'permission_callback' => array( $this, 'get_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'default'     => 'default',
						),
					),
				),
			)
		);

		// POST /gregius-data/v1/search/schema/create - Create search function and schema.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/schema/create',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_schema' ),
					'permission_callback' => array( $this, 'update_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'default'     => 'default',
						),
					),
				),
			)
		);

		// GET /gregius-data/v1/search/language-status - Get language status.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/language-status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_language_status' ),
					'permission_callback' => array( $this, 'get_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
			)
		);

		// POST /gregius-data/v1/search/update-language - Update search language.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/update-language',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_search_language' ),
					'permission_callback' => array( $this, 'update_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
			)
		);

		// POST /gregius-data/v1/search/fix-settings - Fix missing search settings.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/fix-settings',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'fix_settings' ),
					'permission_callback' => array( $this, 'update_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
			)
		);

		// GET /gregius-data/v1/search/trigram-status - Get pg_trgm extension status.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/trigram-status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_trigram_status' ),
					'permission_callback' => array( $this, 'get_health_permissions_check' ),
					'args'                => array(
						'connection' => array(
							'description' => 'Connection name',
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Get health status
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function get_health( $request ) {
		$fallback = $this->get_fallback();
		$health   = $fallback->get_health();
		$status   = $fallback->get_status();

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'status'               => $status,
					'total_searches'       => $health['total_searches'],
					'successful_searches'  => $health['successful_searches'],
					'consecutive_failures' => $health['consecutive_failures'],
					'success_rate'         => round( $health['success_rate'], 2 ),
					'last_success'         => $health['last_success'],
					'last_error'           => $health['last_error'],
					'last_error_time'      => $health['last_error_time'],
					'last_latency_ms'      => $health['last_latency_ms'],
					'last_alert_sent'      => $health['last_alert_sent'],
					'recent_errors'        => $health['recent_errors'],
				),
			),
			200
		);
	}

	/**
	 * Run manual health check
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function check_health( $request ) {
		$connection_name = $request->get_param( 'connection' );
		$fallback        = $this->get_fallback();
		$result          = $fallback->check_health( $connection_name );

		return new WP_REST_Response(
			array(
				'success' => 'healthy' === $result['status'],
				'data'    => $result,
			),
			200
		);
	}

	/**
	 * Reset health metrics
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function reset_health( $request ) {
		$fallback = $this->get_fallback();
		$fallback->reset_metrics();

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => 'Search health metrics reset successfully',
			),
			200
		);
	}

	/**
	 * Get search function status
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function get_status( $request ) {
		$connection_name = $request->get_param( 'connection' );
		if ( empty( $connection_name ) ) {
			$connection_name = 'default';
		}
		$settings_scope = $this->get_search_settings_scope();

		// Inactive connections are a deliberate, known state — not a server error.
		if ( $this->settings->is_connection_inactive( $connection_name ) ) {
			return $this->inactive_response();
		}

		// Check if schema version exists in settings.
		$schema_version = $this->settings->get_with_category( 'search', $settings_scope, 'schema_version', '' );

		// Also check if function actually exists in database.
		$search_schema = $this->get_search_schema();
		$status        = $search_schema->get_status( $connection_name );

		return new WP_REST_Response(
			array(
				'success'         => true,
				'data'            => $status,
				'schema_version'  => $schema_version,
				'connection_name' => $connection_name,
			),
			200
		);
	}

	/**
	 * Create search schema (PostgreSQL FTS function)
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function create_schema( $request ) {
		try {
			$connection_name = $request->get_param( 'connection' );
			if ( empty( $connection_name ) ) {
				$connection_name = 'default';
			}
			$settings_scope = $this->get_search_settings_scope();

			// Inactive connections are a deliberate, known state — not a server error.
			if ( $this->settings->is_connection_inactive( $connection_name ) ) {
				return $this->inactive_response();
			}

			// Get PDO connection.
			$db         = $this->get_db();
			$connection = $db->get_connection( $connection_name );
			if ( ! $connection ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => 'Failed to get database connection for: ' . $connection_name,
					),
					500
				);
			}

			// Use the search schema class to create the function Pass connection name for language storage).
			$search_schema = $this->get_search_schema();
			$success       = $search_schema->create_search_function( $connection, $connection_name );

			if ( ! $success ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => 'Failed to create search function. Check logs for details.',
					),
					500
				);
			}

			// Store schema version in settings.
			$version = '1.1.0'; // Updated for multi-language support.
			$this->settings->set_with_category_public( 'search', $settings_scope, 'schema_version', $version );

			return new WP_REST_Response(
				array(
					'success' => true,
					'version' => $version,
					'message' => 'Search schema created successfully',
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * Get language status
	 *
	 * Returns comparison between stored language and current WordPress locale
	 *
	 * @param WP_REST_Request $request Request object with 'connection' parameter.
	 * @return WP_REST_Response Response with language status information.
	 * @throws Exception If language helper file is not found.
	 */
	public function get_language_status( $request ) {
		try {
			$settings_scope = $this->get_search_settings_scope();

			// Require the language helper.
			$language_helper_path = GREGIUS_DATA_PLUGIN_DIR . 'includes/search/class-gregius-data-search-language.php';
			if ( ! file_exists( $language_helper_path ) ) {
				throw new Exception( 'Language helper file not found at: ' . esc_html( $language_helper_path ) );
			}
			require_once $language_helper_path;

			// Get stored language (using correct method with category).
			$stored_language = $this->settings->get_with_category( 'search', $settings_scope, 'language', 'english' );

			// Get current site language.
			$current_language = Gregius_Data_Search_Language::get_site_search_language();
			$current_locale   = get_locale();

			// Check if mismatch.
			$mismatch = ( $stored_language !== $current_language );

			return new WP_REST_Response(
				array(
					'success'  => true,
					'stored'   => $stored_language,
					'current'  => $current_language,
					'locale'   => $current_locale,
					'mismatch' => $mismatch,
				),
				200
			);
		} catch ( Exception $e ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * Update search language
	 *
	 * Recreates search function with current WordPress locale language
	 *
	 * @param WP_REST_Request $request Request object with 'connection' parameter.
	 * @return WP_REST_Response Response with update status.
	 * @throws Exception If database connection is unavailable.
	 */
	public function update_search_language( $request ) {
		$connection_name = $request->get_param( 'connection' );

		// Inactive connections are a deliberate, known state — not a server error.
		if ( $this->settings->is_connection_inactive( $connection_name ) ) {
			return $this->inactive_response();
		}

		try {
			// Require the schema class.
			require_once GREGIUS_DATA_PLUGIN_DIR . 'includes/search/class-gregius-data-search-schema.php';
			require_once GREGIUS_DATA_PLUGIN_DIR . 'includes/search/class-gregius-data-search-language.php';

			// Get current site language.
			$new_language = Gregius_Data_Search_Language::get_site_search_language();
			$locale       = get_locale();

			// Get database connection.
			$db         = $this->get_db();
			$connection = $db->get_connection( $connection_name );
			if ( ! $connection ) {
				throw new Exception( 'Database connection not found: ' . esc_html( $connection_name ) );
			}

			// Recreate the search functions (drops + CREATE OR REPLACE) via the schema helper.
			$schema = new Gregius_Data_Search_Schema();
			$schema->create_search_function( $connection, $connection_name );

			// Rebuild the precomputed search-vector column in the new language.
			$schema_manager = new Gregius_Data_Schema_Manager();
			$schema_manager->rebuild_search_vector( $connection, $connection_name, $new_language );

			return new WP_REST_Response(
				array(
					'success'  => true,
					'language' => $new_language,
					'locale'   => $locale,
					'message'  => 'Search language updated successfully',
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * Fix missing search settings
	 *
	 * Checks for missing search.language setting and adds it if not found.
	 * Does not change schema version - just patches missing settings.
	 *
	 * @param WP_REST_Request $request Request object with 'connection' parameter.
	 * @return WP_REST_Response Response with fixed settings information.
	 */
	public function fix_settings( $request ) {
		$settings_scope  = $this->get_search_settings_scope();
		$connection_name = $request->get_param( 'connection' );

		try {
			require_once GREGIUS_DATA_PLUGIN_DIR . 'includes/search/class-gregius-data-search-language.php';

			$fixed  = array();
			$values = array();

			// Check if search.language setting exists (using correct method with category).
			$stored_language = $this->settings->get_with_category( 'search', $settings_scope, 'language', null );

			if ( null === $stored_language ) {
				// Setting missing - add it.
				$current_language = Gregius_Data_Search_Language::get_site_search_language();
				$this->settings->set_with_category_public( 'search', $settings_scope, 'language', $current_language );

				$fixed[]                   = 'search.language';
				$values['search.language'] = $current_language;
			}

			$stored_retrieval_mode = $this->settings->get_with_category( 'search', $settings_scope, 'retrieval_mode', null );
			if ( null === $stored_retrieval_mode ) {
				$this->settings->set_with_category_public( 'search', $settings_scope, 'retrieval_mode', 'hybrid_default' );
				$fixed[]                         = 'search.retrieval_mode';
				$values['search.retrieval_mode'] = 'hybrid_default';
			}

			$stored_trigram_supported = $this->settings->get_with_category( 'search', $connection_name, 'trigram_supported', null );
			if ( null === $stored_trigram_supported ) {
				$trigram_key = 'search.' . $connection_name . '.trigram_supported';
				$this->settings->set_with_category_public( 'search', $connection_name, 'trigram_supported', false );
				// phpcs:disable Generic.Formatting.MultipleStatementAlignment.NotSameWarning -- Keep dynamic key assignments compact.
				$fixed[]        = $trigram_key;
				$values[ $trigram_key ] = false;
				// phpcs:enable Generic.Formatting.MultipleStatementAlignment.NotSameWarning
			}

			$stored_vector_supported = $this->settings->get_with_category( 'search', $connection_name, 'vector_supported', null );
			if ( null === $stored_vector_supported ) {
				$vector_key = 'search.' . $connection_name . '.vector_supported';
				$this->settings->set_with_category_public( 'search', $connection_name, 'vector_supported', false );
				// phpcs:disable Generic.Formatting.MultipleStatementAlignment.NotSameWarning -- Keep dynamic key assignments compact.
				$fixed[]       = $vector_key;
				$values[ $vector_key ] = false;
				// phpcs:enable Generic.Formatting.MultipleStatementAlignment.NotSameWarning
			}

			if ( empty( $fixed ) ) {
				return new WP_REST_Response(
					array(
						'success' => true,
						'message' => 'All search settings are present. No fixes needed.',
						'fixed'   => array(),
					),
					200
				);
			}

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => 'Missing search settings have been added.',
					'fixed'   => $fixed,
					'values'  => $values,
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * Get trigram (pg_trgm) extension status
	 *
	 * Checks if pg_trgm extension is installed and available.
	 *
	 * @param WP_REST_Request $request Request object with 'connection' parameter.
	 * @return WP_REST_Response Response with extension status.
	 * @throws Exception If database connection fails or query execution fails.
	 */
	public function get_trigram_status( $request ) {
		$connection_name = $request->get_param( 'connection' );

		try {
			// Get connection config to determine provider type.
			$connections = $this->settings->get_all_connections();

			if ( ! isset( $connections[ $connection_name ] ) ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => 'Connection not found: ' . $connection_name,
					),
					404
				);
			}

			$config = $connections[ $connection_name ];

			// Inactive connections are a known, deliberate state — not a server error.
			if ( Gregius_Data_Settings_Manager::is_config_inactive( $config ) ) {
				return $this->inactive_response();
			}

			$provider = isset( $config['type'] ) ? $config['type'] : 'postgresql';

			// Handle legacy 'supabase' type name (backward compatibility).
			if ( 'supabase' === $provider ) {
				$provider = 'postgrest';
			}

			// Route to appropriate implementation.
			if ( 'postgrest' === $provider ) {
				return $this->get_trigram_status_supabase( $connection_name, $config );
			}

			// PDO PostgreSQL path.
			$db         = $this->get_db();
			$connection = $db->get_connection( $connection_name );

			if ( ! $connection ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => 'No PostgreSQL connection available',
					),
					500
				);
			}

			// Check extension support for both trigram and vector to persist canonical capability truth.
			$stmt         = $connection->query( "SELECT * FROM pg_extension WHERE extname = 'pg_trgm'" );
			$is_installed = (bool) $stmt->fetchColumn();
			$vector_stmt  = $connection->query( "SELECT * FROM pg_extension WHERE extname = 'vector'" );
			$has_vector   = (bool) $vector_stmt->fetchColumn();

			$this->settings->set_with_category_public( 'search', $connection_name, 'trigram_supported', $is_installed );
			$this->settings->set_with_category_public( 'search', $connection_name, 'vector_supported', $has_vector );

			// Get extension version if installed.
			$version = null;
			if ( $is_installed ) {
				$version_sql  = "SELECT extversion FROM pg_extension WHERE extname = 'pg_trgm'";
				$version_stmt = $connection->query( $version_sql );
				// phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is required for PostgreSQL connections, $wpdb does not support PostgreSQL
				$version_result = $version_stmt->fetch( PDO::FETCH_ASSOC );
				$version        = $version_result ? $version_result['extversion'] : null;
			}

			return new WP_REST_Response(
				array(
					'success'      => true,
					'is_installed' => $is_installed,
					'version'      => $version,
					'message'      => $is_installed
							? 'pg_trgm extension is installed and available'
							: 'pg_trgm extension is not installed. Trigram typo tolerance will not work.',
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * Get trigram status for Supabase
	 *
	 * @param string $connection_name Connection name.
	 * @param array  $config          Connection configuration.
	 * @return WP_REST_Response Response with extension status.
	 */
	private function get_trigram_status_supabase( $connection_name, $config ) {
		if ( ! class_exists( 'Gregius_Data_PostgREST_Provider' ) ) {
			require_once __DIR__ . '/../providers/class-gregius-data-postgrest-provider.php';
		}

		$runtime_config = Gregius_Data_PostgREST_Provider::get_runtime_supabase_config( $config );

		if ( is_wp_error( $runtime_config ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $runtime_config->get_error_message(),
				),
				500
			);
		}

		// Query schema-status RPC once and derive both extension capabilities.
		$url  = rtrim( $runtime_config['project_url'], '/' ) . '/rest/v1/rpc/get_schema_status';
		$args = array(
			'method'  => 'POST',
			'headers' => Gregius_Data_PostgREST_Provider::build_supabase_headers( $runtime_config['publishable_key'], $runtime_config['secret_key'], false ),
			'body'    => '{}',
		);

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Failed to check pg_trgm extension: ' . $response->get_error_message(),
				),
				500
			);
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		$extensions   = ( is_array( $data ) && ! empty( $data['extensions'] ) && is_array( $data['extensions'] ) ) ? $data['extensions'] : array();
		$is_installed = ! empty( $extensions['pg_trgm'] );
		$has_vector   = ! empty( $extensions['vector'] );
		$version      = is_string( $extensions['pg_trgm'] ?? null ) ? $extensions['pg_trgm'] : null;

		$this->settings->set_with_category_public( 'search', $connection_name, 'trigram_supported', $is_installed );
		$this->settings->set_with_category_public( 'search', $connection_name, 'vector_supported', $has_vector );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'is_installed' => $is_installed,
				'version'      => $version,
				'message'      => $is_installed
					? 'pg_trgm extension is installed and available'
					: 'pg_trgm extension is not installed. Trigram typo tolerance will not work.',
			),
			200
		);
	}

	/**
	 * Permission check for getting health status
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool True if user can manage options.
	 */
	public function get_health_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission check for updating health status
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool True if user can manage options.
	 */
	public function update_health_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}
}
