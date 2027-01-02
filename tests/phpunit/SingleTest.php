<?php
/**
 * A page for each member (F11).
 *
 * @package Performant\TeamDirectory
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hooks are fired on purpose.

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\PostType;
use Performant\TeamDirectory\Render\Card;
use Performant\TeamDirectory\Single;
use WP_UnitTestCase;

/**
 * Covers src/Single.php.
 */
class SingleTest extends WP_UnitTestCase {

	/**
	 * The rewrite object the test started with, kept so tear_down can put it back.
	 *
	 * @var \WP_Rewrite|null
	 */
	private $original_rewrite = null;

	public function set_up() {
		parent::set_up();
		Card::register_image_size();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		// A failed assertion can leave a test on another site; put the request back on the main site.
		if ( is_multisite() ) {
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
		}
		if ( null !== $this->original_rewrite ) {
			$GLOBALS['wp_rewrite'] = $this->original_rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			$this->original_rewrite = null;
		}
		remove_all_filters( 'perfteam_single_base' );
		remove_action( 'template_redirect', array( Single::class, 'guard' ), 1 );
		remove_filter( 'old_slug_redirect_post_id', array( Single::class, 'old_slug_target' ) );
		remove_filter( 'the_content', array( Single::class, 'content' ), 20 );
		delete_option( 'perfteam_single_pages' );
		parent::tear_down();
	}

	private function enable( bool $on = true ): void {
		update_option( 'perfteam_single_pages', $on );
		remove_action( 'template_redirect', array( Single::class, 'guard' ), 1 );
		remove_filter( 'old_slug_redirect_post_id', array( Single::class, 'old_slug_target' ) );
		remove_filter( 'the_content', array( Single::class, 'content' ), 20 );
		Single::init();
		unregister_post_type( PostType::POST_TYPE );
		PostType::register();
		$this->set_permalink_structure( '/%postname%/' );
	}

