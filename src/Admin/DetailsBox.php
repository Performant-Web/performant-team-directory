<?php
/**
 * The Details meta box on the member edit screen.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Admin;

use Performant\TeamDirectory\Fields;
use Performant\TeamDirectory\PostType;
use WP_Post;

/**
 * Prints and saves the Details box (SPEC F1, F5, F6, §9). Values go through Fields.
 */
final class DetailsBox {

	public const NONCE_ACTION = 'perfteam_details';
	public const NONCE_FIELD  = 'perfteam_details_nonce';
	public const INPUT        = 'perfteam';
	public const LINK_ROWS    = 6;

	/**
	 * Hook the box.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes_' . PostType::POST_TYPE, array( self::class, 'add' ) );
		add_action( 'save_post_' . PostType::POST_TYPE, array( self::class, 'save' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'cut_bio' ) );
	}

	/**
	 * Register the box.
	 */
	public static function add(): void {
		add_meta_box(
			'perfteam_details',
			__( 'Details', 'performant-team-directory' ),
			array( self::class, 'render' ),
			PostType::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Keep the bio (the excerpt) within its limit.
	 *
	 * @param array<string,mixed> $data Post data about to be saved.
	 * @return array<string,mixed>
	 */
	public static function cut_bio( array $data ): array {
		if ( PostType::POST_TYPE === ( $data['post_type'] ?? '' ) && is_string( $data['post_excerpt'] ?? null ) ) {
			$data['post_excerpt'] = Fields::cut_bio( $data['post_excerpt'] );
		}
		return $data;
	}

	/**
	 * Save the box. Does nothing without a valid nonce and the capability to edit this member.
	 *
	 * @param int $post_id Member ID.
	 */
	public static function save( $post_id ): void {
		$post_id = (int) $post_id;
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) && is_string( $_POST[ self::NONCE_FIELD ] )
			? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Fields::sanitize() cleans every value.
		$raw = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] ) ? wp_unslash( $_POST[ self::INPUT ] ) : array();

		$result = Fields::sanitize( $raw );
		Fields::save( $post_id, $result['values'] );

