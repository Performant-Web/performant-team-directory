<?php
/**
 * A page for each member (SPEC F11).
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

use Performant\TeamDirectory\Render\Card;
use WP_Post;

/**
 * Shows a published member on their own page, and 404s everything else. Does nothing while the setting is off.
 */
final class Single {

	private const STYLE_HANDLE = 'performant-team-directory-style';

	/**
	 * Hook in, only when the setting is on.
	 */
	public static function init(): void {
		if ( ! get_option( 'perfteam_single_pages', false ) ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'guard' ), 1 );
		add_filter( 'old_slug_redirect_post_id', array( __CLASS__, 'old_slug_target' ) );
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * 404 a member who is not published, or has a password, unless the user can edit them.
	 */
	public static function guard(): void {
		global $wp_query;
		if ( ! is_singular( PostType::POST_TYPE ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( self::may_show( $post ) ) {
			return;
		}
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Core sends a renamed member's old address to the member's page. Only a member the visitor may see
	 * is a target: a hidden one gives no redirect, so the old address stays a 404 (F11, §6.6).
	 *
	 * @param int $id The post core found by its old slug.
	 * @return int The post to redirect to, or 0 for none.
	 */
	public static function old_slug_target( $id ): int {
		$post = get_post( (int) $id );
		if ( ! $post instanceof WP_Post || PostType::POST_TYPE !== $post->post_type ) {
			return (int) $id;
		}
		return self::may_show( $post ) ? (int) $id : 0;
	}

	/**
	 * Whether a visitor may see this member: published, no password, or the user may edit it.
	 *
	 * @param WP_Post $post The member.
	 */
	private static function may_show( WP_Post $post ): bool {
		return ( 'publish' === $post->post_status && '' === $post->post_password ) || current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Replace the content with the member's page.
	 *
	 * The content has already been through WordPress's own the_content filters (this runs at 20), so the
	 * long bio is taken from it as it is, never by applying the filter again.
	 *
	 * @param string $content The content so far.
	 * @return string
	 */
	public static function content( $content ): string {
		$content = (string) $content;
		if ( ! is_singular( PostType::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return $content;
		}
		$long_bio = '' !== trim( $post->post_content ) ? wp_kses_post( $content ) : '';
		return Card::page( $post, $long_bio );
	}

	/**
	 * The stylesheet, on a member's page only. No script.
	 */
	public static function enqueue(): void {
		if ( is_singular( PostType::POST_TYPE ) ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}
}
