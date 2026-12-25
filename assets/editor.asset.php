<?php
/**
 * Dependencies and version of assets/editor.js (no build step writes this file).
 *
 * @package Performant\TeamDirectory
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array(
		'wp-block-editor',
		'wp-blocks',
		'wp-components',
		'wp-core-data',
		'wp-data',
		'wp-element',
		'wp-i18n',
		'wp-server-side-render',
	),
	'version'      => defined( 'PERFTEAM_VERSION' ) ? PERFTEAM_VERSION : '0.1.0',
);
