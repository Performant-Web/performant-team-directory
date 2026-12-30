<?php
/**
 * Contact markup.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Contact;
use Performant\TeamDirectory\Fields;
use WP_UnitTestCase;

/**
 * Covers src/Contact.php.
 */
class ContactTest extends WP_UnitTestCase {

	private function fields( array $over = array() ): array {
		return array_merge(
			array(
				'email'      => 'ana@example.com',
				'show_email' => true,
				'phone'      => '+1 (555) 010-0100',
				'show_phone' => true,
				'links'      => array(),
			),
			$over
		);
	}

	private function link( string $label, string $url ): array {
		return array(
			'label' => $label,
			'url'   => $url,
		);
	}

	private function html( array $fields, bool $show = true ): string {
		return implode( '', array_column( Contact::items( $fields, $show, 'Ana Silva' ), 'html' ) );
	}

	public function test_email_is_never_plain() {
		for ( $i = 0; $i < 50; $i++ ) {
			$html = $this->html( $this->fields() );
			$this->assertStringNotContainsString( 'ana@example.com', $html );
			$decoded = rawurldecode( html_entity_decode( $html ) );
			$this->assertStringContainsString( 'href="mailto:ana@example.com"', $decoded );
			$this->assertStringContainsString( '>ana@example.com</a>', $decoded );
		}
	}

	public function test_switches_off_print_nothing() {
		$off  = array(
			'show_email' => false,
			'show_phone' => false,
		);
		$html = $this->html( $this->fields( $off ) );
		$this->assertSame( '', $html );
	}

	public function test_show_contact_off_prints_nothing() {
		$links = array( $this->link( 'LinkedIn', 'https://example.com/a' ) );
		$this->assertSame( array(), Contact::items( $this->fields( array( 'links' => $links ) ), false, 'Ana Silva' ) );
	}

	public function test_phone_href_and_label() {
		$html = $this->html( $this->fields( array( 'show_email' => false ) ) );
		$this->assertStringContainsString( 'href="tel:+15550100100"', $html );
		$this->assertStringContainsString( '>+1 (555) 010-0100</a>', $html );
	}

	public function test_unsafe_links_are_skipped_and_safe_ones_marked_up() {
		$links  = array(
			$this->link( 'Bad', 'javascript:alert(1)' ),
			$this->link( 'Data', 'data:text/html,x' ),
			$this->link( 'LinkedIn', 'https://example.com/ana' ),
		);
		$fields = $this->fields(
			array(
				'show_email' => false,
				'show_phone' => false,
				'links'      => $links,
			)
		);
		$items  = Contact::items( $fields, true, 'Ana Silva' );
		$this->assertCount( 1, $items );
		$html = $items[0]['html'];
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $html );
		$this->assertStringNotContainsString( 'target', $html );
		$this->assertSame( 'LinkedIn, Ana Silva', wp_strip_all_tags( $html ) );
	}

	/**
	 * SPEC F5: the feed must not carry a member's name or stored email. The public post proves the feed answered.
	 */
	public function test_feed_carries_no_member_name_or_email() {
		self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Public Post Marker',
			)
		);
		$this->create_member( 'Ana Silva', 'ana@example.com', false );
		$this->create_member( 'Ben Okafor', 'ben@example.com', true );

		$this->go_to( get_feed_link() );
		ob_start();
		// Silenced: PHPUnit has already written output, so the feed's header() call only warns here.
		@do_feed_rss2( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$xml = (string) ob_get_clean();

		$this->assertStringContainsString( 'Public Post Marker', $xml );
		foreach ( array( 'Ana Silva', 'ana@example.com', 'Ben Okafor', 'ben@example.com' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $xml );
		}
	}

	/**
	 * SPEC F5: members and the department taxonomy are not in the sitemap.
	 */
	public function test_sitemap_lists_no_members_or_departments() {
		$server = wp_sitemaps_get_server();
		$this->assertNotNull( $server, 'Core sitemaps must be enabled for this check to mean anything.' );
		$providers = $server->registry->get_providers();

		$this->assertArrayHasKey( 'posts', $providers );
		$this->assertArrayHasKey( 'taxonomies', $providers );
		$this->assertNotContains( 'perfteam_member', array_keys( $providers['posts']->get_object_subtypes() ) );
		$this->assertNotContains( 'perfteam_dept', array_keys( $providers['taxonomies']->get_object_subtypes() ) );
		if ( isset( $providers['users'] ) ) {
			$this->assertNotContains( 'perfteam_member', array_keys( $providers['users']->get_object_subtypes() ) );
		}
	}

	private function create_member( string $name, string $email, bool $show_email ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'perfteam_member',
				'post_status' => 'publish',
				'post_title'  => $name,
			)
		);
		Fields::save(
			$id,
			array(
				'email'      => $email,
				'show_email' => $show_email,
			)
		);
		return $id;
	}

	public function test_protect_emails_encodes_every_address(): void {
		$html = Contact::protect_emails( '<p>ana@example.com and <a href="mailto:bo.k+x@mail.example.org">Bo</a></p>' );
		$this->assertStringNotContainsString( 'ana@example.com', $html );
		$this->assertStringNotContainsString( 'bo.k+x@mail.example.org', $html );
		$decoded = rawurldecode( html_entity_decode( $html ) );
		$this->assertSame( '<p>ana@example.com and <a href="mailto:bo.k+x@mail.example.org">Bo</a></p>', $decoded );
	}

	public function test_protect_emails_leaves_other_text_alone(): void {
		$this->assertSame( '<p>No address here.</p>', Contact::protect_emails( '<p>No address here.</p>' ) );
		$this->assertSame( 'Follow @ana and ana@localhost', Contact::protect_emails( 'Follow @ana and ana@localhost' ) );
	}
}
