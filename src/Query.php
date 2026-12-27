<?php
/**
 * The one member query the block and the filter use.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

use WP_Post;
use WP_Query;
use WP_Term;

/**
 * Published, unprotected members only, whoever is looking (SPEC §6.6).
 */
final class Query {

	private const DEFAULT_CAP = 100;

	/**
	 * Members in the requested order.
	 *
	 * @param array{department?: string, orderBy?: string} $args `department` is a slug or '' for all; `orderBy` is `manual`, `name` or `random`.
	 * @return array{posts: WP_Post[], cut: bool}
	 */
	public static function members( array $args = array() ): array {
		$department = isset( $args['department'] ) ? (string) $args['department'] : '';
		$order_by   = isset( $args['orderBy'] ) ? (string) $args['orderBy'] : 'manual';
		$cap        = self::cap();

		$query_args = array(
			'post_type'              => PostType::POST_TYPE,
			'orderby'                => self::orderby( $order_by ),
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
		);

		if ( '' !== $department ) {
			$clause = self::department_clause( $department );
			if ( null === $clause ) {
				return array(
					'posts' => array(),
					'cut'   => false,
				);
			}
			$query_args['tax_query'] = array( $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One indexed lookup by department.
		}

		/**
		 * Filters the member query arguments. Status, password and cap are enforced again afterwards.
		 *
		 * @param array $query_args The WP_Query arguments.
		 * @param array $args       What the caller asked for.
		 */
		$query_args = apply_filters( 'perfteam_query_args', $query_args, $args );

		$query_args['post_type']      = PostType::POST_TYPE;
		$query_args['post_status']    = 'publish';
		$query_args['has_password']   = false;
		$query_args['posts_per_page'] = $cap + 1;
		$query_args['no_found_rows']  = true;
		unset( $query_args['post_password'], $query_args['perm'], $query_args['p'], $query_args['page_id'], $query_args['name'], $query_args['pagename'], $query_args['fields'] );

		// Core fetches the IDs, then the rows again. We read the rows once (a changed request stops the
		// split, no cache_results stops the re-fetch) and prime the caches ourselves (SPEC §10's budget).
		$query_args['cache_results'] = false;

		$one_query = static fn( string $request ): string => $request . ' /* perfteam */';
		add_filter( 'posts_request', $one_query );

		$query = new WP_Query( $query_args );
		remove_filter( 'posts_request', $one_query );

		/**
		 * Full rows: `fields` is unset above.
		 *
		 * @var WP_Post[] $posts
		 */
		$posts = (array) $query->posts;
		$cut   = count( $posts ) > $cap;
		$posts = array_slice( $posts, 0, $cap );

		if ( $posts ) {
			$ids = wp_list_pluck( $posts, 'ID' );
			update_post_cache( $posts );
			update_meta_cache( 'post', $ids );
			update_object_term_cache( $ids, PostType::POST_TYPE );
			$query->posts = $posts;
			update_post_thumbnail_cache( $query );
		}

		return array(
			'posts' => $posts,
			'cut'   => $cut,
		);
	}

	/**
	 * The `orderby` argument. Random is MySQL RAND(), so the LIMIT applies after the shuffle.
	 *
	 * @param string $order_by `manual`, `name` or `random`.
	 * @return string|array<string,string>
	 */
	private static function orderby( string $order_by ) {
		if ( 'random' === $order_by ) {
			return 'rand';
		}
		if ( 'name' === $order_by ) {
			return array(
				'title' => 'ASC',
				'ID'    => 'ASC',
			);
		}
		return array(
			'menu_order' => 'ASC',
			'title'      => 'ASC',
			'ID'         => 'ASC',
		);
	}

	/**
	 * The tax query for one department, matched by ID. Core drops the slug `0` as falsy, so a slug clause would match nothing.
	 *
	 * @param string $department The department slug.
	 * @return array<string,mixed>|null Null when no department has that slug.
	 */
	private static function department_clause( string $department ): ?array {
		$term = get_term_by( 'slug', $department, PostType::TAXONOMY );
		if ( ! $term instanceof \WP_Term || $term->slug !== $department ) {
			return null;
		}
		return array(
			'taxonomy' => PostType::TAXONOMY,
			'field'    => 'term_id',
			'terms'    => array( (int) $term->term_id ),
		);
	}

	/**
	 * Departments with at least one published, unprotected member, by name, each with its member count.
	 *
	 * @return WP_Term[]
	 */
	public static function departments_with_members(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One grouped count; core's term count includes protected members.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, COUNT(DISTINCT p.ID) AS members
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''
				GROUP BY tt.term_id",
				PostType::TAXONOMY,
				PostType::POST_TYPE
			)
		);

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row->term_id ] = (int) $row->members;
		}
		if ( ! $counts ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => PostType::TAXONOMY,
				'include'    => array_keys( $counts ),
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}

		foreach ( $terms as $term ) {
			$term->count = $counts[ $term->term_id ];
		}
		return $terms;
	}

	/**
	 * The most members one list shows, 1 to 500.
	 */
	private static function cap(): int {
		/**
		 * Filters the most members one list shows.
		 *
		 * @param int $cap Default 100; clamped to 1–500.
		 */
		$cap = (int) apply_filters( 'perfteam_max_members', self::DEFAULT_CAP );
		return max( 1, min( 500, $cap ) );
	}
}
