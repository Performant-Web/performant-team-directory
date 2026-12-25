<?php
/**
 * Contact markup.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Contact;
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
}
