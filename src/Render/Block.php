<?php
/**
 * The server-rendered Team Directory block.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Render;

use Performant\TeamDirectory\Filter;
use Performant\TeamDirectory\PostType;
use Performant\TeamDirectory\Query;

/**
 * Registers the block and prints it: Query, Filter and Card together (SPEC F3, F4, §6.3).
 */
final class Block {

	private const STYLE_HANDLE = 'performant-team-directory-style';

	private const DEFAULTS = array(
		'layout'       => 'grid',
		'columns'      => 3,
		'department'   => '',
		'orderBy'      => 'manual',
		'showBio'      => true,
		'showContact'  => true,
		'showFilter'   => false,
		'headingLevel' => 3,
		'linkToPage'   => false,
	);

	/**
	 * Hook registration and the photo size.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'dequeue_style' ), 100 );
		add_action( 'after_setup_theme', array( Card::class, 'register_image_size' ) );
	}

	/**
	 * Register the block from assets/block.json.
	 */
	public static function register(): void {
		register_block_type(
			PERFTEAM_DIR . '/assets',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * Classic themes load every block's stylesheet on every page; ours loads only where the block prints.
	 */
	public static function dequeue_style(): void {
		// Block themes render the content before wp_enqueue_scripts fires: a dequeue then would drop the style our render just asked for.
		if ( wp_is_block_theme() ) {
			return;
		}
		wp_dequeue_style( self::STYLE_HANDLE );
	}

	/**
	 * Check every attribute against its list or range; anything else gets the default.
	 *
	 * @param array<string,mixed> $raw Attributes as saved.
	 * @return array<string,mixed>
	 */
	public static function clean( array $raw ): array {
		$a = array_merge( self::DEFAULTS, $raw );

		$a['layout']       = in_array( $a['layout'], array( 'grid', 'list' ), true ) ? $a['layout'] : 'grid';
		$a['orderBy']      = in_array( $a['orderBy'], array( 'manual', 'name', 'random' ), true ) ? $a['orderBy'] : 'manual';
		$a['columns']      = self::in_range( $a['columns'], 1, 5, 3 );
		$a['headingLevel'] = self::in_range( $a['headingLevel'], 2, 4, 3 );
		$a['department']   = is_string( $a['department'] ) ? sanitize_title( $a['department'] ) : '';
		foreach ( array( 'showBio', 'showContact', 'showFilter', 'linkToPage' ) as $key ) {
			$a[ $key ] = is_bool( $a[ $key ] ) ? $a[ $key ] : self::DEFAULTS[ $key ];
		}
		return $a;
	}

	/**
	 * The block's render callback: the page, or the editor's preview.
	 *
	 * @param array<string,mixed> $attributes Saved attributes.
	 */
	public static function render( array $attributes = array() ): string {
		return self::render_for( $attributes, self::is_editor_render() );
	}

	/**
	 * The block's HTML for one context. Internal: not a hook, and not promised to developers.
	 *
	 * @internal
	 * @param array<string,mixed> $attributes Saved attributes.
	 * @param bool                $editor     True for the editor's server-side preview.
	 */
	public static function render_for( array $attributes, bool $editor ): string {
		$a = self::clean( $attributes );

		if ( '' !== $a['department'] && ! term_exists( $a['department'], PostType::TAXONOMY ) ) {
			return $editor ? self::notice( __( 'No department by that name', 'performant-team-directory' ) ) : '';
		}

		$current = $a['showFilter'] ? Filter::current() : (string) $a['department'];
		$result  = Query::members(
			array(
				'department' => $current,
				'orderBy'    => (string) $a['orderBy'],
			)
		);
		if ( ! $result['posts'] ) {
			return $editor ? self::empty_notice() : '';
		}

		$html = $a['showFilter'] ? Filter::nav( $current ) : '';

		$style = 'grid' === $a['layout'] ? ' style="--perfteam-columns:' . (int) $a['columns'] . '"' : '';
		$html .= '<ul class="perfteam perfteam--' . esc_attr( (string) $a['layout'] ) . '"' . $style . '>';
		foreach ( $result['posts'] as $index => $member ) {
			$html .= Card::render( $member, $a, (int) $index );
		}
		$html .= '</ul>';

		if ( $result['cut'] && current_user_can( 'manage_options' ) ) {
			$html .= '<p class="perfteam__note">' . esc_html(
				sprintf(
					/* translators: %d: number of members shown. */
					__( "Showing the first %d team members, in the block's order. Raise the limit with the perfteam_max_members filter.", 'performant-team-directory' ),
					count( $result['posts'] )
				)
			) . '</p>';
		}

		wp_enqueue_style( self::STYLE_HANDLE );

		return '<div ' . self::wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * The block wrapper's attributes, when WordPress is rendering a block.
	 *
	 * The shortcode prints the same markup outside a block. There WordPress 6.8 reads
	 * WP_Block_Supports::$block_to_render['blockName'] on null, a PHP warning on every page with the
	 * shortcode; later versions return '' for it, so this changes no output.
	 */
	private static function wrapper_attributes(): string {
		if ( ! \WP_Block_Supports::$block_to_render ) {
			return '';
		}
		return get_block_wrapper_attributes();
	}

	/**
	 * A whole number in a range, or the default.
	 *
	 * @param mixed $value   Value to check.
	 * @param int   $min     Lowest allowed.
	 * @param int   $max     Highest allowed.
	 * @param int   $fallback Used when out of range.
	 */
	private static function in_range( $value, int $min, int $max, int $fallback ): int {
		if ( ! is_numeric( $value ) || (int) $value != $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Accepts 3 and 3.0.
			return $fallback;
		}
		$value = (int) $value;
		return ( $value >= $min && $value <= $max ) ? $value : $fallback;
	}

	/**
	 * Whether this is the editor's server-side preview by someone who can edit.
	 */
	private static function is_editor_render(): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' );
	}

	/**
	 * The editor's "no members" hint with the Add New link.
	 */
	private static function empty_notice(): string {
		return self::notice(
			esc_html__( 'No team members yet', 'performant-team-directory' )
			. ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . PostType::POST_TYPE ) ) . '">'
			. esc_html__( 'Add a team member', 'performant-team-directory' ) . '</a>',
			true
		);
	}

	/**
	 * An editor-only message.
	 *
	 * @param string $message Text, or HTML when $is_html.
	 * @param bool   $is_html Whether $message is already escaped HTML.
	 */
	private static function notice( string $message, bool $is_html = false ): string {
		return '<p class="perfteam__note">' . ( $is_html ? $message : esc_html( $message ) ) . '</p>';
	}
}