		if ( array() !== $result['errors'] ) {
			set_transient( self::errors_key( $post_id ), $result['errors'], MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Print the box.
	 *
	 * @param WP_Post $post The member.
	 */
	public static function render( $post ): void {
		$id     = (int) $post->ID;
		$values = Fields::get( $id );
		$errors = self::take_errors( $id );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		self::alt_hint( $id );
		echo '<p class="description">' . esc_html__( "Get each person's agreement before you publish their details.", 'performant-team-directory' ) . '</p>';

		self::text_row( 'role', __( 'Role', 'performant-team-directory' ), $values['role'], 100, 'text', $errors );
		self::text_row( 'email', __( 'Email', 'performant-team-directory' ), $values['email'], 0, 'email', $errors );
		self::check_row( 'show_email', __( 'Show the email on the page', 'performant-team-directory' ), $values['show_email'] );
		self::text_row( 'phone', __( 'Phone', 'performant-team-directory' ), $values['phone'], 30, 'text', $errors );
		self::check_row( 'show_phone', __( 'Show the phone on the page', 'performant-team-directory' ), $values['show_phone'] );

		for ( $i = 0; $i < self::LINK_ROWS; $i++ ) {
			$link = $values['links'][ $i ] ?? array();
			self::link_row( $i, (string) ( $link['label'] ?? '' ), (string) ( $link['url'] ?? '' ) );
		}
	}

	/**
	 * Transient key for a user's field errors on one member.
	 *
	 * @param int $post_id Member ID.
	 */
	private static function errors_key( int $post_id ): string {
		return 'perfteam_errors_' . get_current_user_id() . '_' . $post_id;
	}

	/**
	 * Read and delete the saved field errors.
	 *
	 * @param int $post_id Member ID.
	 * @return array<string,string>
	 */
	private static function take_errors( int $post_id ): array {
		$key    = self::errors_key( $post_id );
		$errors = get_transient( $key );
		if ( false === $errors ) {
			return array();
		}
		delete_transient( $key );
		return is_array( $errors ) ? $errors : array();
	}

	/**
	 * F6: point to the Media Library when the photo has no alt text.
	 *
	 * @param int $post_id Member ID.
	 */
	private static function alt_hint( int $post_id ): void {
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb_id < 1 || '' !== trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) ) ) {
			return;
		}
		$link = get_edit_post_link( $thumb_id );
		if ( ! $link ) {
			return;
		}
		printf(
			'<p class="perfteam-alt-hint"><a href="%s">%s</a></p>',
			esc_url( $link ),
			esc_html__( 'Add alt text in the Media Library', 'performant-team-directory' )
		);
	}

	/**
	 * One labelled text input, with its error beside it.
	 *
	 * @param string               $name   Field name.
	 * @param string               $label  Label.
	 * @param string               $value  Value.
	 * @param int                  $max    Maxlength, 0 for none.
	 * @param string               $type   Input type.
	 * @param array<string,string> $errors Field errors.
	 */
	private static function text_row( string $name, string $label, string $value, int $max, string $type, array $errors ): void {
		$id = 'perfteam-' . $name;
		printf( '<p><label for="%s">%s</label><br />', esc_attr( $id ), esc_html( $label ) );
		printf(
			'<input type="%s" id="%s" name="%s[%s]" value="%s" class="widefat"%s%s />',
			esc_attr( $type ),
			esc_attr( $id ),
			esc_attr( self::INPUT ),
			esc_attr( $name ),
			esc_attr( $value ),
			$max > 0 ? ' maxlength="' . (int) $max . '"' : '',
			isset( $errors[ $name ] ) ? ' aria-describedby="' . esc_attr( $id ) . '-error"' : ''
		);
		if ( isset( $errors[ $name ] ) ) {
			printf( ' <span id="%s-error" class="perfteam-error" role="alert" style="color:#b32d2e">%s</span>', esc_attr( $id ), esc_html( $errors[ $name ] ) );
		}
		echo '</p>';
	}

	/**
	 * One labelled checkbox.
	 *
	 * @param string $name    Field name.
	 * @param string $label   Label.
	 * @param bool   $checked Whether it is on.
	 */
	private static function check_row( string $name, string $label, bool $checked ): void {
		printf(
			'<p><label><input type="checkbox" name="%s[%s]" value="1"%s /> %s</label></p>',
			esc_attr( self::INPUT ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}

	/**
	 * One link row: label and web address.
	 *
	 * @param int    $i     Row number from 0.
	 * @param string $label Label.
	 * @param string $url   Web address.
	 */
	private static function link_row( int $i, string $label, string $url ): void {
		$n = $i + 1;
		printf(
			'<p><label for="perfteam-link-label-%1$d">%2$s</label> <input type="text" id="perfteam-link-label-%1$d" name="%3$s[links][%4$d][label]" value="%5$s" maxlength="40" /> ',
			(int) $n,
			/* translators: %d: link number, 1 to 6. */
			esc_html( sprintf( __( 'Link %d label', 'performant-team-directory' ), $n ) ),
			esc_attr( self::INPUT ),
			(int) $i,
			esc_attr( $label )
		);
		printf(
			'<label for="perfteam-link-url-%1$d">%2$s</label> <input type="url" id="perfteam-link-url-%1$d" name="%3$s[links][%4$d][url]" value="%5$s" class="regular-text" /></p>',
			(int) $n,
			/* translators: %d: link number, 1 to 6. */
			esc_html( sprintf( __( 'Link %d web address', 'performant-team-directory' ), $n ) ),
			esc_attr( self::INPUT ),
			(int) $i,
			esc_attr( $url )
		);
	}
}
