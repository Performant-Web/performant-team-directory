<?php
/**
 * Team Members → Settings: F7's checkbox and the privacy-policy text.
 *
 * @package Performant\TeamDirectory
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Tests look at the options table directly.

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Admin\Settings;
use WP_UnitTestCase;

/**
 * Covers src/Admin/Settings.php.
 */
class SettingsTest extends WP_UnitTestCase {

	private const PARENT = 'edit.php?post_type=perfteam_member';

	public function set_up() {
		parent::set_up();
		set_current_screen( 'dashboard' );
		// Plugin::boot() ran before the test screen existed, so hook in as the admin would.
		Settings::init();
		Settings::register();
		delete_option( Settings::OPTION );
	}

	public function tear_down() {
		global $submenu, $_registered_pages;
		unset( $submenu[ self::PARENT ] );
		$_registered_pages = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		unregister_setting( Settings::GROUP, Settings::OPTION );
		remove_all_filters( 'perfteam_capability' );
		set_current_screen( 'front' );
		// A failed assertion can leave a test on another site; put the request back on the main site.
		if ( is_multisite() ) {
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
		}
		parent::tear_down();
	}

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * What options.php does with the form: check the group's capability, then update each option
	 * with the posted value, null when the box was unticked.
	 *
	 * @param mixed $posted The posted value.
	 */
	private function save( $posted ): bool {
		$capability = apply_filters( 'option_page_capability_' . Settings::GROUP, 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		if ( ! current_user_can( $capability ) ) {
			return false;
		}
		update_option( Settings::OPTION, $posted );
		return true;
	}

	private function autoload_column(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) );
	}

	public function test_ticked_box_stores_true_without_autoload() {
		$this->log_in( 'administrator' );

		$this->assertTrue( $this->save( '1' ) );

		$this->assertTrue( (bool) get_option( Settings::OPTION ) );
		$this->assertContains( $this->autoload_column(), array( 'no', 'off' ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( Settings::OPTION, wp_load_alloptions() );
	}

	public function test_unticked_box_stores_false_without_autoload() {
		$this->log_in( 'administrator' );
		$this->save( '1' );

		$this->assertTrue( $this->save( null ) );

		$this->assertFalse( (bool) get_option( Settings::OPTION ) );
		$this->assertContains( $this->autoload_column(), array( 'no', 'off' ) );
	}

	public function test_first_save_unticked_creates_the_option_without_autoload() {
		$this->log_in( 'administrator' );

		$this->save( null );

		$this->assertFalse( (bool) get_option( Settings::OPTION ) );
		$this->assertContains( $this->autoload_column(), array( 'no', 'off' ) );
	}

	public function test_editor_is_refused_the_screen_and_the_save() {
		global $submenu;
		$this->log_in( 'editor' );

		Settings::menu();

		$this->assertFalse( current_user_can( Settings::capability() ) );
		$this->assertEmpty( wp_list_filter( $submenu[ self::PARENT ] ?? array(), array( 2 => Settings::SLUG ) ) );
		$this->assertFalse( $this->save( '1' ) );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_capability_filter_lets_an_editor_in() {
		$this->log_in( 'editor' );
		add_filter( 'perfteam_capability', static fn() => 'edit_posts' );

		$this->assertTrue( current_user_can( Settings::capability() ) );
		$this->assertTrue( $this->save( '1' ) );
		$this->assertTrue( (bool) get_option( Settings::OPTION ) );
	}

	public function test_submenu_is_under_the_post_type_and_nowhere_else() {
		global $submenu;
		$this->log_in( 'administrator' );

		Settings::menu();

		$parents = array();
		foreach ( (array) $submenu as $parent => $items ) {
			foreach ( $items as $item ) {
				if ( Settings::SLUG === $item[2] ) {
					$parents[] = $parent;
					$this->assertSame( 'Settings', $item[0] );
				}
			}
		}
		$this->assertSame( array( self::PARENT ), $parents );
	}

	public function test_screen_reads_at_most_one_option() {
		global $wpdb;
		$this->log_in( 'administrator' );
		$this->save( '1' );
		wp_cache_delete( Settings::OPTION, 'options' );

		$before = $wpdb->num_queries;
		ob_start();
		Settings::render();
		$html = (string) ob_get_clean();

		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'When the plugin is deleted, also delete the team members, departments and settings', $html );
		$this->assertStringContainsString( 'Photos stay in the Media Library.', $html );
		$this->assertMatchesRegularExpression( '/<input type="checkbox" id="perfteam_delete_data" name="perfteam_delete_data" value="1"\s+checked=/', $html );
	}

	public function test_box_is_unticked_by_default() {
		$this->log_in( 'administrator' );

		ob_start();
		Settings::field();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'checked', $html );
	}

	public function test_privacy_text_is_suggested_under_the_plugin_name() {
		if ( ! class_exists( 'WP_Privacy_Policy_Content' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		}
		$property = perfteam_accessible( new \ReflectionProperty( 'WP_Privacy_Policy_Content', 'policy_content' ) );
		$property->setValue( null, array() );

		// WordPress accepts the text only during admin_init, which is where init() hooks it.
		global $wp_current_filter;
		$wp_current_filter[] = 'admin_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Settings::privacy_text();
		array_pop( $wp_current_filter );

		$content = $property->getValue();
		$this->assertCount( 1, $content );
		$this->assertSame( 'Performant Team Directory', $content[0]['plugin_name'] );
		$this->assertStringContainsString( Settings::privacy_policy(), $content[0]['policy_text'] );
		$this->assertStringContainsString( 'collects nothing from visitors: no cookies, no forms, no counters.', $content[0]['policy_text'] );
	}

	public function test_member_page_field_renders_and_saves_autoloaded() {
		$this->log_in( 'administrator' );
		delete_option( Settings::SINGLE );
		ob_start();
		Settings::single_field();
		$this->assertStringContainsString( 'Give each member a page of their own', (string) ob_get_clean() );

		update_option( Settings::SINGLE, true );
		$this->assertTrue( (bool) get_option( Settings::SINGLE ) );
		$this->assertArrayHasKey( Settings::SINGLE, wp_load_alloptions( true ) );
	}

	public function test_changing_the_member_page_setting_empties_rewrite_rules_once() {
		delete_option( Settings::SINGLE );
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		update_option( Settings::SINGLE, true );
		$this->assertFalse( get_option( 'rewrite_rules' ) );

		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		update_option( Settings::SINGLE, true );
		$this->assertSame( array( 'x' => 'y' ), get_option( 'rewrite_rules' ) );
	}

	public function test_first_save_off_leaves_rewrite_rules_alone() {
		delete_option( Settings::SINGLE );
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		update_option( Settings::SINGLE, false );
		$this->assertSame( array( 'x' => 'y' ), get_option( 'rewrite_rules' ) );
	}

	/**
	 * The capability options.php checks before saving the group (wp-admin/options.php).
	 */
	private function options_page_capability(): string {
		return (string) apply_filters( 'option_page_capability_' . Settings::GROUP, 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	public function test_options_page_capability_is_wired_to_the_plugin_filter() {
		$this->assertNotFalse( has_filter( 'option_page_capability_' . Settings::GROUP, array( Settings::class, 'capability' ) ) );
	}

	public function test_options_page_needs_manage_options_by_default() {
		$this->assertSame( 'manage_options', $this->options_page_capability() );

		$this->log_in( 'editor' );
		$this->assertFalse( current_user_can( $this->options_page_capability() ) );
	}

	public function test_lowered_capability_lets_options_php_save_for_an_editor() {
		add_filter( 'perfteam_capability', static fn() => 'edit_posts' );
		$this->log_in( 'editor' );

		$this->assertSame( 'edit_posts', $this->options_page_capability() );
		$this->assertTrue( current_user_can( $this->options_page_capability() ) );
	}

	public function test_raised_capability_is_enforced_by_options_php() {
		add_filter( 'perfteam_capability', static fn() => 'perfteam_test_only' );
		$this->log_in( 'administrator' );

		$this->assertSame( 'perfteam_test_only', $this->options_page_capability() );
		$this->assertFalse( current_user_can( $this->options_page_capability() ) );
	}

	public function test_member_page_option_is_saved_by_the_same_group() {
		$registered = get_registered_settings();

		$this->assertArrayHasKey( Settings::SINGLE, $registered );
		$this->assertSame( Settings::GROUP, $registered[ Settings::SINGLE ]['group'] );
	}

	/**
	 * F11 on multisite: the setting and the rewrite rules are per site. Saving on site one leaves site two alone.
	 */
	public function test_multisite_setting_and_rewrite_rules_are_per_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$one = self::factory()->blog->create();
		$two = self::factory()->blog->create();

		switch_to_blog( $two );
		update_option( 'rewrite_rules', array( 'sentinel' => 'two' ) );
		restore_current_blog();

		// Seed site one's own rules so the test shows they are emptied, not merely left alone.
		switch_to_blog( $one );
		update_option( 'rewrite_rules', array( 'sentinel' => 'one' ) );
		update_option( Settings::SINGLE, true );
		$this->assertFalse( get_option( 'rewrite_rules' ) );
		restore_current_blog();

		switch_to_blog( $two );
		$this->assertFalse( get_option( Settings::SINGLE, false ) );
		$this->assertSame( array( 'sentinel' => 'two' ), get_option( 'rewrite_rules' ) );
		restore_current_blog();

		switch_to_blog( $one );
		$this->assertTrue( (bool) get_option( Settings::SINGLE, false ) );
		restore_current_blog();
	}
}
