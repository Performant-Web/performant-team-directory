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
}
