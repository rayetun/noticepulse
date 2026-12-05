<?php
/**
 * Build .wordpress-org/blueprints/blueprint.json for the WordPress.org Live Preview.
 *
 *     php tools/build-blueprint.php
 *
 * The runPHP step is a whole PHP file in one JSON string. Hand-escaping that
 * is how blueprints break, so the seed stays a real file (tools/live-preview/
 * seed.php, lintable with php -l) and this script writes the JSON.
 *
 * Left out on purpose: phpExtensionBundles (deprecated, "No longer used",
 * though the WordPress.org example still shows it) and themeZipFile (retired).
 * installPlugin is in on purpose: the directory isn't documented to add one.
 *
 * @package NoticePulse
 */

$noticepulse_root = dirname( __DIR__ );
$noticepulse_seed = $noticepulse_root . '/tools/live-preview/seed.php';
$noticepulse_out  = $noticepulse_root . '/.wordpress-org/blueprints/blueprint.json';

if ( ! is_readable( $noticepulse_seed ) ) {
	fwrite( STDERR, "Cannot read $noticepulse_seed\n" );
	exit( 1 );
}

$noticepulse_blueprint = array(
	'$schema'           => 'https://playground.wordpress.net/blueprint-schema.json',
	'description'       => 'NoticePulse — notification bars for WordPress. Opens on All Bars with six demo bars; edit one to try the live preview, or start from a template.',
	// The editor and the templates are what a visitor comes to try, and All
	// Bars is one click from both. The front page shows two bars running.
	'landingPage'       => '/wp-admin/admin.php?page=noticepulse',
	'preferredVersions' => array(
		'php' => '8.2',
		'wp'  => 'latest',
	),
	'steps'             => array(
		array(
			'step'       => 'installPlugin',
			'pluginData' => array(
				'resource' => 'wordpress.org/plugins',
				'slug'     => 'noticepulse',
			),
			'options'    => array( 'activate' => true ),
		),
		array(
			'step'     => 'login',
			'username' => 'admin',
		),
		array(
			'step' => 'runPHP',
			'code' => file_get_contents( $noticepulse_seed ),
		),
	),
);

if ( ! is_dir( dirname( $noticepulse_out ) ) ) {
	mkdir( dirname( $noticepulse_out ), 0755, true );
}
file_put_contents( $noticepulse_out, json_encode( $noticepulse_blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
echo 'Wrote ' . $noticepulse_out . ' (' . filesize( $noticepulse_out ) . " bytes)\n";
