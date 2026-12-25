<?php
/**
 * The member list screen's photo, role and order columns.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Admin;

use Performant\TeamDirectory\Fields;
use Performant\TeamDirectory\PostType;
use WP_Query;

/**
 * Adds the Photo, Role and Order columns to Team Members → All (SPEC F1, F2, §9, §10).
 *
 * The cells read only what WordPress's own list query already loaded, so the screen adds no queries.
 */
final class Columns {

	public const PHOTO = 'perfteam_photo';
	public const ROLE  = 'perfteam_role';
	public const ORDER = 'perfteam_order';

	private const PHOTO_SIZE = 40;

	/**
	 * Hook in.
	 */
	public static function init(): void {
		$post_type = PostType::POST_TYPE;
		add_filter( 'manage_' . $post_type . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . $post_type . '_posts_custom_column', array( self::class, 'render' ), 10, 2 );
		add_filter( 'manage_edit-' . $post_type . '_sortable_columns', array( self::class, 'sortable' ) );
	}

	/**
	 * Place Photo before the name, Role after it, and Order before the date.
	 *
	 * @param array<string,string> $columns The columns WordPress and other plugins have.
	 * @return array<string,string>
	 */
	public static function columns( array $columns ): array {
		$ordered = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$ordered[ self::PHOTO ] = __( 'Photo', 'performant-team-directory' );
			}
			if ( 'date' === $key ) {
				$ordered[ self::ORDER ] = __( 'Order', 'performant-team-directory' );
			}
			$ordered[ $key ] = $label;
			if ( 'title' === $key ) {
				$ordered[ self::ROLE ] = __( 'Role', 'performant-team-directory' );
			}
		}
		return $ordered;
	}

	/**
	 * Print one of our cells.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Member ID.
	 */
	public static function render( string $column, int $post_id ): void {
		if ( self::PHOTO === $column ) {
			self::photo( $post_id );
		} elseif ( self::ROLE === $column ) {
			echo esc_html( Fields::get( $post_id )['role'] );
		} elseif ( self::ORDER === $column ) {
			echo esc_html( (string) get_post_field( 'menu_order', $post_id ) );
		}
	}

	/**
	 * Order sorts by menu_order.
	 *
	 * @param array<string,array{0:string,1:bool}|string> $columns Sortable columns.
	 * @return array<string,array{0:string,1:bool}|string>
	 */
	public static function sortable( array $columns ): array {
		$columns[ self::ORDER ] = array( 'menu_order', false );
		return $columns;
	}

	/**
	 * The thumbnail at the list size, with an empty alt: the name is in the next column.
	 *
	 * @param int $post_id Member ID.
	 */
	private static function photo( int $post_id ): void {
		global $wp_query;
		// The list's own query; WordPress primes thumbnails once, so this is a no-op after the first row.
		if ( $wp_query instanceof WP_Query && is_array( $wp_query->posts ) ) {
			update_post_thumbnail_cache( $wp_query );
		}

		if ( ! has_post_thumbnail( $post_id ) ) {
			return;
		}
		$image = get_the_post_thumbnail(
			$post_id,
			'thumbnail',
			array(
				'alt'    => '',
				'width'  => self::PHOTO_SIZE,
				'height' => self::PHOTO_SIZE,
			)
		);
		echo wp_kses_post( $image );
	}
}
