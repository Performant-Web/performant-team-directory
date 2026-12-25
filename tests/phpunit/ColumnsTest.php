<?php
/**
 * The member list screen: photo, role and order columns.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Admin\Columns;
use Performant\TeamDirectory\Fields;
use WP_Query;
use WP_UnitTestCase;

/**
 * Covers src/Admin/Columns.php.
 */
class ColumnsTest extends WP_UnitTestCase {

	private function member( array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'perfteam_member',
					'post_status' => 'publish',
				),
				$args
			)
		);
	}

	private function photo_for( int $member_id ): int {
		$attachment = self::factory()->attachment->create_object(
			'photo.jpg',
			$member_id,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);
		set_post_thumbnail( $member_id, $attachment );
		return $attachment;
	}

	private function cell( string $column, int $member_id ): string {
		ob_start();
		do_action( 'manage_perfteam_member_posts_custom_column', $column, $member_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return (string) ob_get_clean();
	}

	public function test_columns_are_in_the_agreed_order() {
		$columns = apply_filters(
			'manage_perfteam_member_posts_columns', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			array(
				'cb'                     => '<input type="checkbox" />',
				'title'                  => 'Title',
				'taxonomy-perfteam_dept' => 'Departments',
				'date'                   => 'Date',
			)
		);

		$this->assertSame(
			array( 'cb', Columns::PHOTO, 'title', Columns::ROLE, 'taxonomy-perfteam_dept', Columns::ORDER, 'date' ),
			array_keys( $columns )
		);
	}

	public function test_role_cell_is_escaped() {
		$id = $this->member();
		update_post_meta( $id, Fields::ROLE, '<b>x</b>' );

		$cell = $this->cell( Columns::ROLE, $id );

		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $cell );
		$this->assertStringNotContainsString( '<b>', $cell );
	}

	public function test_member_without_photo_prints_no_img() {
		$id = $this->member();

		$this->assertStringNotContainsString( '<img', $this->cell( Columns::PHOTO, $id ) );
	}

	public function test_photo_cell_has_thumbnail_with_empty_alt() {
		$id = $this->member();
		$this->photo_for( $id );

		$cell = $this->cell( Columns::PHOTO, $id );

		$this->assertStringContainsString( '<img', $cell );
		$this->assertStringContainsString( 'alt=""', $cell );
	}

	public function test_order_cell_shows_menu_order() {
		$id = $this->member( array( 'menu_order' => 7 ) );

		$this->assertSame( '7', $this->cell( Columns::ORDER, $id ) );
	}

	public function test_order_column_sorts_by_menu_order() {
		$sortable = apply_filters( 'manage_edit-perfteam_member_sortable_columns', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.NamingConventions.ValidHookName.UseUnderscores

		$this->assertSame( array( 'menu_order', false ), $sortable[ Columns::ORDER ] );
	}

	public function test_rendering_twenty_rows_adds_no_queries() {
		global $wpdb;

		for ( $i = 0; $i < 20; $i++ ) {
			$id = $this->member( array( 'menu_order' => $i ) );
			update_post_meta( $id, Fields::ROLE, 'Role ' . $i );
			$this->photo_for( $id );
		}
		// The list screen's own query: it primes the post, meta and thumbnail caches.
		$query = new WP_Query(
			array(
				'post_type'      => 'perfteam_member',
				'posts_per_page' => 20,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			)
		);
		$this->assertCount( 20, $query->posts );

		$before = $wpdb->num_queries;
		foreach ( $query->posts as $post ) {
			$this->cell( Columns::PHOTO, $post->ID );
			$this->cell( Columns::ROLE, $post->ID );
			$this->cell( Columns::ORDER, $post->ID );
		}

		$this->assertSame( 0, $wpdb->num_queries - $before );
	}
}
