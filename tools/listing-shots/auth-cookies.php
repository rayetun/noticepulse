<?php
/**
 * Six-hour login cookies for capture.js, so admin screens are captured without
 * a password being typed. They work like a password while they last: write
 * them to a scratch folder, never into the repo, and only for a local site.
 *
 *   php -c <Local site php.ini> tools/listing-shots/auth-cookies.php <out.json>
 *
 * Then run capture.js with SHOTS_COOKIES=<out.json>. Bootstraps wp-load
 * directly because the original machine has no WP-CLI.
 */

if ( empty( $argv[1] ) ) {
	fwrite( STDERR, "usage: php auth-cookies.php <out.json>\n" );
	exit( 1 );
}

$_SERVER['HTTP_X_LISTING_SHOTS'] = '1'; // Loads only NoticePulse: much faster.
$_SERVER['HTTP_HOST']            = 'pinspot-dev.local';
define( 'WP_USE_THEMES', false );
error_reporting( E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED );

$np_wp = getenv( 'NOTICEPULSE_WP' ) ? getenv( 'NOTICEPULSE_WP' ) : 'C:/Users/RAYETUN/Local Sites/pinspot-dev/app/public';
require rtrim( $np_wp, '/' ) . '/wp-load.php';

$np_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
if ( empty( $np_admins ) ) {
	fwrite( STDERR, "No administrator found.\n" );
	exit( 1 );
}
$np_user    = (int) $np_admins[0];
$np_expires = time() + 6 * HOUR_IN_SECONDS;

$np_cookies = array(
	array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $np_user, $np_expires, 'auth' ) ),
	array( 'name' => SECURE_AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $np_user, $np_expires, 'secure_auth' ) ),
	array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $np_user, $np_expires, 'logged_in' ) ),
);

file_put_contents( $argv[1], wp_json_encode( $np_cookies ) );
echo "Cookies for user {$np_user} written to {$argv[1]} (6 hours).\n";
