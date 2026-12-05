<?php
/**
 * Demo content for the WordPress.org Live Preview (WordPress Playground).
 *
 * Not shipped in the plugin zip (/tools is distignored). tools/build-blueprint.php
 * embeds this file verbatim in .wordpress-org/blueprints/blueprint.json, so keep
 * it a real, lintable PHP file and rebuild the blueprint after editing:
 *
 *     php tools/build-blueprint.php
 *
 * - The bars start from NoticePulse's own templates, so a visitor sees what the
 *   library gives them, with the copy of one invented store.
 * - Two bars are switched on (one at the top, a cookie notice at the bottom), so
 *   the front page shows the plugin working; the rest wait on All Bars for the
 *   visitor to try.
 * - Thirty days of stats, so All Bars and Analytics aren't full of zeros.
 * - No network calls, guarded and idempotent: a fatal here breaks the preview.
 *
 * @package NoticePulse
 */

// Playground runs this file on its own, outside any WordPress request.
require_once '/wordpress/wp-load.php';

if ( get_option( 'noticepulse_preview_seeded' ) ) {
	return;
}
if ( ! class_exists( 'NoticePulse_DB' ) || ! class_exists( 'NoticePulse_Templates' ) ) {
	return;
}

// The activation hook may not have run.
NoticePulse_DB::create_tables();

global $wpdb;

/**
 * Per-element switches, as the editor saves them.
 *
 * @param string $icon Leading icon, or '' for none.
 * @return array
 */
$noticepulse_elements = static function ( $icon = '' ) {
	return array(
		'icon'    => array( 'enabled' => '' !== $icon ? 1 : 0, 'value' => $icon ),
		'message' => array( 'enabled' => 1 ),
		'cta'     => array( 'enabled' => 1 ),
		'decline' => array( 'enabled' => 1 ),
	);
};

/**
 * One bar from a library template, with the demo store's copy laid over it.
 *
 * @param string $template Template id.
 * @param string $name     Bar name.
 * @param array  $over     Column values that replace the template's.
 * @param array  $meta     bar_meta values merged over the template's.
 * @return int Bar id, or 0.
 */
$noticepulse_bar = static function ( $template, $name, $over = array(), $meta = array() ) use ( $noticepulse_elements ) {
	$tpl    = NoticePulse_Templates::get_template( $template );
	$fields = $tpl ? $tpl['fields'] : array();
	$meta   = array_replace_recursive( isset( $fields['bar_meta'] ) ? $fields['bar_meta'] : array(), $meta );
	$icon   = isset( $fields['elements']['icon']['value'] ) ? $fields['elements']['icon']['value'] : '';
	if ( isset( $over['icon'] ) ) {
		$icon = $over['icon'];
		unset( $over['icon'] );
	}
	unset( $fields['bar_meta'], $fields['elements'] );
	$meta['elements'] = $noticepulse_elements( $icon );

	$data             = array_merge(
		array(
			'cta_url'   => home_url( '/' ),
			'is_active' => 0,
		),
		$fields,
		array( 'name' => $name ),
		$over
	);
	$data['bar_meta'] = wp_json_encode( $meta );
	return (int) NoticePulse_DB::insert_bar( $data );
};

$noticepulse_ids = array();

$noticepulse_ids[] = $noticepulse_bar(
	'gradient-mega-sale',
	'Winter Sale',
	array(
		'message'    => 'Winter Sale: up to <strong>40% off</strong> the living room edit',
		'cta_label'  => 'Shop the sale',
		'icon'       => '❄️',
		'is_active'  => 1,
		'sort_order' => 1,
	),
	array( 'gradient' => array( 'color1' => '#7c3aed', 'color2' => '#14b8a6', 'angle' => 100 ) )
);

$noticepulse_ids[] = $noticepulse_bar(
	'sale-ends',
	'Sale Countdown',
	array(
		'message'       => 'The Winter Sale ends in',
		'cta_label'     => 'Shop now',
		'bg_color'      => '#1e1b4b',
		'btn_bg_color'  => '#22d3a5',
		'btn_txt_color' => '#0f172a',
		'btn_radius'    => 'pill',
		'icon'          => '⏳',
		'sort_order'    => 2,
	),
	array(
		'countdown' => array(
			'end'          => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS + 14 * HOUR_IN_SECONDS ),
			'show_hours'   => 1,
			'show_mins'    => 1,
			'show_seconds' => 1,
		),
	)
);

$noticepulse_ids[] = $noticepulse_bar(
	'marquee-trust',
	'Store Highlights',
	array(
		'message'    => '✅ Free delivery over $100 · ↩ 60-day returns · 🌲 Solid wood, made to last · 💬 Real people on live chat',
		'bg_color'   => '#111827',
		'text_color' => '#e5e7eb',
		'sort_order' => 3,
	)
);

$noticepulse_ids[] = $noticepulse_bar(
	'newsletter',
	'Newsletter',
	array(
		'message'    => 'Get 10% off your first order when you join our letter',
		'bg_color'   => '#0f766e',
		'icon'       => '✉️',
		'sort_order' => 4,
	),
	array( 'email' => array( 'placeholder' => 'you@example.com', 'btn_label' => 'Get 10% off' ) )
);

$noticepulse_ids[] = $noticepulse_bar(
	'welcome10',
	'Welcome Coupon',
	array(
		'message'    => '👋 New here? Take 10% off your first order with this code',
		'bg_color'   => '#6d28d9',
		'sort_order' => 5,
	),
	// The template's label already starts with 📋 and the bar adds its own icon.
	array( 'coupon' => array( 'btn_label' => 'Copy code' ) )
);

