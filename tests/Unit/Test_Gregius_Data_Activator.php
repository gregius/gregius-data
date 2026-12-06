<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

if ( ! defined( 'GREGIUS_DATA_VERSION' ) ) {
	define( 'GREGIUS_DATA_VERSION', '1.0.0' );
}

require_once __DIR__ . '/../../includes/class-gregius-data-activator.php';

class Test_Gregius_Data_Activator extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		gregius_data_test_stub_common_functions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_constant_version_is_defined() {
		$this->assertTrue( defined( 'GREGIUS_DATA_VERSION' ) );
		$this->assertSame( '1.0.0', GREGIUS_DATA_VERSION );
	}

	public function test_constant_version_option_is_correct() {
		$this->assertSame( 'gregius_data_db_version', Gregius_Data_Activator::VERSION_OPTION );
	}

	public function test_check_version_runs_upgrade_when_older_installed() {
		Functions\when( 'get_option' )->alias(
			function ( $name ) {
				if ( 'gregius_data_db_version' === $name ) {
					return '0.0.0';
				}
				return true;
			}
		);

		Functions\expect( 'update_option' )
			->once()
			->with( 'gregius_data_db_version', '1.0.0' );

		Functions\expect( 'add_action' )
			->once()
			->with( 'admin_notices', \Mockery::type( 'Closure' ) );

		Functions\when( 'post_type_exists' )->justReturn( true );
		Functions\when( 'taxonomy_exists' )->justReturn( true );

		Gregius_Data_Activator::check_version();
		$this->assertTrue( true );
	}

	public function test_check_version_skips_upgrade_when_same_version() {
		Functions\when( 'get_option' )->alias(
			function ( $name ) {
				if ( 'gregius_data_db_version' === $name ) {
					return '1.0.0';
				}
				return true;
			}
		);

		Functions\expect( 'update_option' )->never();
		Functions\expect( 'add_action' )->never();

		Functions\when( 'taxonomy_exists' )->justReturn( false );

		Gregius_Data_Activator::check_version();
		$this->assertTrue( true );
	}

	public function test_init_default_sync_settings_sets_defaults() {
		$called = array();

		Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) use ( &$called ) {
				$called[] = $name;
				return $default_value;
			}
		);

		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) use ( &$called ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- update_option stub signature.
				$called[] = $name;
			}
		);

		$reflection = new ReflectionMethod( Gregius_Data_Activator::class, 'init_default_sync_settings' );
		$reflection->setAccessible( true );
		$reflection->invoke( null );

		$this->assertContains( 'gregius_data_sync_enabled_post_types', $called );
		$this->assertContains( 'gregius_data_sync_enabled_statuses', $called );
		$this->assertContains( 'gregius_data_sync_real_time_sync', $called );
		$this->assertContains( 'gregius_data_sync_sync_meta', $called );
		$this->assertContains( 'gregius_data_sync_sync_terms', $called );
	}

	public function test_init_default_sync_settings_is_idempotent() {
		Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) {
				if ( str_starts_with( $name, 'gregius_data_sync_' ) ) {
					return 'already_set';
				}
				return $default_value;
			}
		);

		Functions\expect( 'update_option' )->never();

		$reflection = new ReflectionMethod( Gregius_Data_Activator::class, 'init_default_sync_settings' );
		$reflection->setAccessible( true );
		$reflection->invoke( null );

		$this->assertTrue( true );
	}

	public function test_migrate_prompt_active_removal_skips_fresh_install() {
		Functions\when( 'get_option' )->justReturn( false );
		Functions\expect( 'get_posts' )->never();
		Functions\expect( 'delete_post_meta' )->never();

		Gregius_Data_Activator::migrate_prompt_active_removal( '0.0.0' );
		$this->assertTrue( true );
	}

	public function test_migrate_prompt_active_removal_skips_when_guarded() {
		Functions\when( 'get_option' )->alias(
			function ( $name ) {
				return 'gregius_data_prompt_active_removal_migrated' === $name;
			}
		);
		Functions\expect( 'get_posts' )->never();

		Gregius_Data_Activator::migrate_prompt_active_removal( '1.2.2' );
		$this->assertTrue( true );
	}

	public function test_migrate_prompt_active_removal_deletes_meta_and_backfills() {
		$deleted = array();
		$updated = array();
		$options = array();

		Functions\when( 'get_option' )->justReturn( false );

		Functions\when( 'get_posts' )->alias(
			function ( $args ) {
				if ( isset( $args['post_type'] ) && 'gregius_prompt' === $args['post_type'] ) {
					return array( 10, 20 );
				}
				return array( 100 );
			}
		);

		Functions\when( 'get_post_meta' )->alias(
			function ( $post_id, $key, $single = false ) {
				$meta  = array(
					'_gregius_prompt_is_factory' => '1',
					'_gregius_prompt_status'     => 'published',
				);
				$value = $meta[ $key ] ?? '';
				return $single ? $value : array( $value );
			}
		);

		Functions\when( 'taxonomy_exists' )->justReturn( true );
		Functions\when( 'wp_get_object_terms' )->justReturn( array( 'system' ) );

		Functions\when( 'delete_post_meta' )->alias(
			function ( $post_id, $key ) use ( &$deleted ) {
				$deleted[] = array( $post_id, $key );
				return true;
			}
		);

		Functions\when( 'get_post_field' )->justReturn( '<!-- wp:gregius-data/rag-assistant {} /-->' );

		Functions\when( 'parse_blocks' )->justReturn(
			array(
				array(
					'blockName' => 'gregius-data/rag-assistant',
					'attrs'     => array(),
				),
			)
		);

		Functions\when( 'serialize_blocks' )->justReturn( '<!-- wp:gregius-data/rag-assistant {"promptId":10} /-->' );

		Functions\when( 'wp_update_post' )->alias(
			function ( $postarr ) use ( &$updated ) {
				$updated[] = $postarr;
				return 1;
			}
		);

		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) use ( &$options ) {
				$options[ $name ] = $value;
				return true;
			}
		);

		Gregius_Data_Activator::migrate_prompt_active_removal( '1.2.2' );

		// (a) Both retired keys deleted across prompt posts; factory marker preserved (never deleted).
		$deleted_keys = array_column( $deleted, 1 );
		$this->assertContains( '_gregius_prompt_selected', $deleted_keys );
		$this->assertContains( '_gregius_prompt_version', $deleted_keys );
		$this->assertNotContains( '_gregius_prompt_is_factory', $deleted_keys );

		// (b) Existing block backfilled.
		$this->assertCount( 1, $updated );

		// Guard option set (idempotency).
		$this->assertSame( true, $options['gregius_data_prompt_active_removal_migrated'] ?? null );
	}
}
