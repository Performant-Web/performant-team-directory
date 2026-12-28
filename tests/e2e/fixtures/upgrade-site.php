<?php
/**
 * Test-only: the database of a 0.1.0 site and a snapshot of it, for tests/e2e/org/upgrade.spec.ts.
 * Run with `wp --skip-plugins=performant-team-directory eval-file <this file> seed|snapshot|restore`, so
 * reading the site never runs our upgrade. Prints JSON.
 *
 * seed touches only what the spec creates (titles starting "Upgrade", the two "Upgrade" departments); other
 * members and departments on the site are left alone. It records the three options it changes, and restore
 * puts them back exactly (value and autoload, or absent), then removes what the spec made.
 *
 * Uses WordPress functions only (not our classes), so it sees what an older release would have stored.
 *
 * @package Performant\TeamDirectory
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.EscapeOutput -- a test-only script.

global $wpdb;
$perfteam_mode = isset( $args[0] ) ? $args[0] : 'snapshot';

// Our plugin is not loaded, so the taxonomy is registered here.
if ( ! taxonomy_exists( 'perfteam_dept' ) ) {
	register_taxonomy( 'perfteam_dept', 'perfteam_member', array( 'public' => false ) );
}

/** The options the upgrade touches, which the spec puts back afterwards. */
function perfteam_e2e_options(): array {
	return array( 'perfteam_delete_data', 'perfteam_db_version', 'perfteam_single_pages' );
}

/** The spec's posts (titled Upgrade) and departments, and nothing else. */
function perfteam_e2e_delete_content(): void {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'perfteam_member', 'page', 'attachment' ) AND post_title LIKE 'Upgrade%'" );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
	foreach ( array( 'Upgrade Sales', 'Upgrade Design' ) as $name ) {
		$term = get_term_by( 'name', $name, 'perfteam_dept' );
		if ( $term ) {
			wp_delete_term( (int) $term->term_id, 'perfteam_dept' );
		}
	}
}

/** Keep each option's stored value and autoload column as they are, absent included, so restore can rewrite them exactly. */
function perfteam_e2e_save_options(): void {
	global $wpdb;
	$saved = array();
	foreach ( perfteam_e2e_options() as $name ) {
		$row           = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		$saved[ $name ] = $row ? array( 'value' => $row->option_value, 'autoload' => $row->autoload ) : null;
	}
	add_option( 'perfteam_e2e_upgrade_saved', $saved, '', 'no' );
}

function perfteam_e2e_restore_options(): void {
	global $wpdb;
	$saved = get_option( 'perfteam_e2e_upgrade_saved', false );
	if ( ! is_array( $saved ) ) {
		return;
	}
	foreach ( perfteam_e2e_options() as $name ) {
		delete_option( $name );
		if ( ! empty( $saved[ $name ] ) ) {
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => $name,
					'option_value' => $saved[ $name ]['value'],
					'autoload'     => $saved[ $name ]['autoload'],
				)
			);
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
	}
	delete_option( 'perfteam_e2e_upgrade_saved' );
}

if ( 'restore' === $perfteam_mode ) {
	perfteam_e2e_delete_content();
	perfteam_e2e_restore_options();
	echo wp_json_encode( array( 'restored' => true ) );
	return;
}

