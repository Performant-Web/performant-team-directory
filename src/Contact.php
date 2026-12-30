<?php
/**
 * Contact markup for one member.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

/**
 * Builds the email, phone and link items for a card (SPEC F5, §6.1, §6.2, §6.7). Registers no hooks.
 */
final class Contact {

	private const PROTOCOLS = array( 'http', 'https' );

	/**
	 * An email address typed into text, such as the long bio.
	 */
	private const EMAIL_PATTERN = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/';

	/**
	 * Encode every email address in a piece of HTML, in text and in `mailto:` addresses (SPEC §6.1, P5).
	 *
	 * The `@` is always encoded by antispambot(), so no address is left plain in the page source.
	 *
	 * @param string $html HTML that may hold email addresses.
	 */
	public static function protect_emails( string $html ): string {
		return (string) preg_replace_callback(
			self::EMAIL_PATTERN,
			static function ( array $found ): string {
				return antispambot( $found[0] );
			},
			$html
		);
	}

	/**
	 * The items to print, in the order email, phone, links.
	 *
	 * @param array<string,mixed> $fields       Output of Fields::get().
	 * @param bool                $show_contact The block's showContact switch.
	 * @param string              $member_name  The member's name.
	 * @return list<array{type: string, html: string}>
	 */
	public static function items( array $fields, bool $show_contact, string $member_name ): array {
		if ( ! $show_contact ) {
			return array();
		}

		$items = array();
		$email = self::email( $fields );
		$phone = self::phone( $fields );

		if ( '' !== $email ) {
			$items[] = array(
				'type' => 'email',
				'html' => $email,
			);
		}
		if ( '' !== $phone ) {
			$items[] = array(
				'type' => 'phone',
				'html' => $phone,
			);
		}

		$links = isset( $fields['links'] ) && is_array( $fields['links'] ) ? $fields['links'] : array();
		foreach ( $links as $link ) {
			$html = is_array( $link ) ? self::link( $link, $member_name ) : '';
			if ( '' !== $html ) {
				$items[] = array(
					'type' => 'link',
					'html' => $html,
				);
			}
		}

		return $items;
	}

	/**
	 * The email link, or an empty string.
	 *
	 * @param array<string,mixed> $fields Member fields.
	 */
	private static function email( array $fields ): string {
		$email = isset( $fields['email'] ) ? (string) $fields['email'] : '';
		if ( empty( $fields['show_email'] ) || '' === $email ) {
			return '';
		}

		// Mode 1 hex-encodes every character of the href, so no random draw leaves it plain.
		return '<a href="mailto:' . antispambot( $email, 1 ) . '">' . antispambot( $email ) . '</a>';
	}

	/**
	 * The phone link, or an empty string.
	 *
	 * @param array<string,mixed> $fields Member fields.
	 */
	private static function phone( array $fields ): string {
		$phone = isset( $fields['phone'] ) ? (string) $fields['phone'] : '';
		if ( empty( $fields['show_phone'] ) || '' === $phone ) {
			return '';
		}

		$number = (string) preg_replace( '/(?!^\+)[^0-9]/', '', ltrim( $phone ) );
		if ( '' === $number || '+' === $number ) {
			return '';
		}

		return '<a href="tel:' . esc_attr( $number ) . '">' . esc_html( $phone ) . '</a>';
	}

	/**
	 * One social link, or an empty string when the address is not http(s).
	 *
	 * @param array<string,mixed> $link        A label and url.
	 * @param string              $member_name The member's name.
	 */
	private static function link( array $link, string $member_name ): string {
		$url   = esc_url( isset( $link['url'] ) ? (string) $link['url'] : '', self::PROTOCOLS );
		$label = isset( $link['label'] ) ? (string) $link['label'] : '';
		if ( '' === $url ) {
			return '';
		}

		return '<a href="' . $url . '" rel="noopener noreferrer">' . esc_html( $label )
			. '<span class="screen-reader-text">, ' . esc_html( $member_name ) . '</span></a>';
	}
}
