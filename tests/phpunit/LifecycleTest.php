<?php
/**
 * Lifecycle: version stamp, upgrade and deactivation.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers activation, maybe_upgrade() and deactivation.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function test_activation_stamps_the_version_autoloaded() {
		delete_option( 'perfteam_db_version' );
		Lifecycle::activate();
		$this->assertSame( PERFTEAM_VERSION, get_option( 'perfteam_db_version' ) );
		$autoload = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", 'perfteam_db_version' ) );
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto-on', 'auto' ) );
	}

	public function test_maybe_upgrade_sets_a_missing_version() {
		delete_option( 'perfteam_db_version' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( PERFTEAM_VERSION, get_option( 'perfteam_db_version' ) );
	}

	public function test_maybe_upgrade_raises_an_older_version() {
		update_option( 'perfteam_db_version', '0.0.1' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( PERFTEAM_VERSION, get_option( 'perfteam_db_version' ) );
	}

	public function test_maybe_upgrade_adds_no_queries_when_current() {
		Lifecycle::maybe_upgrade();
		$before = get_num_queries();
		Lifecycle::maybe_upgrade();
		$this->assertSame( $before, get_num_queries() );
	}

	public function test_deactivation_leaves_every_option() {
		update_option( 'perfteam_delete_data', true );
		Lifecycle::activate();
		Lifecycle::deactivate();
		$this->assertSame( PERFTEAM_VERSION, get_option( 'perfteam_db_version' ) );
		$this->assertTrue( (bool) get_option( 'perfteam_delete_data' ) );
	}

	public function test_upgrade_from_0_1_0_adds_the_option_off_and_keeps_rewrite_rules() {
		delete_option( 'perfteam_single_pages' );
		update_option( 'perfteam_db_version', '0.1.0' );
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		Lifecycle::maybe_upgrade();
		$this->assertSame( '0.2.0', get_option( 'perfteam_db_version' ) );
		$this->assertFalse( (bool) get_option( 'perfteam_single_pages' ) );
		$this->assertSame( array( 'x' => 'y' ), get_option( 'rewrite_rules' ) );
		$before = get_num_queries();
		Lifecycle::maybe_upgrade();
		$this->assertSame( $before, get_num_queries() );
	}

	public function test_deactivate_empties_rewrite_rules_only_when_member_pages_are_on() {
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		update_option( 'perfteam_single_pages', false );
		Lifecycle::deactivate();
		$this->assertSame( array( 'x' => 'y' ), get_option( 'rewrite_rules' ) );

		update_option( 'perfteam_single_pages', true );
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		Lifecycle::deactivate();
		$this->assertFalse( get_option( 'rewrite_rules' ) );
	}
}
