<?php
/**
 * A member's details: role, email, phone and links.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

/**
 * Reads, sanitises and saves the details meta (SPEC F1, F5, §6.7). Registers no hooks.
 *
 * The keys are deliberately not registered with show_in_rest, so the REST API never exposes them.
 */
final class Fields {

	public const ROLE       = 'perfteam_role';
	public const EMAIL      = 'perfteam_email';
	public const SHOW_EMAIL = 'perfteam_show_email';
	public const PHONE      = 'perfteam_phone';
	public const SHOW_PHONE = 'perfteam_show_phone';
	public const LINKS      = 'perfteam_links';

	private const MAX_ROLE      = 100;
	private const MAX_PHONE     = 30;
	private const MAX_LABEL     = 40;
	private const MAX_LINKS     = 6;
	private const MAX_BIO       = 300;
	private const LINK_PROTOCOL = array( 'http', 'https' );

	/**
	 * Clean raw input.
	 *
	 * @param array<string,mixed> $raw Raw values, usually from a form.
	 * @return array{values: array<string,mixed>, errors: array<string,string>}
	 */
	public static function sanitize( array $raw ): array {
		$errors    = array();
		$raw_email = isset( $raw['email'] ) && is_scalar( $raw['email'] ) ? (string) $raw['email'] : '';
		$email     = sanitize_email( $raw_email );

		if ( '' !== trim( $raw_email ) && ! is_email( $email ) ) {
			$email           = '';
			$errors['email'] = __( 'That is not an email address', 'performant-team-directory' );
		}

		$values = array(
			'role'       => self::text( $raw['role'] ?? '', self::MAX_ROLE ),
			'email'      => $email,
			'show_email' => ! empty( $raw['show_email'] ),
			'phone'      => self::text( $raw['phone'] ?? '', self::MAX_PHONE ),
			'show_phone' => ! empty( $raw['show_phone'] ),
			'links'      => self::links( $raw['links'] ?? array() ),
		);

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Save sanitised values.
	 *
	 * @param int                 $post_id Member ID.
	 * @param array<string,mixed> $values  Output of sanitize()['values'].
	 */
	public static function save( int $post_id, array $values ): void {
		$values = array_merge( self::defaults(), $values );

		self::store( $post_id, self::ROLE, $values['role'] );
		self::store( $post_id, self::EMAIL, $values['email'] );
		self::store( $post_id, self::PHONE, $values['phone'] );
		self::store( $post_id, self::SHOW_EMAIL, $values['show_email'] ? '1' : '' );
		self::store( $post_id, self::SHOW_PHONE, $values['show_phone'] ? '1' : '' );
		self::store( $post_id, self::LINKS, $values['links'] );
	}

	/**
	 * Read all six values, with defaults.
	 *
	 * @param int $post_id Member ID.
	 * @return array<string,mixed>
	 */
	public static function get( int $post_id ): array {
		$links = get_post_meta( $post_id, self::LINKS, true );

		return array(
			'role'       => (string) get_post_meta( $post_id, self::ROLE, true ),
			'email'      => (string) get_post_meta( $post_id, self::EMAIL, true ),
			'show_email' => '1' === get_post_meta( $post_id, self::SHOW_EMAIL, true ),
			'phone'      => (string) get_post_meta( $post_id, self::PHONE, true ),
			'show_phone' => '1' === get_post_meta( $post_id, self::SHOW_PHONE, true ),
			'links'      => is_array( $links ) ? array_values( $links ) : array(),
		);
	}

	/**
	 * Cut a bio to the excerpt limit.
	 *
	 * @param string $bio The bio.
	 */
	public static function cut_bio( string $bio ): string {
		return mb_substr( $bio, 0, self::MAX_BIO );
	}

	/**
	 * The default values.
	 *
	 * @return array<string,mixed>
	 */
	private static function defaults(): array {
		return array(
			'role'       => '',
			'email'      => '',
			'show_email' => false,
			'phone'      => '',
			'show_phone' => false,
			'links'      => array(),
		);
	}

	/**
	 * Plain text, cut to a length.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum characters.
	 */
	private static function text( $value, int $max ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return mb_substr( sanitize_text_field( (string) $value ), 0, $max );
	}

	/**
	 * Clean a list of label and url pairs; drop those without a safe address; keep the first six.
	 *
	 * @param mixed $raw Raw list.
	 * @return array<int,array{label:string,url:string}>
	 */
	private static function links( $raw ): array {
		$links = array();
		if ( ! is_array( $raw ) ) {
			return $links;
		}
		foreach ( $raw as $pair ) {
			if ( ! is_array( $pair ) || ! isset( $pair['url'] ) || ! is_string( $pair['url'] ) ) {
				continue;
			}
			$url = esc_url_raw( trim( $pair['url'] ), self::LINK_PROTOCOL );
			if ( '' === $url ) {
				continue;
			}
			$links[] = array(
				'label' => self::text( $pair['label'] ?? '', self::MAX_LABEL ),
				'url'   => $url,
			);
			if ( count( $links ) >= self::MAX_LINKS ) {
				break;
			}
		}
		return $links;
	}

	/**
	 * Store a value, or delete the key when it is empty.
	 *
	 * @param int    $post_id Member ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 */
	private static function store( int $post_id, string $key, $value ): void {
		if ( $post_id < 1 ) {
			return;
		}
		if ( '' === $value || array() === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, $value );
	}
}
