<?php
/**
 * One member's markup.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Fields;
use Performant\TeamDirectory\Render\Card;
use WP_UnitTestCase;

/**
 * Covers src/Render/Card.php.
 */
class CardTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Card::register_image_size();
	}

	private function member( string $title = 'Ana', array $meta = array(), array $post = array() ): \WP_Post {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'perfteam_member',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_excerpt' => 'Bio text',
				),
				$post
			)
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return get_post( $id );
	}

	private function attrs( array $over = array() ): array {
		return array_merge(
			array(
				'headingLevel' => 3,
				'showBio'      => true,
				'showContact'  => true,
			),
			$over
		);
	}

	private function photo( string $alt ): int {
		$file = get_temp_dir() . 'perfteam-big-' . wp_generate_password( 6, false ) . '.jpg';
		$img  = imagecreatetruecolor( 4000, 3000 );
		imagejpeg( $img, $file );
		$att = self::factory()->attachment->create_upload_object( $file );
		update_post_meta( $att, '_wp_attachment_image_alt', $alt );
		return (int) $att;
	}

	public function test_one_li_and_heading_levels() {
		$html = Card::render( $this->member(), $this->attrs(), 0 );
		$this->assertSame( 1, substr_count( $html, '<li class="perfteam__member">' ) );
		$this->assertSame( 1, substr_count( $html, '<h3 ' ) );
		$this->assertStringContainsString( '<h2 ', Card::render( $this->member(), $this->attrs( array( 'headingLevel' => 2 ) ), 0 ) );
		$this->assertStringContainsString( '<h4 ', Card::render( $this->member(), $this->attrs( array( 'headingLevel' => 4 ) ), 0 ) );
	}

	public function test_name_is_escaped() {
		$html = Card::render( $this->member( '<b>Ana</b>' ), $this->attrs(), 0 );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;Ana&lt;/b&gt;', $html );
	}

	public function test_linked_name_is_escaped() {
		update_option( 'perfteam_single_pages', true );
		$html = Card::render( $this->member( '<b>Ana</b>' ), $this->attrs( array( 'linkToPage' => true ) ), 0 );
		delete_option( 'perfteam_single_pages' );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertMatchesRegularExpression( '/<a class="perfteam__link" href="[^"]+">&lt;b&gt;Ana&lt;\/b&gt;<\/a>/', $html );
	}

	public function test_photo_alt_and_size() {
		$member = $this->member();
		$att    = $this->photo( 'Ana at her desk' );
		set_post_thumbnail( $member, $att );
		$html = Card::render( $member, $this->attrs(), 0 );
		$this->assertStringContainsString( 'alt="Ana at her desk"', $html );
		$this->assertStringContainsString( 'width=', $html );
		$this->assertStringContainsString( 'height=', $html );
		$src = wp_get_attachment_image_src( $att, Card::IMAGE_SIZE );
		$this->assertStringContainsString( basename( $src[0] ), $html );
		$this->assertStringContainsString( 'srcset=', $html );
		$this->assertStringContainsString( 'sizes=', $html );
	}

	public function test_empty_alt_is_printed() {
		$member = $this->member();
		set_post_thumbnail( $member, $this->photo( '' ) );
		$this->assertStringContainsString( 'alt=""', Card::render( $member, $this->attrs(), 0 ) );
	}

	public function test_no_photo_or_deleted_photo() {
		$member = $this->member();
		$this->assertStringNotContainsString( '<img', Card::render( $member, $this->attrs(), 0 ) );
		$att = $this->photo( 'x' );
		set_post_thumbnail( $member, $att );
		wp_delete_attachment( $att, true );
		$this->assertStringNotContainsString( '<img', Card::render( get_post( $member->ID ), $this->attrs(), 0 ) );
	}

	public function test_fields_filter_cannot_reveal_hidden_email() {
		$member = $this->member( 'Ana', array( Fields::EMAIL => 'ana@example.com' ) );
		$seen   = null;
		$add    = function ( $fields ) use ( &$seen ) {
			$seen            = $fields['email'];
			$fields['email'] = 'sneaky@example.com';
			return $fields;
		};
		add_filter( 'perfteam_member_fields', $add );
		$html = Card::render( $member, $this->attrs(), 0 );
		remove_filter( 'perfteam_member_fields', $add );
		$this->assertSame( '', $seen );
		$this->assertStringNotContainsString( 'mailto', $html );
		$this->assertStringNotContainsString( 'perfteam__contact', $html );
	}

	public function test_hooks_fire_once_and_no_structured_data() {
		$member = $this->member();
		$before = array();
		$after  = array();
		add_action(
			'perfteam_before_member',
			function ( $id ) use ( &$before ) {
				$before[] = $id;
			}
		);
		add_action(
			'perfteam_after_member',
			function ( $id ) use ( &$after ) {
				$after[] = $id;
			}
		);
		$html = Card::render( $member, $this->attrs(), 0 );
		$this->assertSame( array( $member->ID ), $before );
		$this->assertSame( array( $member->ID ), $after );
		$this->assertStringNotContainsString( 'ld+json', $html );
		$this->assertStringNotContainsString( '"@type":"Person"', $html );
		$this->assertStringNotContainsString( 'itemscope', $html );
	}

	public function test_page_has_no_heading_and_hides_switched_off_email(): void {
		$member = $this->member( 'Ana', array( 'perfteam_email' => 'ana@example.com' ) );
		$html   = Card::page( $member );
		$this->assertStringContainsString( 'perfteam--page', $html );
		$this->assertStringContainsString( 'Bio text', $html );
		$this->assertDoesNotMatchRegularExpression( '/<h[1-6]/', $html );
		$this->assertStringNotContainsString( 'example.com', $html );
	}

	public function test_card_keeps_the_excerpt_never_the_content(): void {
		$member = $this->member( 'Ana', array(), array( 'post_content' => 'Long content bio' ) );
		$html   = Card::render( $member, $this->attrs(), 0 );
		$this->assertStringContainsString( 'Bio text', $html );
		$this->assertStringNotContainsString( 'Long content bio', $html );

		$block = render_block(
			array(
				'blockName'    => 'performant/team-directory',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
		$short = do_shortcode( '[perfteam_directory]' );
		foreach ( array( $block, $short ) as $out ) {
			$this->assertStringContainsString( 'Bio text', $out );
			$this->assertStringNotContainsString( 'Long content bio', $out );
		}
	}

	public function test_card_with_content_and_no_excerpt_has_no_bio(): void {
		$member = $this->member(
			'Ana',
			array(),
			array(
				'post_content' => 'Long content bio',
				'post_excerpt' => '',
			)
		);
		$html   = Card::render( $member, $this->attrs(), 0 );
		$this->assertStringNotContainsString( 'perfteam__bio', $html );
		$this->assertStringNotContainsString( 'Long content bio', $html );
	}

	public function test_page_prints_given_long_bio_in_place_of_excerpt(): void {
		$html = Card::page( $this->member(), '<p>Long</p>' );
		$this->assertStringContainsString( '<div class="perfteam__bio perfteam__bio--long"><p>Long</p></div>', $html );
		$this->assertStringNotContainsString( 'Bio text', $html );
	}
}
