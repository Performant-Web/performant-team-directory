<?php
/**
 * The member post type, the department taxonomy and the visitor REST output.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers src/PostType.php.
 */
class PostTypeTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
	}

	private function member( array $args = array() ): int {
		$defaults = array(
			'post_type'   => 'perfteam_member',
			'post_status' => 'publish',
		);
		return self::factory()->post->create( array_merge( $defaults, $args ) );
	}

	/**
	 * The items a logged-out visitor gets.
	 *
	 * @return array[]
	 */
	private function visitor_items(): array {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/perfteam_member' ) );
		$this->assertSame( 200, $response->get_status() );
		$items = rest_get_server()->response_to_data( $response, false );
		return array_map(
			static function ( array $item ): array {
				unset( $item['_links'] );
				return $item;
			},
			$items
		);
	}

	public function test_post_type_args() {
		$type = get_post_type_object( 'perfteam_member' );
		$this->assertNotNull( $type );
		$this->assertFalse( $type->public );
		$this->assertTrue( $type->show_ui );
		$this->assertTrue( $type->show_in_rest );
		$this->assertFalse( $type->publicly_queryable );
		$this->assertFalse( $type->has_archive );
		$this->assertFalse( $type->rewrite );
		$this->assertTrue( $type->exclude_from_search );
		$this->assertFalse( is_post_type_viewable( 'perfteam_member' ) );
		foreach ( array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ) as $feature ) {
			$this->assertTrue( post_type_supports( 'perfteam_member', $feature ) );
		}
		$this->assertSame( 'No members found', $type->labels->not_found );
	}

	public function test_no_admin_bar_item() {
		// SPEC §9: no admin-bar item. The "+ New" node is core's, made from show_in_admin_bar.
		$this->assertFalse( get_post_type_object( 'perfteam_member' )->show_in_admin_bar );
	}

	public function test_member_screen_keeps_the_block_editor() {
		// SPEC §15 Q3: core uses the block editor only for a show_in_rest post type, and the long bio is the post content.
		$this->assertTrue( use_block_editor_for_post_type( 'perfteam_member' ) );
	}

	public function test_taxonomy_args() {
		$tax = get_taxonomy( 'perfteam_dept' );
		$this->assertNotFalse( $tax );
		$this->assertFalse( $tax->hierarchical );
		$this->assertFalse( $tax->public );
		$this->assertTrue( $tax->show_ui );
		$this->assertTrue( $tax->show_in_rest );
		$this->assertTrue( $tax->show_admin_column );
		$this->assertContains( 'perfteam_member', $tax->object_type );
	}

	public function test_no_rewrite_rules_are_added() {
		$this->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();
		$rules = implode( ' ', array_keys( (array) get_option( 'rewrite_rules' ) ) );
		$this->assertStringNotContainsString( 'perfteam', $rules );
	}

	public function test_visitor_rest_returns_only_published_unprotected_members() {
		$published = $this->member( array( 'post_title' => 'Published' ) );
		$this->member( array( 'post_status' => 'draft' ) );
		$this->member( array( 'post_status' => 'pending' ) );
		$this->member( array( 'post_status' => 'private' ) );
		$this->member(
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->member( array( 'post_password' => 'secret' ) );

		$items = $this->visitor_items();
		$this->assertSame( array( $published ), wp_list_pluck( $items, 'id' ) );
	}

	public function test_visitor_item_holds_only_the_public_fields() {
		$args = array(
			'post_title'   => 'Ada',
			'post_content' => 'Body',
			'post_excerpt' => 'Hi',
			'menu_order'   => 3,
		);
		$id   = $this->member( $args );
		update_post_meta( $id, 'perfteam_email', 'ada@example.com' );

		$items = $this->visitor_items();
		$this->assertEqualsCanonicalizing( array( 'id', 'title', 'excerpt', 'content', 'featured_media', 'menu_order', 'perfteam_dept' ), array_keys( $items[0] ) );
		$this->assertStringNotContainsString( 'ada@example.com', wp_json_encode( $items ) );
	}

	/**
	 * A visitor's single-item response for a member, with optional request params.
	 *
	 * @param int                  $id     The member's post ID.
	 * @param array<string, mixed> $params Request parameters, e.g. a password.
	 * @return array{status: int, data: array}
	 */
	private function visitor_single( int $id, array $params = array() ): array {
		$request = new WP_REST_Request( 'GET', '/wp/v2/perfteam_member/' . $id );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = rest_do_request( $request );
		$data     = (array) rest_get_server()->response_to_data( $response, false );
		unset( $data['_links'] );
		return array(
			'status' => $response->get_status(),
			'data'   => $data,
		);
	}

	public function test_single_protected_member_is_not_given_to_a_visitor() {
		$id = $this->member(
			array(
				'post_password' => 'secret',
				'post_title'    => 'Hidden Name',
				'post_excerpt'  => 'Hidden',
			)
		);

		foreach ( array( array(), array( 'password' => 'secret' ) ) as $params ) {
			$result = $this->visitor_single( $id, $params );
			$this->assertSame( 404, $result['status'] );
			$this->assertSame( 'rest_post_invalid_id', $result['data']['code'] );
			$this->assertArrayNotHasKey( 'id', $result['data'] );
			$this->assertArrayNotHasKey( 'title', $result['data'] );
			$this->assertStringNotContainsString( 'Hidden', wp_json_encode( $result['data'] ) );
		}
	}

	public function test_single_unprotected_member_is_given_to_a_visitor_with_public_fields() {
		$id     = $this->member(
			array(
				'post_title'   => 'Ada',
				'post_excerpt' => 'Hi',
			)
		);
		$result = $this->visitor_single( $id );

		$this->assertSame( 200, $result['status'] );
		$this->assertEqualsCanonicalizing( array( 'id', 'title', 'excerpt', 'content', 'featured_media', 'menu_order', 'perfteam_dept' ), array_keys( $result['data'] ) );
	}

	public function test_single_protected_member_is_given_to_a_user_who_can_edit_posts() {
		$id = $this->member(
			array(
				'post_password' => 'secret',
				'post_title'    => 'Editor View',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$result = $this->visitor_single( $id );
		$this->assertSame( 200, $result['status'] );
		$this->assertSame( $id, $result['data']['id'] );
	}

	public function test_member_without_department_and_with_two() {
		$none = $this->member();
		$two  = $this->member();
		wp_set_object_terms( $two, array( 'Design', 'Sales' ), 'perfteam_dept' );

		$this->assertSame( array(), wp_get_object_terms( $none, 'perfteam_dept' ) );
		$this->assertCount( 2, wp_get_object_terms( $two, 'perfteam_dept' ) );
		$this->assertCount( 2, wp_list_pluck( $this->visitor_items(), 'id' ) );
	}

	public function test_visitor_gets_rendered_long_bio_with_emails_encoded() {
		$id     = $this->member( array( 'post_content' => '<p>Long bio, write to ana@example.com</p>' ) );
		$result = $this->visitor_single( $id );
		$this->assertSame( 200, $result['status'] );
		$this->assertSame( array( 'rendered', 'protected' ), array_keys( $result['data']['content'] ) );
		$this->assertStringContainsString( 'Long bio', $result['data']['content']['rendered'] );
		$this->assertStringNotContainsString( 'ana@example.com', wp_json_encode( $result['data'] ) );
		$this->assertStringContainsString( 'ana@example.com', html_entity_decode( $result['data']['content']['rendered'] ) );
	}

	public function test_draft_long_bio_is_not_given_to_a_visitor() {
		$this->member( array( 'post_content' => 'Public bio' ) );
		$draft  = $this->member(
			array(
				'post_status'  => 'draft',
				'post_content' => 'Draft secret bio',
			)
		);
		$result = $this->visitor_single( $draft );
		$this->assertContains( $result['status'], array( 401, 403, 404 ) );
		$this->assertStringNotContainsString( 'Draft secret bio', wp_json_encode( $result['data'] ) );
		$this->assertStringNotContainsString( 'Draft secret bio', wp_json_encode( $this->visitor_items() ) );
	}

	public function test_editor_gets_wordpress_own_content() {
		$id = $this->member( array( 'post_content' => 'Bio' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'GET', '/wp/v2/perfteam_member/' . $id );
		$request->set_param( 'context', 'edit' );
		$data = rest_get_server()->response_to_data( rest_do_request( $request ), false );
		$this->assertSame( 'Bio', $data['content']['raw'] );
	}
}
