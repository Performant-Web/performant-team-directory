<?php
/**
 * Activation, upgrade, deactivation and uninstall (SPEC §14, F7).
 *
 * @package Performant\TeamDirectory
 */

namespace Performant\TeamDirectory;

/**
 * The plugin's life cycle. The only place that deletes members (SPEC §6.9).
 */
final class Lifecycle {

	private const DETAILS_META = array(
		'perfteam_role',
		'perfteam_email',
		'perfteam_show_email',
		'perfteam_phone',
		'perfteam_show_phone',
		'perfteam_links',
	);

	/**
	 * Upgrade steps, in order: version => callable. Each must be safe to run twice.
	 *
	 * @return array<string, callable>
	 */
	private static function steps(): array {
		return array(
			'0.2.0' => static function (): void {
				// No-op when present; no rewrite flush (the setting starts off).
				add_option( 'perfteam_single_pages', false, '', true );
			},
		);
	}

	/**
	 * Stamp the version. Nothing else is created; no rewrite flush (nothing is public).
	 */
	public static function activate(): void {
		self::maybe_upgrade();
	}

	/**
	 * Deactivation deletes no data (SPEC §14); with member pages on, the stored rewrite rules go so
	 * the team/ rule leaves with the plugin.
	 */
	public static function deactivate(): void {
		if ( get_option( 'perfteam_single_pages', false ) ) {
			delete_option( 'rewrite_rules' );
		}
	}

	/**
	 * Run the upgrade steps and stamp the version when it is missing or older. Reads only the autoloaded option.
	 */
	public static function maybe_upgrade(): void {
		$stored = get_option( 'perfteam_db_version', '' );
		if ( is_string( $stored ) && '' !== $stored && version_compare( $stored, PERFTEAM_VERSION, '>=' ) ) {
			return;
		}
		foreach ( self::steps() as $version => $step ) {
			if ( '' === $stored || version_compare( (string) $stored, $version, '<' ) ) {
				$step();
			}
		}
		update_option( 'perfteam_db_version', PERFTEAM_VERSION, true );
	}

	/**
	 * Uninstall, for this site or every site of a network.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			switch_to_blog( (int) $blog_id );
			self::uninstall_site();
			restore_current_blog();
		}
	}

	/**
	 * Uninstall one site, by that site's own setting.
	 */
	private static function uninstall_site(): void {
		$delete_data = (bool) get_option( 'perfteam_delete_data', false );

		delete_option( 'perfteam_delete_data' );
		delete_option( 'perfteam_single_pages' );
		delete_option( 'perfteam_db_version' );
		self::delete_transients();

		if ( $delete_data ) {
			self::delete_members();
			self::delete_departments();
			foreach ( self::DETAILS_META as $key ) {
				delete_post_meta_by_key( $key );
			}
		}
	}

	/**
	 * Delete every perfteam_ transient (and its timeout) from this site's options table.
	 */
	private static function delete_transients(): void {
		global $wpdb;
		$like = $wpdb->esc_like( 'perfteam_' ) . '%';
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				'\_transient\_' . $like,
				'\_transient\_timeout\_' . $like,
				'\_site\_transient\_' . $like,
				'\_site\_transient\_timeout\_' . $like
			)
		);
	}

	/**
	 * Delete every member in any status. The featured image stays in the Media Library.
	 */
	private static function delete_members(): void {
		global $wpdb;
		// Direct, because the post type may not be registered during uninstall.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'perfteam_member' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * Delete every department and its term links.
	 */
	private static function delete_departments(): void {
		global $wpdb;
		if ( ! taxonomy_exists( 'perfteam_dept' ) ) {
			register_taxonomy( 'perfteam_dept', 'perfteam_member', array( 'public' => false ) );
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'perfteam_dept' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			wp_delete_term( (int) $id, 'perfteam_dept' );
		}
	}
}
