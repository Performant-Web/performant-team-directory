<?php
/**
 * The [perfteam_directory] shortcode (SPEC F10).
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Render\Block;
use WP_UnitTestCase;

/**
 * Covers src/Shortcode.php.
 */
class ShortcodeTest extends WP_UnitTestCase {

	public function tear_down() {
		unset( $_GET['perfteam_dept'] );
		wp_set_current_user( 0 );
		wp_dequeue_style( 'performant-team-directory-style' );
		parent::tear_down();
	}

	private function member( string $title, array $args = array(), string $dept = '' ): int {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'perfteam_member',
					'post_status' => 'publish',
					'post_title'  => $title,
				),
				$args
			)
		);
		if ( '' !== $dept ) {
			wp_set_object_terms( $id, $dept, 'perfteam_dept' );
		}
		return $id;
	}

	public function test_same_as_the_block() {
		foreach ( array( 'A', 'B', 'C' ) as $t ) {
			$this->member( $t );
		}
		$this->assertSame( Block::render( array() ), do_shortcode( '[perfteam_directory]' ) );
	}

	public function test_link_to_page_same_as_the_block() {
		$this->member( 'A' );
		update_option( 'perfteam_single_pages', true );
		$this->assertSame( Block::render( array( 'linkToPage' => true ) ), do_shortcode( '[perfteam_directory link_to_page="yes"]' ) );
		$this->assertStringContainsString( 'perfteam__link', do_shortcode( '[perfteam_directory link_to_page="yes"]' ) );
		delete_option( 'perfteam_single_pages' );
	}

	public function test_list_attributes() {
		$this->member( 'Zed' );
		$this->member( 'Abe' );
		$html = do_shortcode( '[perfteam_directory layout="list" columns="9" show_bio="no" order_by="name"]' );
		$this->assertStringContainsString( 'perfteam--list', $html );
		$this->assertStringNotContainsString( '--perfteam-columns', $html );
		$this->assertStringNotContainsString( 'perfteam__bio', $html );
		$this->assertLessThan( strpos( $html, 'Zed' ), strpos( $html, 'Abe' ) );
	}

	public function test_bad_values_and_unknown_attributes() {
		wp_insert_term( 'Sales', 'perfteam_dept' );
		wp_insert_term( 'Dev', 'perfteam_dept' );
		$this->member( 'A', array(), 'sales' );
		$this->member( 'B', array(), 'dev' );
		$this->assertStringContainsString( '--perfteam-columns:3', do_shortcode( '[perfteam_directory columns="9"]' ) );
		$this->assertStringContainsString( '<h3', do_shortcode( '[perfteam_directory heading_level="7"]' ) );
		$this->assertStringNotContainsString( '<nav', do_shortcode( '[perfteam_directory show_filter="maybe"]' ) );
		$this->assertStringContainsString( '<nav', do_shortcode( '[perfteam_directory show_filter="YES"]' ) );
		$this->assertSame( do_shortcode( '[perfteam_directory]' ), do_shortcode( '[perfteam_directory colour="red"]' ) );
	}

	public function test_filter_from_the_url() {
		wp_insert_term( 'Sales', 'perfteam_dept' );
		wp_insert_term( 'Dev', 'perfteam_dept' );
		$this->member( 'Sam', array(), 'sales' );
		$this->member( 'Dana', array(), 'dev' );
		$_GET['perfteam_dept'] = 'sales';
		$html                  = do_shortcode( '[perfteam_directory show_filter="yes"]' );
		$this->assertStringContainsString( 'Sam', $html );
		$this->assertStringNotContainsString( 'Dana', $html );
		$this->assertStringContainsString( 'aria-current="page"', $html );
	}

	public function test_twice_enqueues_the_style_once() {
		$this->member( 'A' );
		$html = do_shortcode( '[perfteam_directory][perfteam_directory]' );
		$this->assertSame( 2, substr_count( $html, '<ul class="perfteam' ) );
		preg_match_all( '/\sid="([^"]+)"/', $html, $m );
		$this->assertSame( $m[1], array_unique( $m[1] ) );
		$this->assertSame( 1, count( array_keys( wp_styles()->queue, 'performant-team-directory-style', true ) ) );
	}

	public function test_a_page_without_it_loads_nothing_and_adds_no_query() {
		$this->member( 'A' );
		global $wpdb;
		$before = $wpdb->num_queries;
		apply_filters( 'the_content', 'Plain text' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertNotContains( 'performant-team-directory-style', wp_styles()->queue );
	}

	public function test_only_what_a_visitor_may_see() {
		$this->member( 'Pubmem' );
		$this->member( 'Draftmem', array( 'post_status' => 'draft' ) );
		$this->member( 'Pendmem', array( 'post_status' => 'pending' ) );
		$this->member( 'Privmem', array( 'post_status' => 'private' ) );
		$this->member( 'Protmem', array( 'post_password' => 'x' ) );
		$html = do_shortcode( '[perfteam_directory]' );
		$this->assertStringContainsString( 'Pubmem', $html );
		foreach ( array( 'Draftmem', 'Pendmem', 'Privmem', 'Protmem' ) as $name ) {
			$this->assertStringNotContainsString( $name, $html );
		}
	}

	public function test_style_is_printed_once_on_a_classic_theme_after_the_dequeue() {
		$this->use_theme( 'perfteam-classic' );
		$this->assertFalse( wp_is_block_theme() );
		$this->member( 'A' );
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook. Block::dequeue_style() runs at priority 100, as on a classic page load.
		$html = do_shortcode( '[perfteam_directory]' ); // the_content runs after wp_head.
		$this->assertStringContainsString( '<ul class="perfteam', $html );
		$this->assertContains( 'performant-team-directory-style', wp_styles()->queue );
		ob_start();
		print_late_styles();
		$printed = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $printed, "id='performant-team-directory-style-css'" ) );
	}

	public function test_block_theme_keeps_the_style_when_the_dequeue_runs_after_the_render() {
		$this->use_theme( 'twentytwentyfour' );
		$this->assertTrue( wp_is_block_theme() );
		$this->member( 'A' );
		do_shortcode( '[perfteam_directory]' ); // Block themes render the content before wp_enqueue_scripts.
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook. dequeue_style() must not drop what the render asked for.
		$this->assertContains( 'performant-team-directory-style', wp_styles()->queue );
	}

	public function test_filter_cannot_add_an_invalid_value() {
		$this->member( 'A' );
		$force = static function ( array $a ): array {
			$a['columns'] = 99;
			return $a;
		};
		add_filter( 'perfteam_shortcode_attributes', $force );
		$html = do_shortcode( '[perfteam_directory columns="2"]' );
		remove_filter( 'perfteam_shortcode_attributes', $force );
		$this->assertStringContainsString( '--perfteam-columns:3', $html );
		$this->assertStringNotContainsString( '99', $html );
	}

	public function test_emails() {
		$off = $this->member( 'Offmem' );
		$on  = $this->member( 'Onmem' );
		update_post_meta( $off, 'perfteam_email', 'bob@example.com' );
		update_post_meta( $on, 'perfteam_email', 'ana@example.com' );
		update_post_meta( $on, 'perfteam_show_email', '1' );
		$html = do_shortcode( '[perfteam_directory]' );
		$this->assertStringNotContainsString( 'bob@example.com', $html );
		$this->assertStringNotContainsString( 'ana@example.com', $html );
		// Positive control: the switched-on address is rendered, obfuscated, so the absence above means something.
		$this->assertStringContainsString( 'Onmem', $html );
		$decoded = rawurldecode( html_entity_decode( $html ) );
		$this->assertStringContainsString( 'href="mailto:ana@example.com"', $decoded );
		$this->assertStringContainsString( '>ana@example.com</a>', $decoded );
	}

	public function test_empty_state() {
		$this->assertSame( '', do_shortcode( '[perfteam_directory]' ) );
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( '', do_shortcode( '[perfteam_directory]' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$html = do_shortcode( '[perfteam_directory]' );
		$this->assertStringStartsWith( '<p', $html );
		$this->assertStringContainsString( 'No team members yet', $html );
		$this->member( 'A' );
		$this->assertSame( '', do_shortcode( '[perfteam_directory department="nope"]' ) );
	}

	public function test_text_widget() {
		$this->member( 'A' );
		ob_start();
		the_widget( 'WP_Widget_Text', array( 'text' => '[perfteam_directory]' ) );
		$this->assertStringContainsString( '<ul class="perfteam', (string) ob_get_clean() );
	}

	public function test_feed_has_no_email() {
		$id = $this->member( 'Ana' );
		update_post_meta( $id, 'perfteam_email', 'ana@example.com' );
		$on = $this->member( 'Ben' );
		update_post_meta( $on, 'perfteam_email', 'ben@example.com' );
		update_post_meta( $on, 'perfteam_show_email', '1' );
		$post = self::factory()->post->create( array( 'post_content' => '[perfteam_directory]' ) );
		// The feed template prints nothing under the test harness, so check the content the feed would print for the post.
		$feed = $this->feed_content( $post );
		// Positive control: the shortcode rendered into the feed, so the absence below is meaningful.
		$this->assertStringContainsString( 'Ana', $feed );
		$this->assertStringNotContainsString( 'ana@example.com', $feed );
		$this->assertStringNotContainsString( 'ben@example.com', $feed );
	}

	private function use_theme( string $stylesheet ): void {
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		wp_clean_themes_cache();
		switch_theme( $stylesheet );
	}

	private function feed_content( int $post_id ): string {
		global $post;
		$post = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Setting up the loop, as the feed does.
		setup_postdata( $post );
		$content = get_the_content_feed( 'rss2' );
		wp_reset_postdata();
		return $content;
	}
}
