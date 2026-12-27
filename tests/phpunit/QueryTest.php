<?php
/**
 * The published-member query.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Query;
use WP_UnitTestCase;

/**
 * Covers src/Query.php.
 */
class QueryTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
		register_taxonomy_for_object_type( 'perfteam_dept', 'perfteam_member' );
	}

	private function member( string $title, array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'perfteam_member',
					'post_status' => 'publish',
					'post_title'  => $title,
				),
				$args
			)
		);
	}

	private function titles( array $result ): array {
		return wp_list_pluck( $result['posts'], 'post_title' );
	}

	public function test_manual_and_name_order() {
		$this->member( 'B', array( 'menu_order' => 2 ) );
		$this->member( 'C', array( 'menu_order' => 1 ) );
		$this->member( 'A', array( 'menu_order' => 1 ) );
		$this->assertSame( array( 'A', 'C', 'B' ), $this->titles( Query::members( array( 'orderBy' => 'manual' ) ) ) );
		$this->assertSame( array( 'A', 'B', 'C' ), $this->titles( Query::members( array( 'orderBy' => 'name' ) ) ) );
	}

	public function test_hidden_members_are_never_returned() {
		$this->member( 'Shown' );
		$this->member( 'Draft', array( 'post_status' => 'draft' ) );
		$this->member( 'Pending', array( 'post_status' => 'pending' ) );
		$this->member( 'Private', array( 'post_status' => 'private' ) );
		$tomorrow = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$this->member(
			'Future',
			array(
				'post_status' => 'future',
				'post_date'   => $tomorrow,
			)
		);
		$this->member( 'Secret', array( 'post_password' => 'x' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array( 'Shown' ), $this->titles( Query::members() ) );

		add_filter(
			'perfteam_query_args',
			static function ( $args ) {
				$args['post_status']   = 'any';
				$args['has_password']  = null;
				$args['post_password'] = 'x';
				return $args;
			}
		);
		$this->assertSame( array( 'Shown' ), $this->titles( Query::members() ) );
	}

	public function test_cap_and_cut() {
		for ( $i = 0; $i < 101; $i++ ) {
			$this->member( sprintf( 'M%03d', $i ) );
		}
		$result = Query::members( array( 'orderBy' => 'name' ) );
		$this->assertCount( 100, $result['posts'] );
		$this->assertTrue( $result['cut'] );
		$this->assertSame( 'M099', $result['posts'][99]->post_title );

		add_filter( 'perfteam_max_members', static fn() => 600 );
		$this->assertCount( 101, Query::members()['posts'] );
		$this->assertFalse( Query::members()['cut'] );
		remove_all_filters( 'perfteam_max_members' );

		add_filter( 'perfteam_max_members', static fn() => 0 );
		$result = Query::members();
		$this->assertCount( 1, $result['posts'] );
		$this->assertTrue( $result['cut'] );
	}

	public function test_department_filter_and_no_duplicates() {
		$a = $this->member( 'A' );
		$b = $this->member( 'B' );
		wp_set_object_terms( $a, array( 'sales', 'ops' ), 'perfteam_dept' );
		wp_set_object_terms( $b, array( 'ops' ), 'perfteam_dept' );

		$this->assertSame( array( 'A' ), $this->titles( Query::members( array( 'department' => 'sales' ) ) ) );
		$this->assertCount( 2, Query::members( array( 'department' => '' ) )['posts'] );
		$this->assertSame( array(), Query::members( array( 'department' => 'nope' ) )['posts'] );
	}

	public function test_departments_with_members() {
		$a = $this->member( 'A' );
		$d = $this->member( 'D', array( 'post_status' => 'draft' ) );
		$p = $this->member( 'P', array( 'post_password' => 'x' ) );
		wp_set_object_terms( $a, array( 'Zed', '0' ), 'perfteam_dept' );
		wp_set_object_terms( $d, array( 'Drafty', 'Zed' ), 'perfteam_dept' );
		wp_set_object_terms( $p, array( 'Locked' ), 'perfteam_dept' );

		$terms = Query::departments_with_members();
		$this->assertSame( array( '0', 'Zed' ), wp_list_pluck( $terms, 'name' ) );
		$this->assertSame( array( 1, 1 ), wp_list_pluck( $terms, 'count' ) );
	}

	public function test_random_order_varies_and_keeps_every_member_once() {
		$ids = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$ids[] = $this->member( "R$i" );
		}
		$orders = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$got = array_map( 'intval', wp_list_pluck( Query::members( array( 'orderBy' => 'random' ) )['posts'], 'ID' ) );
			$this->assertCount( 10, $got );
			$sorted = $got;
			sort( $sorted );
			$this->assertSame( $ids, $sorted );
			$orders[ implode( ',', $got ) ] = true;
		}
		$this->assertGreaterThanOrEqual( 2, count( $orders ) );
	}

	public function test_random_order_with_department_one_and_none() {
		$this->assertSame( array(), Query::members( array( 'orderBy' => 'random' ) )['posts'] );
		$a = $this->member( 'A' );
		$this->assertSame( array( 'A' ), $this->titles( Query::members( array( 'orderBy' => 'random' ) ) ) );
		$b = $this->member( 'B' );
		wp_set_object_terms( $b, 'sales', 'perfteam_dept' );
		$args = array(
			'orderBy'    => 'random',
			'department' => 'sales',
		);
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( array( 'B' ), $this->titles( Query::members( $args ) ) );
		}
		$this->assertNotSame( $a, $b );
	}

	public function test_random_order_draws_from_every_member_not_the_first_cap() {
		for ( $i = 1; $i <= 120; $i++ ) {
			$this->member( "M$i", array( 'menu_order' => $i ) );
		}
		$late = false;
		for ( $i = 0; $i < 20; $i++ ) {
			$posts = Query::members( array( 'orderBy' => 'random' ) )['posts'];
			$this->assertCount( 100, $posts );
			foreach ( $posts as $post ) {
				if ( $post->menu_order > 100 ) {
					$late = true;
				}
			}
		}
		$this->assertTrue( $late );
	}

	public function test_query_budget() {
		global $wpdb;
		$dept = self::factory()->term->create( array( 'taxonomy' => 'perfteam_dept' ) );
		for ( $i = 0; $i < 100; $i++ ) {
			$id    = $this->member( "M$i" );
			$thumb = self::factory()->attachment->create_object( "p$i.jpg", $id, array( 'post_mime_type' => 'image/jpeg' ) );
			set_post_thumbnail( $id, $thumb );
			wp_set_object_terms( $id, array( $dept ), 'perfteam_dept' );
		}
		wp_cache_flush();

		wp_load_alloptions();
		$before = $wpdb->num_queries;
		foreach ( Query::members()['posts'] as $post ) {
			get_post_meta( $post->ID );
			get_the_terms( $post, 'perfteam_dept' );
			get_post_thumbnail_id( $post );
			get_post( get_post_thumbnail_id( $post ) );
			get_post_meta( get_post_thumbnail_id( $post ) );
		}
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
	}
}
