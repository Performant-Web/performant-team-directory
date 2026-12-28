<?php
/**
 * Test-only: the database of a 0.1.0 site and a snapshot of it, for tests/e2e/org/upgrade.spec.ts.
 * Run with `wp --skip-plugins=performant-team-directory eval-file <this file> seed|snapshot`, so reading the
 * site never runs our upgrade. Prints JSON.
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

if ( 'seed' === $perfteam_mode ) {
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'perfteam_member', 'page' ) AND post_title LIKE 'Upgrade%' OR post_type = 'perfteam_member'" ) as $perfteam_id ) {
		wp_delete_post( (int) $perfteam_id, true );
	}
	foreach ( get_terms( array( 'taxonomy' => 'perfteam_dept', 'hide_empty' => false, 'fields' => 'ids' ) ) as $perfteam_term ) {
		wp_delete_term( (int) $perfteam_term, 'perfteam_dept' );
	}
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

// Snapshot: every member with its fields, and the options we keep.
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
