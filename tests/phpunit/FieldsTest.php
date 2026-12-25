<?php
/**
 * The member details fields.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Fields;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers src/Fields.php.
 */
class FieldsTest extends WP_UnitTestCase {

	private static function link( string $label, string $url ): array {
		return array(
			'label' => $label,
			'url'   => $url,
		);
	}

	private function values( array $raw ): array {
		return Fields::sanitize( $raw )['values'];
	}

	public function test_role_is_cut_to_100_characters() {
		$this->assertSame( 100, mb_strlen( $this->values( array( 'role' => str_repeat( 'a', 101 ) ) )['role'] ) );
	}

	public function test_phone_loses_tags_and_is_cut() {
		$this->assertSame( '555', $this->values( array( 'phone' => '<b>555</b>' ) )['phone'] );
		$this->assertSame( 30, mb_strlen( $this->values( array( 'phone' => str_repeat( '1', 40 ) ) )['phone'] ) );
	}

	public function test_unsafe_links_and_links_without_address_are_dropped() {
		$links = $this->values(
			array(
				'links' => array(
					self::link( 'x', 'javascript:alert(1)' ),
					self::link( 'y', 'data:text/html,x' ),
					self::link( 'No address', '' ),
					self::link( 'Ok', 'https://example.com/a' ),
				),
			)
		)['links'];
		$this->assertSame( array( self::link( 'Ok', 'https://example.com/a' ) ), $links );
	}

	public function test_link_label_is_cut_to_40() {
		$links = $this->values( array( 'links' => array( self::link( str_repeat( 'a', 50 ), 'https://example.com' ) ) ) )['links'];
		$this->assertSame( 40, mb_strlen( $links[0]['label'] ) );
	}

	public function test_seven_links_keep_the_first_six_in_order() {
		$raw = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$raw[] = self::link( "L$i", "https://example.com/$i" );
		}
		$links = $this->values( array( 'links' => $raw ) )['links'];
		$this->assertSame( array( 'L1', 'L2', 'L3', 'L4', 'L5', 'L6' ), wp_list_pluck( $links, 'label' ) );
	}

	public function test_bad_email_is_emptied_with_an_error() {
		$result = Fields::sanitize( array( 'email' => 'not-an-email' ) );
		$this->assertSame( '', $result['values']['email'] );
		$this->assertSame( 'That is not an email address', $result['errors']['email'] );
	}

	public function test_good_email_is_kept() {
		$result = Fields::sanitize( array( 'email' => 'ana@example.com' ) );
		$this->assertSame( 'ana@example.com', $result['values']['email'] );
		$this->assertSame( array(), $result['errors'] );
	}

	public function test_empty_email_is_not_an_error() {
		$this->assertSame( array(), Fields::sanitize( array( 'email' => '' ) )['errors'] );
	}

	public function test_bio_is_cut_to_300() {
		$this->assertSame( 300, mb_strlen( Fields::cut_bio( str_repeat( 'é', 301 ) ) ) );
		$this->assertSame( 'short', Fields::cut_bio( 'short' ) );
	}

	public function test_fields_do_not_touch_the_title() {
		$title = str_repeat( 'n', 200 );
		$id    = self::factory()->post->create(
			array(
				'post_type'  => 'perfteam_member',
				'post_title' => $title,
			)
		);
		Fields::save( $id, Fields::sanitize( array( 'role' => 'x' ) )['values'] );
		$this->assertStringContainsString( str_repeat( 'n', 200 ), get_post( $id )->post_title );
	}

	public function test_get_returns_defaults_for_a_fresh_member() {
		$id = self::factory()->post->create( array( 'post_type' => 'perfteam_member' ) );
		$this->assertSame(
			array(
				'role'       => '',
				'email'      => '',
				'show_email' => false,
				'phone'      => '',
				'show_phone' => false,
				'links'      => array(),
			),
			Fields::get( $id )
		);
	}

	public function test_save_then_get_round_trips() {
		$id     = self::factory()->post->create( array( 'post_type' => 'perfteam_member' ) );
		$values = $this->values(
			array(
				'role'       => 'Chef',
				'email'      => 'ana@example.com',
				'show_email' => '1',
				'phone'      => '555',
				'links'      => array( self::link( 'Site', 'https://example.com' ) ),
			)
		);
		Fields::save( $id, $values );
		$this->assertSame( $values, Fields::get( $id ) );

		Fields::save( $id, $this->values( array() ) );
		$this->assertSame( '', get_post_meta( $id, Fields::SHOW_EMAIL, true ) );
		$this->assertFalse( Fields::get( $id )['show_email'] );
	}

	public function test_no_key_appears_in_rest_for_an_administrator() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'perfteam_member',
				'post_status' => 'publish',
			)
		);
		Fields::save(
			$id,
			$this->values(
				array(
					'role'       => 'Chef',
					'email'      => 'ana@example.com',
					'show_email' => '1',
					'phone'      => '555',
					'show_phone' => '1',
					'links'      => array( self::link( 'a', 'https://example.com' ) ),
				)
			)
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/perfteam_member/' . $id );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = rest_get_server()->response_to_data( $response, false );
		$this->assertSame( $id, $data['id'] );
		$json = wp_json_encode( $data );
		foreach ( array( 'perfteam_role', 'perfteam_email', 'perfteam_phone', 'perfteam_links', 'ana@example.com' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}
}