$noticepulse_ids[] = $noticepulse_bar(
	'gdpr-friendly',
	'Cookie Notice',
	array(
		'message'    => '🍪 We use cookies to remember your basket and to see which pages are useful.',
		'position'   => 'bottom',
		'bg_color'   => '#111827',
		'is_active'  => 1,
		'sort_order' => 6,
	),
	array( 'gdpr' => array( 'accept_label' => 'Accept', 'decline_label' => 'Decline', 'policy_label' => 'Privacy policy' ) )
);

// Thirty days of stats per bar, with a weekly rhythm and a slow climb.
$noticepulse_table = $wpdb->prefix . 'noticepulse_analytics';
$noticepulse_rates = array( 0.071, 0.054, 0.021, 0.038, 0.066, 0.012 );
$noticepulse_scale = array( 1.0, 0.72, 0.9, 0.46, 0.4, 0.95 );
mt_srand( 20261205 );
foreach ( $noticepulse_ids as $noticepulse_i => $noticepulse_id ) {
	if ( ! $noticepulse_id ) {
		continue;
	}
	for ( $noticepulse_d = 29; $noticepulse_d >= 0; $noticepulse_d-- ) {
		$noticepulse_ts   = time() - $noticepulse_d * DAY_IN_SECONDS;
		$noticepulse_base = 380 + ( 29 - $noticepulse_d ) * 9 + ( (int) gmdate( 'N', $noticepulse_ts ) >= 6 ? 140 : 0 );
		$noticepulse_imp  = (int) round( $noticepulse_base * $noticepulse_scale[ $noticepulse_i ] * ( 0.85 + mt_rand( 0, 30 ) / 100 ) );
		$noticepulse_clk  = (int) round( $noticepulse_imp * $noticepulse_rates[ $noticepulse_i ] * ( 0.8 + mt_rand( 0, 40 ) / 100 ) );
		foreach ( array( 'impression' => $noticepulse_imp, 'click' => $noticepulse_clk ) as $noticepulse_type => $noticepulse_count ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$noticepulse_table,
				array(
					'bar_id'     => $noticepulse_id,
					'event_type' => $noticepulse_type,
					'event_date' => gmdate( 'Y-m-d', $noticepulse_ts ),
					'count'      => $noticepulse_count,
					'variant'    => 'a',
				)
			);
		}
	}
}

// Sign-ups for the Newsletter bar, at reserved example.com addresses only.
if ( ! empty( $noticepulse_ids[3] ) ) {
	for ( $noticepulse_l = 1; $noticepulse_l <= 48; $noticepulse_l++ ) {
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'noticepulse_leads',
			array(
				'bar_id'     => $noticepulse_ids[3],
				'email'      => 'reader' . $noticepulse_l . '@example.com',
				'created_at' => gmdate( 'Y-m-d H:i:s', time() - mt_rand( 0, 29 * DAY_IN_SECONDS ) ),
			)
		);
	}
}

// A front page that says what the visitor is looking at.
$noticepulse_front = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'NoticePulse demo',
		'post_content' => wp_slash(
			'<!-- wp:paragraph {"fontSize":"large"} --><p class="has-large-font-size">The bar across the top of this page, and the cookie notice at the bottom, are NoticePulse.</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>Open <a href="' . esc_url( admin_url( 'admin.php?page=noticepulse' ) ) . '">NoticePulse → All Bars</a> to edit them, switch on the countdown, ticker, sign-up or coupon bars, or start a new one from the template library. Changes show here as soon as you save.</p><!-- /wp:paragraph -->'
		),
	)
);
if ( $noticepulse_front && ! is_wp_error( $noticepulse_front ) ) {
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', (int) $noticepulse_front );
}

/*
 * The editor's live preview draws the bar in an about:blank iframe and links
 * the bar stylesheet by URL. In Playground, every request is answered by a
 * service worker, and a request from that iframe never reaches it, so the bar
 * renders unstyled. On a real site the link loads normally. This must-use
 * plugin, written only into the preview, hands the iframe the same two
 * stylesheets as data: URLs instead (neither has a url() inside).
 */
$noticepulse_mu = WP_CONTENT_DIR . '/mu-plugins';
if ( ! is_dir( $noticepulse_mu ) ) {
	@mkdir( $noticepulse_mu, 0755, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
}
@file_put_contents( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	$noticepulse_mu . '/noticepulse-playground-preview.php',
	<<<'NOTICEPULSE_MU'
<?php
/**
 * Live Preview (Playground) only: inline the bar stylesheets for the editor's preview iframe.
 */
add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( ! wp_script_is( 'np-live-preview', 'enqueued' ) ) {
			return;
		}
		$css = array();
		foreach ( array( 'publicCss' => 'noticepulse-public.css', 'marqueeCss' => 'np-marquee.css' ) as $key => $file ) {
			$path = WP_PLUGIN_DIR . '/noticepulse/public/css/' . $file;
			if ( is_readable( $path ) ) {
				$css[ $key ] = 'data:text/css;base64,' . base64_encode( (string) file_get_contents( $path ) );
			}
		}
		if ( $css ) {
			wp_add_inline_script( 'np-live-preview', 'if ( window.noticepulsePreview ) { Object.assign( window.noticepulsePreview, ' . wp_json_encode( $css ) . ' ); }', 'before' );
		}
	},
	PHP_INT_MAX
);
NOTICEPULSE_MU
);

update_option( 'blogname', 'NoticePulse Demo' );
update_option( 'blogdescription', 'Notification bars for WordPress' );
update_option( 'noticepulse_preview_seeded', 1 );
