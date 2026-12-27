<?php
/**
 * The Team Directory block.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Render\Block;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Covers src/Render/Block.php.
 */
class BlockTest extends WP_UnitTestCase {

	public function tear_down() {
		unset( $_GET['perfteam_dept'] );
		remove_all_filters( 'perfteam_max_members' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function members( int $n, string $dept = '' ): void {
		for ( $i = 1; $i <= $n; $i++ ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'perfteam_member',
					'post_status' => 'publish',
					'post_title'  => sprintf( 'Member %03d', $i ),
				)
			);
			if ( '' !== $dept ) {
				wp_set_object_terms( $id, $dept, 'perfteam_dept' );
			}
		}
	}

	/**
	 * The block as a visitor's page prints it, through the registered render callback.
	 *
	 * @param array<string,mixed> $attrs Saved attributes.
	 */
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

	/**
	 * The block as the editor's server-side preview prints it.
	 *
	 * @param array<string,mixed> $attrs Saved attributes.
	 */
	private function editor_block( array $attrs = array() ): string {
		return Block::render_for( $attrs, true );
	}

	public function test_link_to_page() {
		$this->members( 3 );
		update_option( 'perfteam_single_pages', true );
		$html = $this->block( array( 'linkToPage' => true ) );
		$this->assertSame( 3, preg_match_all( '/<h3 [^>]*>(<a [^>]*>[^<]*<\/a>)<\/h3>/', $html, $m ) );
		$posts = get_posts(
			array(
				'post_type'   => 'perfteam_member',
				'numberposts' => -1,
			)
		);
		foreach ( $posts as $post ) {
			$this->assertStringContainsString( '<a class="perfteam__link" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( $post->post_title ) . '</a>', $html );
		}
		update_option( 'perfteam_single_pages', false );
		$this->assertDoesNotMatchRegularExpression( '/<h3[^>]*><a /', $this->block( array( 'linkToPage' => true ) ) );
		update_option( 'perfteam_single_pages', true );
		$this->assertDoesNotMatchRegularExpression( '/<h3[^>]*><a /', $this->block( array( 'linkToPage' => false ) ) );
		$this->assertDoesNotMatchRegularExpression( '/<h3[^>]*><a /', $this->block( array( 'linkToPage' => 'yes' ) ) );
		delete_option( 'perfteam_single_pages' );
	}

	public function test_three_members_one_ul_three_li_three_h3() {
		$this->members( 3 );
		$html = $this->block();
		$this->assertSame( 1, preg_match_all( '/<ul class="perfteam perfteam--grid"/', $html ) );
		$this->assertSame( 3, preg_match_all( '/<li class="perfteam__member"/', $html ) );
		$this->assertSame( 3, preg_match_all( '/<h3 /', $html ) );
		$this->assertStringContainsString( '--perfteam-columns:3', $html );
	}

	public function test_list_has_no_columns_style() {
		$this->members( 2 );
		$html = $this->block( array( 'layout' => 'list' ) );
		$this->assertStringContainsString( 'perfteam--list', $html );
		$this->assertStringNotContainsString( '--perfteam-columns', $html );
	}

	public function test_bad_columns_fall_back_to_three() {
		$this->members( 1 );
		foreach ( array( 6, 0 ) as $bad ) {
			$this->assertStringContainsString( '--perfteam-columns:3', $this->block( array( 'columns' => $bad ) ) );
		}
		$this->assertStringContainsString( '--perfteam-columns:5', $this->block( array( 'columns' => 5 ) ) );
	}

	public function test_unknown_department() {
		$this->members( 2 );
		$this->assertSame( '', Block::render_for( array( 'department' => 'nope' ), false ) );
		$this->assertStringContainsString( 'No department by that name', $this->editor_block( array( 'department' => 'nope' ) ) );
	}

	public function test_no_members() {
		$this->assertSame( '', Block::render_for( array(), false ) );
		$html = $this->editor_block();
		$this->assertStringContainsString( 'No team members yet', $html );
		$this->assertStringContainsString( 'post-new.php?post_type=perfteam_member', $html );
	}

	public function test_empty_states_print_nothing_on_a_normal_request() {
		$this->assertSame( '', $this->block( array( 'department' => 'nope' ) ) );
		$this->assertSame( '', $this->block() );
	}

	public function test_cut_note_for_administrator_only() {
		$this->members( 120 );
		$this->assertSame( 100, preg_match_all( '/<li class="perfteam__member"/', $this->block() ) );
		$this->assertStringNotContainsString( 'perfteam_max_members', $this->block() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$html = $this->block();
		$this->assertStringContainsString( 'Showing the first 100 team members', $html );
		$this->assertStringContainsString( 'perfteam_max_members', $html );
	}

	public function test_random_order_keeps_the_department_filter() {
		$this->members( 2, 'Sales' );
		$this->members( 3, 'Dev' );
		$_GET['perfteam_dept'] = 'sales';
		$html                  = $this->block(
			array(
				'orderBy'    => 'random',
				'showFilter' => true,
			)
		);
		$this->assertSame( 2, preg_match_all( '/<li class="perfteam__member"/', $html ) );
	}

	public function test_unknown_order_by_renders_as_manual() {
		$this->members( 4 );
		$errors  = array();
		$handler = static function ( $no, $str ) use ( &$errors ) {
			$errors[] = $str;
			return true;
		};
		set_error_handler( $handler ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Catches notices in the test.
		$shuffled = $this->block( array( 'orderBy' => 'shuffle' ) );
		restore_error_handler();
		$this->assertSame( array(), $errors );
		$this->assertSame( $this->block( array( 'orderBy' => 'manual' ) ), $shuffled );
	}

	public function test_random_with_no_members_is_the_empty_state() {
		$this->assertSame( '', Block::render_for( array( 'orderBy' => 'random' ), false ) );
		$this->assertStringContainsString( 'No team members yet', Block::render_for( array( 'orderBy' => 'random' ), true ) );
	}

	public function test_block_twice() {
		$this->members( 2 );
		$this->assertSame( 2, substr_count( $this->block() . $this->block(), '<ul class="perfteam ' ) );
	}

	public function test_filter_applies_only_when_shown() {
		$this->members( 2, 'Sales' );
		$this->members( 3, 'Dev' );
		$_GET['perfteam_dept'] = 'sales';
		$on                    = $this->block( array( 'showFilter' => true ) );
		$this->assertSame( 2, preg_match_all( '/<li class="perfteam__member"/', $on ) );
		$this->assertStringContainsString( 'perfteam-filter', $on );
		$off = $this->block();
		$this->assertSame( 5, preg_match_all( '/<li class="perfteam__member"/', $off ) );
		$this->assertStringNotContainsString( 'perfteam-filter', $off );
		$_GET['perfteam_dept'] = 'nope';
		$this->assertSame( 5, preg_match_all( '/<li class="perfteam__member"/', $this->block( array( 'showFilter' => true ) ) ) );
	}

	public function test_only_first_image_may_skip_lazy() {
		$this->members( 20 );
		$ids = get_posts(
			array(
				'post_type'   => 'perfteam_member',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$file = get_temp_dir() . 'perfteam-b-' . $id . '.jpg';
			imagejpeg( imagecreatetruecolor( 800, 800 ), $file );
			set_post_thumbnail( $id, self::factory()->attachment->create_upload_object( $file ) );
		}
		$html = $this->block();
		preg_match_all( '/<img [^>]*>/', $html, $m );
		$this->assertCount( 20, $m[0] );
		$eager = array_filter( $m[0], static fn( $tag ) => false === strpos( $tag, 'loading="lazy"' ) );
		$this->assertLessThanOrEqual( 1, count( $eager ) );
	}

	public function test_only_an_editor_script_is_registered() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'performant/team-directory' );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertEmpty( $type->view_script_handles );
		$this->assertEmpty( $type->script_handles );
		$deps = wp_scripts()->registered[ $type->editor_script_handles[0] ]->deps;
		$this->assertContains( 'wp-server-side-render', $deps );
		$this->assertContains( 'wp-block-editor', $deps );
	}
}
