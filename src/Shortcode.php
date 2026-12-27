<?php
/**
 * The [perfteam_directory] shortcode.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

/**
 * Turns shortcode attributes into the block's attributes and prints what the block prints (SPEC F10).
 */
final class Shortcode {

	private const TAG = 'perfteam_directory';

	private const NAMES = array(
		'layout'        => 'layout',
		'columns'       => 'columns',
		'department'    => 'department',
		'order_by'      => 'orderBy',
		'show_bio'      => 'showBio',
		'show_contact'  => 'showContact',
		'show_filter'   => 'showFilter',
		'heading_level' => 'headingLevel',
		'link_to_page'  => 'linkToPage',
	);

	private const BOOLEANS = array( 'showBio', 'showContact', 'showFilter', 'linkToPage' );

	/**
	 * Register the shortcode. Nothing else, so a page without it adds no query.
	 */
	public static function init(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * The shortcode's output.
	 *
	 * @param array<string,mixed>|string $atts    Attributes as written.
	 * @param string|null                $content Unused.
	 * @param string                     $tag     Unused.
	 */
	public static function render( $atts = array(), $content = '', $tag = '' ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed,Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Fixed by the shortcode callback signature.
		$mapped = self::map( is_array( $atts ) ? $atts : array() );

		/**
		 * Filters the block attributes made from a shortcode's attributes.
		 *
		 * @param array<string,mixed> $attributes Block attributes (camelCase).
		 */
		$filtered = apply_filters( 'perfteam_shortcode_attributes', $mapped );
		$clean    = Render\Block::clean( $filtered );

		$html = Render\Block::render_for( $clean, false );
		if ( '' === $html && self::can_see_hint() && ! Query::members()['posts'] ) {
			return '<p class="perfteam__note">' . esc_html__( 'No team members yet', 'performant-team-directory' ) . '</p>';
		}
		return $html;
	}

	/**
	 * Shortcode attributes to block attributes; unusable booleans are dropped.
	 *
	 * @param array<string,mixed> $atts Attributes as written.
	 * @return array<string,mixed>
	 */
	private static function map( array $atts ): array {
		$out = array();
		foreach ( self::NAMES as $from => $to ) {
			if ( ! isset( $atts[ $from ] ) || ! is_scalar( $atts[ $from ] ) ) {
				continue;
			}
			$value = (string) $atts[ $from ];
			if ( in_array( $to, self::BOOLEANS, true ) ) {
				$flag = strtolower( trim( $value ) );
				if ( in_array( $flag, array( '1', 'yes', 'true' ), true ) ) {
					$out[ $to ] = true;
				} elseif ( in_array( $flag, array( '0', 'no', 'false' ), true ) ) {
					$out[ $to ] = false;
				}
				continue;
			}
			$out[ $to ] = $value;
		}
		return $out;
	}

	/**
	 * Whether the visitor may see the empty-state hint.
	 */
	private static function can_see_hint(): bool {
		$id = get_the_ID();
		return $id && current_user_can( 'edit_post', $id );
	}
}
