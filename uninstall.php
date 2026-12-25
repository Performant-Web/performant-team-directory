<?php
/**
 * Uninstall: hands over to Lifecycle (SPEC §14, F7).
 *
 * @package Performant\TeamDirectory
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\TeamDirectory\Autoloader::register( __DIR__ . '/src' );

// The version is only needed for the stamp, which uninstall does not write.
if ( ! defined( 'PERFTEAM_VERSION' ) ) {
	define( 'PERFTEAM_VERSION', '0.1.0' );
}

Performant\TeamDirectory\Lifecycle::uninstall();
