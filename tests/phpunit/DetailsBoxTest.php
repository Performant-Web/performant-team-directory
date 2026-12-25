<?php
/**
 * The Details meta box.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Admin\DetailsBox;
use Performant\TeamDirectory\Fields;
use WP_UnitTestCase;

/**
 * Covers src/Admin/DetailsBox.php.
 */
class DetailsBoxTest extends WP_UnitTestCase {

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	private function member( int $author = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'perfteam_member',
				'post_author' => $author ? $author : get_current_user_id(),
			)
		);
	}

	private function post_as( int $user_id, int $post_id, array $details, bool $nonce = true ): void {
		wp_set_current_user( $user_id );
		$_POST = array( DetailsBox::INPUT => $details );
		if ( $nonce ) {
			$_POST[ DetailsBox::NONCE_FIELD ] = wp_create_nonce( DetailsBox::NONCE_ACTION );
		}
		DetailsBox::save( $post_id );
	}

	private function render( int $post_id ): string {
		ob_start();
		DetailsBox::render( get_post( $post_id ) );
		return (string) ob_get_clean();
	}

	public function test_editor_with_nonce_saves_values() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$id     = $this->member( $editor );
		$this->post_as( $editor, $id, array( 'role' => 'Chef' ) );
		$this->assertSame( 'Chef', Fields::get( $id )['role'] );
	}

	public function test_no_nonce_saves_nothing() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$id     = $this->member( $editor );
		$this->post_as( $editor, $id, array( 'role' => 'Chef' ), false );
		$this->assertSame( '', Fields::get( $id )['role'] );
	}

	public function test_author_cannot_save_on_another_users_member() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$id     = $this->member( $editor );
		$this->post_as( $author, $id, array( 'role' => 'Chef' ) );
		$this->assertSame( '', Fields::get( $id )['role'] );
	}

	public function test_bad_email_is_not_stored_and_error_shows_once() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$id     = $this->member( $editor );
		$this->post_as( $editor, $id, array( 'email' => 'not-an-email' ) );
		$this->assertSame( '', Fields::get( $id )['email'] );
		$this->assertStringContainsString( 'That is not an email address', $this->render( $id ) );
		$this->assertStringNotContainsString( 'That is not an email address', $this->render( $id ) );
	}

	public function test_alt_hint_only_for_a_photo_without_alt() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->member();
		$this->assertStringNotContainsString( 'Add alt text', $this->render( $id ) );

		$photo = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $id );
		set_post_thumbnail( $id, $photo );
		$this->assertStringContainsString( 'Add alt text in the Media Library', $this->render( $id ) );

		update_post_meta( $photo, '_wp_attachment_image_alt', 'A chef' );
		$this->assertStringNotContainsString( 'Add alt text', $this->render( $id ) );
	}

	public function test_bio_is_cut_on_insert() {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'perfteam_member',
				'post_excerpt' => str_repeat( 'a', 400 ),
			)
		);
		$this->assertSame( 300, mb_strlen( get_post( $id )->post_excerpt ) );
	}
}
