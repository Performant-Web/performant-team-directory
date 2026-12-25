<?php
/**
 * The department filter.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Filter;
use Performant\TeamDirectory\Query;
use WP_UnitTestCase;

/**
 * Covers src/Filter.php.
 */
class FilterTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
		register_taxonomy_for_object_type( 'perfteam_dept', 'perfteam_member' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function member( string $dept ): void {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'perfteam_member',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $id, array( $dept ), 'perfteam_dept' );
	}

	private function three(): void {
		foreach ( array( 'Sales', 'Ops', 'Dev' ) as $d ) {
			$this->member( $d );
		}
		$this->member( 'Sales' );
	}

	public function test_nav_lists_all_and_departments() {
		$this->three();
		$html = Filter::nav( '' );
		$this->assertSame( 4, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'aria-label="Filter by department"', $html );
		$this->assertStringContainsString( 'All (4)', $html );
		$this->assertStringContainsString( 'Sales (2)', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*[?&](?:\#038;|amp;)?perfteam_dept=sales">Sales \(2\)</a>#', $html );
		$this->assertSame( 3, substr_count( $html, 'perfteam_dept=' ) );
		$this->assertStringContainsString( 'aria-current="page">All', $html );
		$this->assertStringNotContainsString( 'perfteam_dept=sales&', $html );
	}

	public function test_current_department_is_a_span() {
		$this->three();
		$_GET['perfteam_dept'] = 'sales';
		$this->assertSame( 'sales', Filter::current() );
		$html = Filter::nav( 'sales' );
		$this->assertStringContainsString( '<span aria-current="page">Sales (2)</span>', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*">All \(4\)</a>#', $html );
	}

	public function test_bad_values_give_all() {
		$this->three();
		foreach ( array( 'nope', array( 'a' ), '' ) as $value ) {
			$_GET['perfteam_dept'] = $value;
			$this->assertSame( '', Filter::current() );
		}
	}

	public function test_rename_keeps_slug() {
		$this->three();
		$term = get_term_by( 'slug', 'ops', 'perfteam_dept' );
		wp_update_term( $term->term_id, 'perfteam_dept', array( 'name' => 'Operations' ) );
		$html = Filter::nav( '' );
		$this->assertStringContainsString( 'Operations (1)', $html );
		$this->assertStringContainsString( 'perfteam_dept=ops"', $html );
	}

	public function test_no_departments_prints_nothing() {
		$this->assertSame( '', Filter::nav( '' ) );
	}

	/**
	 * SPEC §12: a department named `0` must filter like any other (a falsy check would drop it).
	 */
	public function test_department_named_zero_filters_and_marks_current() {
		$zero = wp_insert_term( '0', 'perfteam_dept' );
		$this->assertIsArray( $zero );
		$zero_id = (int) $zero['term_id'];

		$zero_member = self::factory()->post->create(
			array(
				'post_type'   => 'perfteam_member',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $zero_member, array( $zero_id ), 'perfteam_dept' );
		$this->member( 'Sales' );

		$_GET['perfteam_dept'] = '0';
		$this->assertSame( '0', Filter::current() );
		$html = Filter::nav( '0' );
		$this->assertStringContainsString( '<span aria-current="page">0 (1)</span>', $html );
		$result = Query::members(
			array(
				'department' => '0',
				'orderBy'    => 'name',
			)
		);
		$this->assertCount( 1, $result['posts'] );
		$this->assertSame( $zero_member, (int) $result['posts'][0]->ID );
	}

	public function test_nav_adds_at_most_one_query() {
		global $wpdb;
		$this->three();
		wp_cache_flush();
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		Query::departments_with_members();
		$base = $wpdb->num_queries - $before;
		wp_cache_flush();
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		Filter::nav( '' );
		$this->assertLessThanOrEqual( $base + 1, $wpdb->num_queries - $before );
	}
}
