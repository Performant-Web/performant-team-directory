<?php
/**
 * Uninstall, with the delete-data box off and on, and §6.9.
 *
 * @package Performant\TeamDirectory
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Tests look at the tables directly.

namespace Performant\TeamDirectory\Tests;

use Performant\TeamDirectory\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle::uninstall().
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Make a member with details, a department and a featured image.
	 *
	 * @param string $status Post status.
	 * @return array{0:int,1:int}
	 */
	private function make_member( string $status = 'publish' ): array {
		$id = self::factory()->post->create( array( 'post_type' => 'perfteam_member', 'post_status' => $status ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $id, 'perfteam_role', 'Chef' );
		update_post_meta( $id, 'perfteam_email', 'a@example.com' );
		update_post_meta( $id, 'perfteam_links', array( array( 'x', 'https://example.com' ) ) );
		$attachment = self::factory()->attachment->create_object( array( 'file' => 'a.jpg', 'post_mime_type' => 'image/jpeg', 'post_title' => 'a' ), 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		set_post_thumbnail( $id, $attachment );
		return array( $id, $attachment );
	}

	private function make_department( int $member ): int {
		if ( ! taxonomy_exists( 'perfteam_dept' ) ) {
			register_taxonomy( 'perfteam_dept', 'perfteam_member' );
		}
		$term = wp_insert_term( 'Sales', 'perfteam_dept' );
		wp_set_object_terms( $member, array( (int) $term['term_id'] ), 'perfteam_dept' );
		return (int) $term['term_id'];
	}

	private function set_options( bool $delete ): void {
		update_option( 'perfteam_delete_data', $delete, false );
		update_option( 'perfteam_db_version', PERFTEAM_VERSION );
		update_option( 'perfteam_single_pages', true );
		set_transient( 'perfteam_cache', 'x' );
	}

	public function test_box_off_keeps_the_data() {
		list( $published ) = $this->make_member();
		list( $draft )     = $this->make_member( 'draft' );
		$term              = $this->make_department( $published );
		$this->set_options( false );

		Lifecycle::uninstall();
		wp_cache_flush(); // Uninstall runs in its own request; the test shares one cache.

		$this->assertSame( 'publish', get_post_status( $published ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		$this->assertNotEmpty( get_term( $term, 'perfteam_dept' ) );
		$this->assertSame( 'Chef', get_post_meta( $published, 'perfteam_role', true ) );
		$this->assertFalse( get_option( 'perfteam_delete_data' ) );
		$this->assertFalse( get_option( 'perfteam_db_version' ) );
		$this->assertFalse( get_option( 'perfteam_single_pages' ) );
		$this->assertFalse( get_transient( 'perfteam_cache' ) );
	}

	public function test_box_on_removes_everything_but_the_media() {
		global $wpdb;
		$attachments = array();
		$members     = array();
		foreach ( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft' ) as $status ) {
			list( $id, $attachment ) = $this->make_member( $status );
			$members[]               = $id;
			$attachments[]           = $attachment;
		}
		$term = $this->make_department( $members[0] );
		$this->set_options( true );

		Lifecycle::uninstall();

		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'perfteam_member'" ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'perfteam_dept'" ) );
		$this->assertEmpty( $wpdb->get_results( "SELECT 1 FROM {$wpdb->term_relationships} WHERE object_id IN (" . implode( ',', $members ) . ')' ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE 'perfteam\_%'" ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%perfteam\_%'" ) );
		$this->assertNull( get_term( $term, 'perfteam_dept' ) );
		foreach ( $attachments as $attachment ) {
			$this->assertNotNull( get_post( $attachment ) );
		}
	}

	public function test_box_on_works_when_the_taxonomy_is_not_registered() {
		list( $id ) = $this->make_member();
		$this->make_department( $id );
		unregister_taxonomy( 'perfteam_dept' );
		$this->set_options( true );

		Lifecycle::uninstall();

		$this->assertSame( 0, (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->term_taxonomy} WHERE taxonomy = 'perfteam_dept'" ) );
	}

	/**
	 * SPEC §6.9: only Lifecycle deletes members.
	 */
	public function test_only_lifecycle_calls_wp_delete_post() {
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( PERFTEAM_DIR . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() && false !== strpos( (string) file_get_contents( $file->getPathname() ), 'wp_delete_post' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$found[] = $file->getFilename();
			}
		}
		$this->assertSame( array( 'Lifecycle.php' ), $found );
	}

	public function test_multisite_only_the_ticked_site_loses_its_members() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$on  = self::factory()->blog->create();
		$off = self::factory()->blog->create();
		$ids = array();
		foreach ( array( 'on' => $on, 'off' => $off ) as $name => $blog ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			switch_to_blog( $blog );
			list( $ids[ $name ] ) = $this->make_member();
			update_option( 'perfteam_delete_data', 'on' === $name );
			restore_current_blog();
		}

		Lifecycle::uninstall();

		switch_to_blog( $on );
		$this->assertNull( get_post( $ids['on'] ) );
		restore_current_blog();
		switch_to_blog( $off );
		$this->assertSame( 'publish', get_post_status( $ids['off'] ) );
		restore_current_blog();
	}
}
