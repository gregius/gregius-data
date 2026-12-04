<?php
/**
 * Canonical inactive-connection determination (R1) tests.
 *
 * Verifies the single canonical is_active interpretation: false / 0 / '0' /
 * 'b:0;' / '' resolve to inactive; true / 1 / '1' / 'b:1;' resolve to active;
 * and an absent is_active key (a legacy connection) resolves to active.
 *
 * @package gregius-data
 */

require_once __DIR__ . '/../../includes/class-gregius-data-settings-manager.php';

/**
 * Canonical inactive-connection determination tests.
 */
class Test_Gregius_Data_Inactive_Connection extends PHPUnit\Framework\TestCase {

	/**
	 * Values that must resolve to inactive.
	 *
	 * @return array<string,array>
	 */
	public function inactive_values() {
		return array(
			'bool false'      => array( false ),
			'int 0'           => array( 0 ),
			'string 0'        => array( '0' ),
			'serialized b:0;' => array( 'b:0;' ),
			'empty string'    => array( '' ),
		);
	}

	/**
	 * Values that must resolve to active.
	 *
	 * @return array<string,array>
	 */
	public function active_values() {
		return array(
			'bool true'       => array( true ),
			'int 1'           => array( 1 ),
			'string 1'        => array( '1' ),
			'serialized b:1;' => array( 'b:1;' ),
		);
	}

	/**
	 * @dataProvider inactive_values
	 *
	 * @param mixed $value is_active value.
	 */
	public function test_resolve_is_active_inactive( $value ) {
		$this->assertFalse( Gregius_Data_Settings_Manager::resolve_is_active( $value ) );
	}

	/**
	 * @dataProvider active_values
	 *
	 * @param mixed $value is_active value.
	 */
	public function test_resolve_is_active_active( $value ) {
		$this->assertTrue( Gregius_Data_Settings_Manager::resolve_is_active( $value ) );
	}

	/**
	 * A config carrying an inactive flag is inactive.
	 */
	public function test_is_config_inactive_inactive_flags() {
		foreach ( $this->inactive_values() as $label => $data ) {
			$this->assertTrue(
				Gregius_Data_Settings_Manager::is_config_inactive( array( 'is_active' => $data[0] ) ),
				$label
			);
		}
	}

	/**
	 * A config carrying an active flag is not inactive.
	 */
	public function test_is_config_inactive_active_flags() {
		foreach ( $this->active_values() as $label => $data ) {
			$this->assertFalse(
				Gregius_Data_Settings_Manager::is_config_inactive( array( 'is_active' => $data[0] ) ),
				$label
			);
		}
	}

	/**
	 * An absent is_active key is a legacy connection — active, not inactive.
	 */
	public function test_is_config_inactive_absent_key_is_active() {
		$this->assertFalse(
			Gregius_Data_Settings_Manager::is_config_inactive( array( 'type' => 'postgresql' ) )
		);
	}

	/**
	 * A non-array config (e.g. null from a missing connection) is not inactive.
	 */
	public function test_is_config_inactive_non_array_is_not_inactive() {
		$this->assertFalse( Gregius_Data_Settings_Manager::is_config_inactive( null ) );
		$this->assertFalse( Gregius_Data_Settings_Manager::is_config_inactive( 'nope' ) );
	}
}