if ( 'seed' === $perfteam_mode ) {
	perfteam_e2e_delete_content();
	// A run that stopped before its restore leaves the real values in the saved record: put them back first.
	perfteam_e2e_restore_options();
	perfteam_e2e_save_options();
	delete_option( 'perfteam_single_pages' );
	update_option( 'perfteam_delete_data', true, false );
	update_option( 'perfteam_db_version', '0.1.0', true );

	$perfteam_image = wp_insert_attachment(
		array(
			'post_title'     => 'Upgrade photo',
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
		)
	);
	$perfteam_depts = array();
	foreach ( array( 'Upgrade Sales', 'Upgrade Design' ) as $perfteam_name ) {
		$perfteam_depts[ $perfteam_name ] = wp_insert_term( $perfteam_name, 'perfteam_dept' )['term_id'];
	}
	$perfteam_members = array(
		array( 'Upgrade Ana', 'publish', array( 'Upgrade Sales' ), true ),
		array( 'Upgrade Ben', 'publish', array( 'Upgrade Design' ), false ),
		array( 'Upgrade Cy', 'publish', array( 'Upgrade Sales', 'Upgrade Design' ), false ),
		array( 'Upgrade Draft', 'draft', array( 'Upgrade Sales' ), false ),
	);
	foreach ( $perfteam_members as $perfteam_i => $perfteam_m ) {
		$perfteam_post = wp_insert_post(
			array(
				'post_type'    => 'perfteam_member',
				'post_title'   => $perfteam_m[0],
				'post_status'  => $perfteam_m[1],
				'post_content' => 'Bio of ' . $perfteam_m[0],
			)
		);
		wp_set_object_terms( $perfteam_post, array_map( fn( $n ) => (int) $perfteam_depts[ $n ], $perfteam_m[2] ), 'perfteam_dept' );
		update_post_meta( $perfteam_post, 'perfteam_role', 'Role ' . $perfteam_i );
		update_post_meta( $perfteam_post, 'perfteam_email', 'member' . $perfteam_i . '@example.com' );
		update_post_meta( $perfteam_post, 'perfteam_show_email', $perfteam_i % 2 ? '' : '1' );
		update_post_meta( $perfteam_post, 'perfteam_phone', '555-010' . $perfteam_i );
		update_post_meta( $perfteam_post, 'perfteam_show_phone', '1' );
		update_post_meta(
			$perfteam_post,
			'perfteam_links',
			array(
				array( 'label' => 'Site', 'url' => 'https://example.com/' . $perfteam_i ),
				array( 'label' => 'Social', 'url' => 'https://example.org/u' . $perfteam_i ),
			)
		);
		if ( $perfteam_m[3] ) {
			update_post_meta( $perfteam_post, '_thumbnail_id', $perfteam_image );
		}
	}
	$perfteam_page = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_title'   => 'Upgrade team page',
			'post_status'  => 'publish',
			'post_content' => '[perfteam_directory]',
		)
	);
	echo wp_json_encode( array( 'page' => get_permalink( $perfteam_page ) ) );
	return;
}

// Snapshot: the spec's members with their fields (other members on the site are not its business), and the options we keep.
$perfteam_out = array( 'members' => array() );
$perfteam_ids = get_posts(
	array(
		'post_type'   => 'perfteam_member',
		'post_status' => 'any',
		'numberposts' => -1,
		'orderby'     => 'title',
		'order'       => 'ASC',
	)
);
foreach ( $perfteam_ids as $perfteam_post ) {
	if ( 0 !== strpos( $perfteam_post->post_title, 'Upgrade' ) ) {
		continue;
	}
	$perfteam_meta = array();
	foreach ( array( 'role', 'email', 'show_email', 'phone', 'show_phone', 'links' ) as $perfteam_key ) {
		$perfteam_meta[ $perfteam_key ] = get_post_meta( $perfteam_post->ID, 'perfteam_' . $perfteam_key, true );
	}
	$perfteam_terms = wp_get_object_terms( $perfteam_post->ID, 'perfteam_dept', array( 'fields' => 'names' ) );
	sort( $perfteam_terms );
	$perfteam_out['members'][] = array(
		'title'     => $perfteam_post->post_title,
		'status'    => $perfteam_post->post_status,
		'content'   => $perfteam_post->post_content,
		'depts'     => $perfteam_terms,
		'thumbnail' => (int) get_post_thumbnail_id( $perfteam_post->ID ) > 0,
		'meta'      => $perfteam_meta,
	);
}
$perfteam_alloptions = wp_load_alloptions();
foreach ( array( 'perfteam_db_version', 'perfteam_delete_data', 'perfteam_single_pages' ) as $perfteam_option ) {
	$perfteam_out['options'][ $perfteam_option ] = array(
		'exists'   => false !== get_option( $perfteam_option, false ) || null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $perfteam_option ) ),
		'value'    => get_option( $perfteam_option, null ),
		'autoload' => array_key_exists( $perfteam_option, $perfteam_alloptions ),
	);
}
echo wp_json_encode( $perfteam_out );
