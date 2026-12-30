<?php
/**
 * One member's markup.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Render;

use Performant\TeamDirectory\Contact;
use Performant\TeamDirectory\Fields;
use WP_Post;

/**
 * Builds one member's `<li>` (SPEC F3, F6, F8, §6.2, §6.4). Prints no structured data and no ids.
 */
final class Card {

	public const IMAGE_SIZE = 'perfteam_photo';

	/**
	 * Register the 480 x 480 hard-cropped photo size.
	 */
	public static function register_image_size(): void {
		add_image_size( self::IMAGE_SIZE, 480, 480, true );
	}

	/**
	 * The member's `<li>`.
	 *
	 * @param WP_Post             $member     The member.
	 * @param array<string,mixed> $attributes Block attributes (headingLevel, showBio, showContact).
	 * @param int                 $index      Position in the list, from 0.
	 */
	public static function render( WP_Post $member, array $attributes, int $index ): string {
		unset( $index );
		$id     = (int) $member->ID;
		$level  = isset( $attributes['headingLevel'] ) ? max( 2, min( 4, (int) $attributes['headingLevel'] ) ) : 3;
		$name   = get_the_title( $member );
		$fields = self::fields( $id );

		ob_start();
		do_action( 'perfteam_before_member', $id );
		$before = (string) ob_get_clean();

		ob_start();
		do_action( 'perfteam_after_member', $id );
		$after = (string) ob_get_clean();

		$html  = '<li class="perfteam__member">' . $before . self::photo( $id );
		$html .= '<h' . $level . ' class="perfteam__name">' . self::name( $member, $name, $attributes ) . '</h' . $level . '>';
		$role  = isset( $fields['role'] ) ? (string) $fields['role'] : '';
		if ( '' !== $role ) {
			$html .= '<p class="perfteam__role">' . esc_html( $role ) . '</p>';
		}
		$bio = Fields::cut_bio( trim( (string) $member->post_excerpt ) );
		if ( ! empty( $attributes['showBio'] ) && '' !== $bio ) {
			$html .= '<p class="perfteam__bio">' . esc_html( $bio ) . '</p>';
		}
		$html .= self::contact( $fields, ! empty( $attributes['showContact'] ), $name );

		return $html . $after . '</li>';
	}

	/**
	 * The name, linked to the member's page when the block asks and the site has member pages.
	 *
	 * @param WP_Post             $member     The member.
	 * @param string              $name       The member's name.
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	private static function name( WP_Post $member, string $name, array $attributes ): string {
		if ( true !== ( $attributes['linkToPage'] ?? false ) || ! get_option( 'perfteam_single_pages', false ) ) {
			return esc_html( $name );
		}
		return '<a class="perfteam__link" href="' . esc_url( (string) get_permalink( $member ) ) . '">' . esc_html( $name ) . '</a>';
	}

	/**
	 * The member's own page body: photo, role, bio, departments, contact. No name; the theme prints the title.
	 *
	 * @param WP_Post $member   The member.
	 * @param string  $long_bio The long bio, already filtered, escaped and with emails encoded (Single::content()); '' for the excerpt.
	 */
	public static function page( WP_Post $member, string $long_bio = '' ): string {
		$id     = (int) $member->ID;
		$fields = self::fields( $id );

		ob_start();
		do_action( 'perfteam_before_member', $id );
		$before = (string) ob_get_clean();

		ob_start();
		do_action( 'perfteam_after_member', $id );
		$after = (string) ob_get_clean();

		$html = '<div class="perfteam perfteam--page">' . $before . self::photo( $id );
		$role = isset( $fields['role'] ) ? (string) $fields['role'] : '';
		if ( '' !== $role ) {
			$html .= '<p class="perfteam__role">' . esc_html( $role ) . '</p>';
		}
		$html .= self::page_bio( $member, $long_bio );
		$terms = get_the_terms( $id, 'perfteam_dept' );
		$names = is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
		if ( $names ) {
			$html .= '<p class="perfteam__departments">' . esc_html( implode( ', ', $names ) ) . '</p>';
		}
		$html .= self::contact( $fields, true, get_the_title( $member ) );

		return $html . $after . '</div>';
	}

	/**
	 * The page's bio: the long bio when there is one, else the excerpt as on the card, else ''.
	 *
	 * @param WP_Post $member   The member.
	 * @param string  $long_bio Safe HTML of the long bio, or ''.
	 */
	private static function page_bio( WP_Post $member, string $long_bio ): string {
		if ( '' !== trim( $long_bio ) ) {
			return '<div class="perfteam__bio perfteam__bio--long">' . $long_bio . '</div>';
		}
		$bio = Fields::cut_bio( trim( (string) $member->post_excerpt ) );
		return '' === $bio ? '' : '<p class="perfteam__bio">' . esc_html( $bio ) . '</p>';
	}

	/**
	 * The member's fields after the owner's switches, and after the developer filter.
	 *
	 * @param int $id Member ID.
	 * @return array<string,mixed>
	 */
	private static function fields( int $id ): array {
		$fields = Fields::get( $id );
		$show   = array( ! empty( $fields['show_email'] ), ! empty( $fields['show_phone'] ) );
		if ( ! $show[0] ) {
			$fields['email'] = '';
		}
		if ( ! $show[1] ) {
			$fields['phone'] = '';
		}

		$filtered = apply_filters( 'perfteam_member_fields', $fields, $id );
		$filtered = is_array( $filtered ) ? $filtered : $fields;

		// A filter can change what is shown, never reveal what the owner switched off.
		$filtered['show_email'] = $show[0] && ! empty( $filtered['show_email'] );
		$filtered['show_phone'] = $show[1] && ! empty( $filtered['show_phone'] );

		return $filtered;
	}

	/**
	 * The contact list, or ''.
	 *
	 * @param array<string,mixed> $fields       Member fields.
	 * @param bool                $show_contact The block's showContact switch.
	 * @param string              $name         The member's name.
	 */
	private static function contact( array $fields, bool $show_contact, string $name ): string {
		$items = Contact::items( $fields, $show_contact, $name );
		if ( ! $items ) {
			return '';
		}
		$html = '<ul class="perfteam__contact">';
		foreach ( $items as $item ) {
			$html .= '<li class="perfteam__' . esc_attr( $item['type'] ) . '">' . $item['html'] . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * The photo, or '' when there is none.
	 *
	 * @param int $id Member ID.
	 */
	private static function photo( int $id ): string {
		$thumb = (int) get_post_thumbnail_id( $id );
		if ( ! $thumb ) {
			return '';
		}
		$alt  = (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true );
		$attr = array(
			'class' => 'perfteam__photo',
			'alt'   => $alt,
		);
		return wp_get_attachment_image( $thumb, self::IMAGE_SIZE, false, $attr );
	}
}
