<?php
/**
 * The department filter: plain links, no script (SPEC F4).
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

/**
 * Reads the department from the address and builds the filter navigation.
 */
final class Filter {

	public const PARAM = 'perfteam_dept';

	/**
	 * The requested department slug, or '' for all (also for anything unknown).
	 */
	public static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public, read-only filter; no state changes.
		if ( ! isset( $_GET[ self::PARAM ] ) || ! is_string( $_GET[ self::PARAM ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = sanitize_title( wp_unslash( $_GET[ self::PARAM ] ) );
		if ( '' === $slug ) {
			return '';
		}
		foreach ( Query::departments_with_members() as $term ) {
			if ( $term->slug === $slug ) {
				return $slug;
			}
		}
		return '';
	}

	/**
	 * The `<nav>` HTML, or '' when no department has members.
	 *
	 * @param string $current The current department slug, '' for all.
	 */
	public static function nav( string $current ): string {
		$departments = Query::departments_with_members();
		if ( ! $departments ) {
			return '';
		}

		$base  = self::base_url();
		$items = array(
			self::item( __( 'All', 'performant-team-directory' ) . ' (' . self::total() . ')', $base, '' === $current ),
		);
		foreach ( $departments as $term ) {
			$items[] = self::item(
				$term->name . ' (' . (int) $term->count . ')',
				add_query_arg( self::PARAM, $term->slug, $base ),
				$term->slug === $current
			);
		}

		return '<nav class="perfteam-filter" aria-label="' . esc_attr__( 'Filter by department', 'performant-team-directory' ) . '"><ul>'
			. implode( '', $items ) . '</ul></nav>';
	}

	/**
	 * One list item: a link, or a span for the current one.
	 *
	 * @param string $label      Already includes the count.
	 * @param string $url        Link address.
	 * @param bool   $is_current Whether it is the current item.
	 */
	private static function item( string $label, string $url, bool $is_current ): string {
		if ( $is_current ) {
			return '<li><span aria-current="page">' . esc_html( $label ) . '</span></li>';
		}
		return '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
	}

	/**
	 * The page's own address without our parameter.
	 */
	private static function base_url(): string {
		$url = is_singular() ? get_permalink() : false;
		if ( ! is_string( $url ) || '' === $url ) {
			// Not add_query_arg( null, null ): core indexes an array with null there, deprecated in PHP 8.5.
			$request = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$url     = home_url( $request );
		}
		return remove_query_arg( self::PARAM, $url );
	}

	/**
	 * Distinct published, unprotected members.
	 */
	private static function total(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One count; core's count includes protected members.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_password = ''",
				PostType::POST_TYPE
			)
		);
	}
}