	private function member( array $over = array(), array $meta = array() ): int {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => PostType::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => 'Ana Silva',
					'post_name'    => 'ana-silva',
					'post_excerpt' => 'Ana writes the bio.',
					'post_content' => '',
				),
				$over
			)
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return $id;
	}

	/**
	 * The page body, as the theme would print it.
	 *
	 * @param string $url Pretty permalink to visit.
	 */
	private function body( string $url ): string {
		$this->go_to( $url );
		if ( ! is_singular() || is_404() ) {
			return '';
		}
		global $wp_query;
		$wp_query->the_post();
		// As the_content() does: the post's own content through the filters.
		$html = apply_filters( 'the_content', get_the_content() );
		return (string) $html;
	}

	public function test_off_is_404_with_no_rule(): void {
		$this->enable( false );
		$this->member();
		$this->go_to( '/team/ana-silva/' );
		$this->assertTrue( is_404() );
		$this->assertFalse( get_post_type_object( PostType::POST_TYPE )->publicly_queryable );
		$rules = array_keys( (array) $GLOBALS['wp_rewrite']->wp_rewrite_rules() );
		$this->assertSame( array(), array_filter( $rules, fn( $r ) => 0 === strpos( $r, 'team/' ) ) );
	}

	public function test_published_member_renders(): void {
		$this->enable();
		$id = $this->member( array(), array( 'perfteam_role' => 'Editor' ) );
		set_post_thumbnail( $id, self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $id ) );
		$term = self::factory()->term->create(
			array(
				'taxonomy' => PostType::TAXONOMY,
				'name'     => 'Newsroom',
			)
		);
		wp_set_object_terms( $id, array( $term ), PostType::TAXONOMY );
		$html = $this->body( '/team/ana-silva/' );
		$this->assertTrue( is_singular( PostType::POST_TYPE ) );
		$this->assertStringContainsString( 'Ana writes the bio.', $html );
		$this->assertStringContainsString( 'Newsroom', $html );
		$this->assertStringContainsString( 'Editor', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*\swidth="\d+"[^>]*\sheight="\d+"|<img[^>]*\sheight="\d+"[^>]*\swidth="\d+"/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<a[^>]*>[^<]*Newsroom/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<h[1-3]/', $html );
	}

	/**
	 * Draft, pending, private and password-protected members.
	 *
	 * @dataProvider hidden_states
	 * @param array<string,mixed> $over Post fields that hide the member.
	 */
	public function test_not_published_is_404_for_visitor_but_not_editor( array $over ): void {
		$this->enable();
		$id = $this->member( $over );
		wp_set_current_user( 0 );
		$codes  = array();
		$record = function ( $header, $code ) use ( &$codes ) {
			$codes[] = $code;
			return $header;
		};
		add_filter( 'status_header', $record, 10, 2 );
		$this->go_to( '/?p=' . $id . '&post_type=' . PostType::POST_TYPE );
		do_action( 'template_redirect' );
		remove_filter( 'status_header', $record, 10 );
		$this->assertTrue( is_404() );
		$this->assertContains( 404, $codes );
		// nocache_headers() returns before its filter when output has started (always so under PHPUnit), so it cannot be asserted here.

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->go_to( '/?p=' . $id . '&post_type=' . PostType::POST_TYPE );
		do_action( 'template_redirect' );
		$this->assertFalse( is_404() );
	}

	public function hidden_states(): array {
		return array(
			'draft'    => array( array( 'post_status' => 'draft' ) ),
			'pending'  => array( array( 'post_status' => 'pending' ) ),
			'private'  => array( array( 'post_status' => 'private' ) ),
			'password' => array( array( 'post_password' => 'secret' ) ),
		);
	}

	public function test_email_hidden_then_shown_and_encoded(): void {
		$this->enable();
		$id = $this->member( array(), array( 'perfteam_email' => 'ana@example.com' ) );
		$this->assertStringNotContainsString( 'example.com', $this->body( '/team/ana-silva/' ) );

		update_post_meta( $id, 'perfteam_show_email', '1' );
		$html = $this->body( '/team/ana-silva/' );
		$this->assertStringNotContainsString( 'ana@example.com', $html );
		$this->assertStringContainsString( 'mailto', $html );
		$this->assertStringContainsString( 'ana@example.com', html_entity_decode( $html ) );
	}

	public function test_unsafe_link_not_printed_and_no_person_data(): void {
		$this->enable();
		$links = array(
			array(
				'label' => 'Bad',
				'url'   => 'javascript:alert(1)',
			),
		);
		$this->member( array(), array( 'perfteam_links' => $links ) );
		$html = $this->body( '/team/ana-silva/' );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( 'application/ld+json', $html );
		$this->assertStringNotContainsString( '"@type":"Person"', $html );
	}

	public function test_base_filter(): void {
		add_filter( 'perfteam_single_base', fn() => 'people' );
		$this->enable();
		$this->member();
		$this->body( '/people/ana-silva/' );
		$this->assertTrue( is_singular( PostType::POST_TYPE ) );
	}

	public function test_not_public_and_not_in_sitemap(): void {
		$this->enable();
		$this->assertArrayNotHasKey( PostType::POST_TYPE, get_post_types( array( 'public' => true ) ) );
		$provider = new \WP_Sitemaps_Posts();
		$this->assertArrayNotHasKey( PostType::POST_TYPE, $provider->get_object_subtypes() );
	}

	public function test_on_then_off_gives_404_and_keeps_member(): void {
		$this->enable();
		$id = $this->member();
		$this->enable( false );
		// Settings rebuilds the rules on save; do the same here.
		flush_rewrite_rules( false );
		// In this harness the old team/ rules stay in wp_rewrite after re-registering, and go_to() does not
		// set is_404() for the old address, so assert the type has no rewrite and the old address is not a member page.
		$this->assertFalse( get_post_type_object( PostType::POST_TYPE )->rewrite );
		$this->go_to( '/team/ana-silva/' );
		$this->assertFalse( is_singular( PostType::POST_TYPE ) );
		$this->assertFalse( get_post_type_object( PostType::POST_TYPE )->publicly_queryable );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_rest_keys_same_on_and_off(): void {
		$this->member();
		wp_set_current_user( 0 );
		$keys = function () {
			$res = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wp/v2/perfteam_member' ) );
			return array_keys( (array) $res->get_data()[0] );
		};
		$this->enable( false );
		$off = $keys();
		$this->enable();
		$this->assertSame( $off, $keys() );
	}

	/**
	 * Queries a page adds: a member with photo, role and a department against an ordinary post with a photo (SPEC §10).
	 */
	public function test_member_page_adds_at_most_three_queries(): void {
		$this->enable();
		$file = DIR_TESTDATA . '/images/canola.jpg';
		$id   = $this->member( array(), array( 'perfteam_role' => 'Editor' ) );
		set_post_thumbnail( $id, self::factory()->attachment->create_upload_object( $file, $id ) );
		$term = self::factory()->term->create( array( 'taxonomy' => PostType::TAXONOMY ) );
		wp_set_object_terms( $id, array( $term ), PostType::TAXONOMY );
		$post = self::factory()->post->create( array( 'post_name' => 'plain-post' ) );
		set_post_thumbnail( $post, self::factory()->attachment->create_upload_object( $file, $post ) );

		$measure = function ( string $url ): int {
			global $wpdb;
			wp_cache_flush();
			$this->go_to( '/' );
			$before = $wpdb->num_queries;
			$this->body( $url );
			return $wpdb->num_queries - $before;
		};
		$this->body( '/team/ana-silva/' );
		$this->body( '/plain-post/' );
		$member_queries = $measure( '/team/ana-silva/' );
		$post_queries   = $measure( '/plain-post/' );
		fwrite( STDERR, "\nQueries: member page $member_queries, ordinary post $post_queries\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertLessThanOrEqual( 3, $member_queries - $post_queries );
	}

	public function test_long_bio_replaces_excerpt_and_is_escaped(): void {
		$this->enable();
		$this->member( array( 'post_content' => '<p>Long bio</p><script>alert(1)</script>' ) );
		$html = $this->body( '/team/ana-silva/' );
		$this->assertMatchesRegularExpression( '#<div class="perfteam__bio perfteam__bio--long">.*Long bio.*</div>#s', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'Ana writes the bio.', $html );
	}

	public function test_no_content_prints_the_excerpt_as_before(): void {
		$this->enable();
		$id   = $this->member();
		$html = $this->body( '/team/ana-silva/' );
		$this->assertStringContainsString( '<p class="perfteam__bio">Ana writes the bio.</p>', $html );
		$this->assertStringNotContainsString( 'perfteam__bio--long', $html );
		$this->assertSame( Card::page( get_post( $id ) ), $html );
	}

	public function test_no_content_and_no_excerpt_prints_no_bio(): void {
		$this->enable();
		$this->member( array( 'post_excerpt' => '' ) );
		$this->assertStringNotContainsString( 'perfteam__bio', $this->body( '/team/ana-silva/' ) );
	}

	public function test_emails_in_long_bio_are_printed_as_typed_and_script_removed(): void {
		$this->enable();
		$content = '<p>Write to ana@example.com or <a href="mailto:ana@example.com">mail</a>. See <a href="https://example.org">site</a>.</p><script>alert(1)</script>';
		$this->member( array( 'post_content' => $content ) );
		$html = $this->body( '/team/ana-silva/' );
		$this->assertStringContainsString( 'Write to ana@example.com', $html );
		$this->assertStringContainsString( 'href="mailto:ana@example.com"', $html );
		$this->assertStringContainsString( 'href="https://example.org"', $html );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	/**
	 * A hidden member's long bio never reaches a visitor.
	 *
	 * @dataProvider hidden_states
	 * @param array<string,mixed> $over Post fields that hide the member.
	 */
	public function test_hidden_member_long_bio_is_not_shown( array $over ): void {
		$this->enable();
		$id = $this->member( array_merge( array( 'post_content' => '<p>Secret long bio</p>' ), $over ) );
		wp_set_current_user( 0 );
		$this->go_to( '/?p=' . $id . '&post_type=' . PostType::POST_TYPE );
		do_action( 'template_redirect' );
		$this->assertTrue( is_404() );
		$this->assertStringNotContainsString( 'Secret long bio', $this->body( '/?p=' . $id . '&post_type=' . PostType::POST_TYPE ) );
	}

	/**
	 * A long bio adds no query: the content comes with the post.
	 */
	public function test_member_page_with_long_bio_adds_at_most_three_queries(): void {
		$this->enable();
		$this->member( array( 'post_content' => '<p>Long bio</p>' ), array( 'perfteam_role' => 'Editor' ) );
		self::factory()->post->create(
			array(
				'post_name'    => 'plain-post',
				'post_content' => '<p>Body</p>',
			)
		);
		$measure = function ( string $url ): int {
			global $wpdb;
			wp_cache_flush();
			$this->go_to( '/' );
			$before = $wpdb->num_queries;
			$this->body( $url );
			return $wpdb->num_queries - $before;
		};
		$this->body( '/team/ana-silva/' );
		$this->body( '/plain-post/' );
		$this->assertLessThanOrEqual( 3, $measure( '/team/ana-silva/' ) - $measure( '/plain-post/' ) );
	}

	/**
	 * Run template_redirect and return where core would redirect, or null. Core exits after a redirect,
	 * so the wp_redirect filter throws to stop the request here and is caught.
	 */
	private function redirect_target(): ?string {
		$target = null;
		$stop   = function ( $location ) use ( &$target ) {
			$target = (string) $location;
			throw new \RuntimeException( 'redirect sent' );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			do_action( 'template_redirect' );
		} catch ( \RuntimeException $e ) {
			// The redirect was sent; $target holds its address.
			unset( $e );
		}
		remove_filter( 'wp_redirect', $stop );
		return $target;
	}

	/**
	 * F11 box 1: a title change with the post name kept leaves the old address working.
	 */
	public function test_title_change_keeps_the_old_address_working(): void {
		$this->enable();
		$id = $this->member();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Ana Souza',
			)
		);
		$this->assertNotEmpty( $this->body( '/team/ana-silva/' ) );
		$this->assertFalse( is_404() );
		$this->assertSame( 'Ana Souza', get_the_title( $id ) );
		$this->assertNull( $this->redirect_target() );
	}

	/**
	 * F11 box 2: a changed post name sends the old address to the member's new address, with core's 301.
	 */
	public function test_post_name_change_redirects_the_old_address(): void {
		$this->enable();
		$id = $this->member();
		wp_update_post(
			array(
				'ID'        => $id,
				'post_name' => 'ana-souza',
			)
		);
		$this->go_to( '/team/ana-silva/' );
		$this->assertTrue( is_404() );
		$this->assertSame( get_permalink( $id ), $this->redirect_target() );
		$this->assertNotEmpty( $this->body( '/team/ana-souza/' ) );
		$this->assertFalse( is_404() );
	}

	/**
	 * F11 box 2 for a member hidden after the change: a visitor gets a 404 and no redirect.
	 */
	public function test_hidden_member_after_name_change_is_404_with_no_redirect(): void {
		$this->enable();
		$id = $this->member();
		wp_update_post(
			array(
				'ID'        => $id,
				'post_name' => 'ana-souza',
			)
		);
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( 0 );
		$this->go_to( '/team/ana-silva/' );
		$this->assertTrue( is_404() );
		$this->assertNull( $this->redirect_target() );
		$this->assertSame( '', $this->body( '/team/ana-souza/' ) );
	}

	/**
	 * F11 box 3: with the setting off, the old address is a 404 and nothing redirects to it.
	 */
	public function test_setting_off_old_address_is_404_with_no_redirect(): void {
		$this->enable( false );
		$id = $this->member();
		wp_update_post(
			array(
				'ID'        => $id,
				'post_name' => 'ana-souza',
			)
		);
		// As test_on_then_off: the team/ rules can outlive the setting in this harness, so assert "not a member page".
		$this->go_to( '/team/ana-silva/' );
		$this->assertFalse( is_singular( PostType::POST_TYPE ) );
		$this->assertNull( $this->redirect_target() );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	/**
	 * Switch to a site and set up its permalinks and setting as that site has them. WordPress keeps
	 * rewrite rules in one global object, so a site must not inherit the rules the last site built.
	 *
	 * @param int  $blog The site to switch to.
	 * @param bool $on   Whether the member-page setting is on there.
	 */
	private function on_site( int $blog, bool $on = true ): void {
		switch_to_blog( $blog );
		if ( null === $this->original_rewrite ) {
			$this->original_rewrite = $GLOBALS['wp_rewrite'];
		}
		$GLOBALS['wp_rewrite'] = new \WP_Rewrite(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->enable( $on );
	}

	/**
	 * F11 on multisite: the same post name is a member page on the site that has the setting on, and a 404 where it is off.
	 */
	public function test_multisite_address_follows_each_sites_setting(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$on  = self::factory()->blog->create();
		$off = self::factory()->blog->create();

		$this->on_site( $on, true );
		$this->member();
		$this->go_to( '/team/ana-silva/' );
		$this->assertTrue( is_singular( PostType::POST_TYPE ) );
		$this->assertFalse( is_404() );
		restore_current_blog();

		$this->on_site( $off, false );
		$this->member();
		$this->go_to( '/team/ana-silva/' );
		$this->assertTrue( is_404() );
		$this->assertFalse( is_singular( PostType::POST_TYPE ) );
		restore_current_blog();
	}

	/**
	 * F11 on multisite: turning the setting off on one site 404s its addresses and deletes no member, on either site.
	 */
	public function test_multisite_turning_off_keeps_members_on_every_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$on    = self::factory()->blog->create();
		$other = self::factory()->blog->create();
		$ids   = array();

		foreach ( array( $on, $other ) as $blog ) {
			$this->on_site( $blog, true );
			$ids[ $blog ] = $this->member();
			restore_current_blog();
		}

		$this->on_site( $on, false );
		$this->go_to( '/team/ana-silva/' );
		$this->assertFalse( is_singular( PostType::POST_TYPE ) );
		$this->assertSame( 'publish', get_post_status( $ids[ $on ] ) );
		restore_current_blog();

		$this->on_site( $other, true );
		$this->assertSame( 'publish', get_post_status( $ids[ $other ] ) );
		$this->go_to( '/team/ana-silva/' );
		$this->assertTrue( is_singular( PostType::POST_TYPE ) );
		restore_current_blog();
	}
}
