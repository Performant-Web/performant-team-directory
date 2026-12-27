<?php
/**
 * Team Members → Settings: the one setting, and the privacy-policy text.
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory\Admin;

use Performant\TeamDirectory\PostType;

/**
 * F7's checkbox (whether deleting the plugin also deletes the team), saved with the settings API,
 * and the suggested privacy-policy text (SPEC §8 F7, §9, §13; CORE C13).
 */
final class Settings {

	public const OPTION = 'perfteam_delete_data';
	public const SINGLE = 'perfteam_single_pages';
	public const GROUP  = 'perfteam';
	public const SLUG   = 'perfteam-settings';

	/**
	 * Hook in. admin_menu and admin_init fire only in the admin, so nothing here runs for visitors.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_init', array( self::class, 'privacy_text' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( self::class, 'capability' ) );
		add_filter( 'pre_update_option_' . self::OPTION, array( self::class, 'add_without_autoload' ), 10, 2 );
		add_filter( 'pre_update_option_' . self::SINGLE, array( self::class, 'add_autoloaded' ), 10, 2 );
		add_action( 'update_option_' . self::SINGLE, array( self::class, 'rebuild_rewrite_rules' ) );
		add_action( 'add_option_' . self::SINGLE, array( self::class, 'rebuild_rewrite_rules' ) );
	}

	/**
	 * The capability for the screen and the save; `manage_options` unless filtered (SPEC §8).
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to see and save the plugin's setting.
		 *
		 * @param string $capability Default `manage_options`.
		 */
		return (string) apply_filters( 'perfteam_capability', 'manage_options' );
	}

	/**
	 * Team Members → Settings, under the post type's own menu (SPEC §9).
	 */
	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostType::POST_TYPE,
			__( 'Settings', 'performant-team-directory' ),
			__( 'Settings', 'performant-team-directory' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Register the option and its field with the settings API.
	 */
	public static function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP,
			self::SINGLE,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);
		add_settings_section( 'perfteam_member_pages', '', '__return_false', self::SLUG );
		add_settings_field(
			self::SINGLE,
			__( 'Member pages', 'performant-team-directory' ),
			array( self::class, 'single_field' ),
			self::SLUG,
			'perfteam_member_pages'
		);
		add_settings_section( 'perfteam_uninstall', '', '__return_false', self::SLUG );
		add_settings_field(
			self::OPTION,
			__( 'Uninstall', 'performant-team-directory' ),
			array( self::class, 'field' ),
			self::SLUG,
			'perfteam_uninstall'
		);
	}

	/**
	 * On the first save, create the option with autoload off; update_option() would add it autoloaded
	 * (SPEC §9 data table, §14: activation creates only the version stamp).
	 *
	 * @param mixed $value     The sanitised new value.
	 * @param mixed $old_value The stored value, or the default when there is none.
	 * @return mixed
	 */
	public static function add_without_autoload( $value, $old_value ) {
		if ( null === self::stored() ) {
			add_option( self::OPTION, $value, '', false );
			return $old_value; // Unchanged, so update_option() stops here.
		}
		return $value;
	}

	/**
	 * On the first save, create the option autoloaded: it is read on every request (SPEC §9 v0.2).
	 *
	 * @param mixed $value     The sanitised new value.
	 * @param mixed $old_value The stored value, or the default when there is none.
	 * @return mixed
	 */
	public static function add_autoloaded( $value, $old_value ) {
		$sentinel = new \stdClass();
		$stored   = get_option( self::SINGLE, $sentinel );
		if ( $sentinel === $stored ) {
			if ( $value ) { // Off is the default; the upgrade step creates the option.
				add_option( self::SINGLE, $value, '', true );
			}
			return $old_value; // Unchanged, so update_option() stops here.
		}
		return $value;
	}

	/**
	 * Empty the stored rewrite rules; WordPress rebuilds them once on the next request, after the
	 * post type is registered with the new value. Nothing to do when the option is first added off.
	 *
	 * @param mixed $first The old value (update) or the option name (add).
	 * @param mixed $value The new value (update only).
	 */
	public static function rebuild_rewrite_rules( $first = null, $value = true ): void {
		if ( current_action() === 'add_option_' . self::SINGLE && ! $value ) {
			return;
		}
		delete_option( 'rewrite_rules' );
	}

	/**
	 * The raw stored value, or null when the option does not exist.
	 *
	 * @return mixed
	 */
	private static function stored() {
		$sentinel = new \stdClass();
		$value    = get_option( self::OPTION, $sentinel );
		return $sentinel === $value ? null : $value;
	}

	/**
	 * The checkbox and its one line of description.
	 */
	public static function field(): void {
		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%1$s" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (bool) get_option( self::OPTION, false ), true, false ),
			esc_html__( 'When the plugin is deleted, also delete the team members, departments and settings', 'performant-team-directory' ),
			esc_html__( 'Photos stay in the Media Library.', 'performant-team-directory' )
		);
	}

	/**
	 * The member-page checkbox and its one line of description.
	 */
	public static function single_field(): void {
		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%1$s" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::SINGLE ),
			checked( (bool) get_option( self::SINGLE, false ), true, false ),
			esc_html__( 'Give each member a page of their own', 'performant-team-directory' ),
			esc_html__( 'Each published member gets an address under /team/. Drafts, private and password-protected members stay hidden.', 'performant-team-directory' )
		);
	}

	/**
	 * The screen. WordPress itself refuses users without the capability before this runs.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'performant-team-directory' ) . '</h1>';
		settings_errors(); // WordPress prints "Settings saved." itself only under the Settings menu.
		echo '<form action="options.php" method="post">';
		settings_fields( self::GROUP );
		do_settings_sections( self::SLUG );
		submit_button();
		echo '</form></div>';
	}

	/**
	 * The suggested privacy-policy text (CORE C13, SPEC §13).
	 */
	public static function privacy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'Performant Team Directory', wp_kses_post( wpautop( self::privacy_policy(), false ) ) );
	}

	/**
	 * The privacy text itself.
	 */
	public static function privacy_policy(): string {
		return __( "This site's team page shows the names, photos, roles and, where each person has agreed, the email addresses, phone numbers and web links of our staff. The Performant Team Directory plugin collects nothing from visitors: no cookies, no forms, no counters.", 'performant-team-directory' );
	}
}
