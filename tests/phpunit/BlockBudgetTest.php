<?php
/**
 * The block's query budget (SPEC §10).
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use WP_UnitTestCase;

/**
 * Covers the budget of src/Render/Block.php.
 */
class BlockBudgetTest extends WP_UnitTestCase {

	/**
	 * Queries of the last render.
	 *
	 * @var string[]
	 */
	private array $log = array();

	public function tear_down() {
		unset( $_GET['perfteam_dept'] );
		parent::tear_down();
	}

	private function block( array $attrs = array() ): string {
		return render_block(
			array(
				'blockName'    => 'performant/team-directory',
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	private function queries( array $attrs ): int {
		wp_cache_flush();
		// Warm what every request loads anyway, so only the block's own queries count.
		wp_load_alloptions();
		get_option( 'permalink_structure' );
		wp_salt( 'nonce' );
		wp_salt( 'auth' );
		global $wpdb;
		$wpdb->save_queries = true;
		$before             = count( (array) $wpdb->queries );
		$this->block( $attrs );
		$this->log = array_map( static fn( $q ) => substr( $q[0], 0, 160 ), array_slice( (array) $wpdb->queries, $before ) );
		return count( $this->log );
	}

	public function test_hundred_members_within_budget() {
		foreach ( array( 'Sales', 'Dev' ) as $dept ) {
			wp_insert_term( $dept, 'perfteam_dept' );
		}
		for ( $i = 1; $i <= 100; $i++ ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'perfteam_member',
					'post_status' => 'publish',
					'post_title'  => sprintf( 'Member %03d', $i ),
				)
			);
			wp_set_object_terms( $id, 0 === $i % 2 ? 'Sales' : 'Dev', 'perfteam_dept' );
			$file = get_temp_dir() . 'perfteam-bb-' . $i . '.jpg';
			imagejpeg( imagecreatetruecolor( 600, 600 ), $file );
			set_post_thumbnail( $id, self::factory()->attachment->create_upload_object( $file ) );
		}

		$plain = $this->queries( array() );
		$this->assertLessThanOrEqual( 6, $plain, "Unfiltered render used $plain queries:\n" . implode( "\n", $this->log ) );

		$random = $this->queries( array( 'orderBy' => 'random' ) );
		$this->assertLessThanOrEqual( $plain, $random, "Random render used $random queries:\n" . implode( "\n", $this->log ) );

		update_option( 'perfteam_single_pages', true );
		$linked = $this->queries( array( 'linkToPage' => true ) );
		delete_option( 'perfteam_single_pages' );
		$this->assertLessThanOrEqual( $plain, $linked, "Linked render used $linked queries:\n" . implode( "\n", $this->log ) );

		$_GET['perfteam_dept'] = 'sales';
		$filtered              = $this->queries( array( 'showFilter' => true ) );
		$this->assertLessThanOrEqual( $plain, $filtered, "Filtered render used $filtered queries:\n" . implode( "\n", $this->log ) );
	}

	public function test_page_without_block_enqueues_nothing_of_ours() {
		$this->go_to( home_url( '/' ) );
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		$this->assertFalse( wp_style_is( 'performant-team-directory-style', 'enqueued' ) );
		foreach ( array_merge( wp_styles()->queue, wp_scripts()->queue ) as $handle ) {
			$this->assertStringNotContainsString( 'perfteam', $handle );
			$this->assertStringNotContainsString( 'team-directory', $handle );
		}
	}
}
