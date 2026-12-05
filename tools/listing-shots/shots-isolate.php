<?php
/**
 * TEMPORARY must-use plugin for the listing screenshots. Copy it to the LOCAL
 * development site's wp-content/mu-plugins/ and delete it when the shots are
 * done. It never ships: /tools is in .distignore.
 *
 * Only requests carrying the X-Listing-Shots header (capture.js sends it on
 * every request, XHR included) are changed:
 *
 *  - only NoticePulse (and WooCommerce, for the free-shipping bar) load;
 *  - a default theme and a demo store name;
 *  - NoticePulse reads and writes a separate set of demo tables
 *    (wp_npdemo_*), so the screenshots never show, and never touch, the
 *    developer's own bars, stats or leads;
 *  - ?npshot=<bar name> narrows the front end to that one bar.
 *
 * Every other request is untouched. The header is not a security boundary,
 * which is fine on a local site and the reason this never goes on a live one.
 */

if ( empty( $_SERVER['HTTP_X_LISTING_SHOTS'] ) ) {
	return;
}

const NOTICEPULSE_SHOTS_PLUGINS = array( 'noticepulse/noticepulse.php', 'woocommerce/woocommerce.php' );

add_filter(
	'option_active_plugins',
	static function ( $plugins ) {
		return array_values( array_intersect( (array) $plugins, NOTICEPULSE_SHOTS_PLUGINS ) );
	}
);

add_filter( 'pre_option_stylesheet', static fn() => 'twentytwentyfive' );
add_filter( 'pre_option_template', static fn() => 'twentytwentyfive' );
add_filter( 'show_admin_bar', '__return_false' );

add_filter( 'pre_option_blogname', static fn() => 'Harbor & Pine' );
add_filter( 'pre_option_blogdescription', static fn() => 'Homewares, made to last' );

// The demo tables. wp_noticepulse_bars -> wp_npdemo_bars, and so on.
add_filter(
	'query',
	static function ( $query ) {
		global $wpdb;
		return str_replace( $wpdb->prefix . 'noticepulse_', $wpdb->prefix . 'npdemo_', $query );
	}
);

// One bar per front-end shot.
add_filter(
	'noticepulse_active_bars',
	static function ( $bars ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$want = isset( $_GET['npshot'] ) ? sanitize_text_field( wp_unslash( $_GET['npshot'] ) ) : '';
		if ( '' === $want ) {
			return $bars;
		}
		return array_values( array_filter( (array) $bars, static fn( $b ) => $b->name === $want ) );
	},
	PHP_INT_MAX
);
