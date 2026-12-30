<?php
/**
 * The member post type and the department taxonomy.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Registers `perfteam_member` and `perfteam_dept` (SPEC §9), and keeps the REST API to published members' public basics (§6.6).
 */
final class PostType {

	public const POST_TYPE = 'perfteam_member';
	public const TAXONOMY  = 'perfteam_dept';

	/**
	 * The only fields a visitor gets from the REST API.
	 */
	private const PUBLIC_FIELDS = array( 'id', 'title', 'excerpt', 'content', 'featured_media', 'menu_order', self::TAXONOMY );

	/**
	 * Hook in.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'rest_' . self::POST_TYPE . '_query', array( __CLASS__, 'rest_query' ), 10, 1 );
		add_filter( 'rest_prepare_' . self::POST_TYPE, array( __CLASS__, 'rest_prepare' ), 10, 1 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'guard_protected_single' ), 10, 3 );
	}

	/**
	 * Register the post type and the taxonomy.
	 */
	public static function register(): void {
		$single = (bool) get_option( 'perfteam_single_pages', false );
		$base   = sanitize_title( (string) apply_filters( 'perfteam_single_base', 'team' ) );
		$base   = '' === $base ? 'team' : $base;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Team Members', 'performant-team-directory' ),
					'singular_name'      => __( 'Team Member', 'performant-team-directory' ),
					'add_new_item'       => __( 'Add team member', 'performant-team-directory' ),
					'edit_item'          => __( 'Edit team member', 'performant-team-directory' ),
					'new_item'           => __( 'New team member', 'performant-team-directory' ),
					'view_item'          => __( 'View team member', 'performant-team-directory' ),
					'search_items'       => __( 'Search team members', 'performant-team-directory' ),
					'not_found'          => __( 'No members found', 'performant-team-directory' ),
					'not_found_in_trash' => __( 'No members found in the trash', 'performant-team-directory' ),
					'all_items'          => __( 'All team members', 'performant-team-directory' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_admin_bar'   => false, // SPEC §9: no admin-bar item.
				'show_in_rest'        => true,
				'publicly_queryable'  => $single,
				'query_var'           => $single,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => $single ? array(
					'slug'       => $base,
					'with_front' => false,
					'feeds'      => false,
					'pages'      => false,
				) : false,
				'capability_type'     => 'post',
				'menu_icon'           => 'dashicons-groups',
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ),
			)
		);

		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Departments', 'performant-team-directory' ),
					'singular_name' => __( 'Department', 'performant-team-directory' ),
					'menu_name'     => __( 'Departments', 'performant-team-directory' ),
				),
				'hierarchical'      => false,
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => false,
			)
		);
	}

	/**
	 * Visitors never get password-protected members.
	 *
	 * @param array<string, mixed> $args WP_Query arguments.
	 * @return array<string, mixed>
	 */
	public static function rest_query( array $args ): array {
		if ( ! current_user_can( 'edit_posts' ) ) {
			$args['has_password'] = false;
		}
		return $args;
	}

	/**
	 * Refuse a password-protected member on the single-item route for a visitor.
	 *
	 * The collection route is already filtered by rest_query(). The single route is not, so
	 * a visitor gets the same 404 as for a missing id, and cannot tell the two apart.
	 *
	 * @param mixed           $response The response so far, or null.
	 * @param mixed           $handler  The matched route handler.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public static function guard_protected_single( $response, $handler, $request ) {
		if ( null !== $response || 'GET' !== $request->get_method() || current_user_can( 'edit_posts' ) ) {
			return $response;
		}
		if ( ! preg_match( '#^/wp/v2/' . self::POST_TYPE . '/(\d+)$#', $request->get_route(), $matches ) ) {
			return $response;
		}
		$post = get_post( (int) $matches[1] );
		if ( $post && self::POST_TYPE === $post->post_type && '' !== $post->post_password ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'performant-team-directory' ), array( 'status' => 404 ) );
		}
		return $response;
	}

	/**
	 * Trim a visitor's response to the public basics.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return WP_REST_Response
	 */
	public static function rest_prepare( WP_REST_Response $response ): WP_REST_Response {
		if ( current_user_can( 'edit_posts' ) ) {
			return $response;
		}
		$data = array_intersect_key( (array) $response->get_data(), array_flip( self::PUBLIC_FIELDS ) );
		if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
			$data['content'] = self::public_content( $data['content'] );
		}
		$response->set_data( $data );
		foreach ( array_keys( $response->get_links() ) as $rel ) {
			if ( ! in_array( $rel, array( 'self', 'collection' ), true ) ) {
				$response->remove_link( $rel );
			}
		}
		return $response;
	}

	/**
	 * The long bio as a visitor gets it: the rendered HTML with every email address encoded (SPEC §6.1), nothing raw.
	 *
	 * @param array<string, mixed> $content The response's content field.
	 * @return array{rendered: string, protected: bool}
	 */
	private static function public_content( array $content ): array {
		return array(
			'rendered'  => Contact::protect_emails( (string) ( $content['rendered'] ?? '' ) ),
			'protected' => ! empty( $content['protected'] ),
		);
	}
}
