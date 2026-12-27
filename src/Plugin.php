<?php
/**
 * Plugin entry point.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		PostType::init();
		Admin\DetailsBox::init();
		Admin\Columns::init();
		if ( is_admin() ) {
			Admin\Settings::init();
		}
		Render\Block::init();
		Shortcode::init();
		Single::init();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfteam_loaded' );
	}
}
