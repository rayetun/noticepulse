<?php
/**
 * Dependencies of the NoticePulse Bar block's editor script (no build step).
 *
 * @package NoticePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
	'version'      => '2.4.0',
);
