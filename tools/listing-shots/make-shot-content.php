<?php
/**
 * Demo content for the listing screenshots, on the LOCAL development site.
 *
 *   php -c <Local site php.ini> tools/listing-shots/make-shot-content.php           build it
 *   php -c <Local site php.ini> tools/listing-shots/make-shot-content.php --clean   remove it
 *
 * Bars, stats and leads go into a separate set of demo tables (wp_npdemo_*),
 * the same ones shots-isolate.php points capture requests at, so the
 * developer's own bars are never read or changed. Two demo pages are made in
 * wp_posts (a storefront and a "Gift Guide"); --clean trashes them and drops
 * the demo tables.
 *
 * Needs shots-isolate.php in mu-plugins: it is what loads only NoticePulse and
 * WooCommerce and swaps the table names for this script too. Run it with the
 * Local site's own PHP (the system PHP has no mysqli), and NOTICEPULSE_WP
 * pointing at the WordPress root if it isn't the original machine's pinspot-dev.
 *
 * The bars start from NoticePulse's own templates, so the screenshots show what
 * a user gets from the library, with the copy changed to one invented store.
 */

$_SERVER['HTTP_X_LISTING_SHOTS'] = '1';
$_SERVER['HTTP_HOST']            = 'pinspot-dev.local';
define( 'WP_USE_THEMES', false );
error_reporting( E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED );

$np_wp = getenv( 'NOTICEPULSE_WP' ) ? getenv( 'NOTICEPULSE_WP' ) : 'C:/Users/RAYETUN/Local Sites/pinspot-dev/app/public';
require rtrim( $np_wp, '/' ) . '/wp-load.php';

if ( ! has_filter( 'query' ) || ! class_exists( 'NoticePulse_DB' ) || ! class_exists( 'NoticePulse_Templates' ) ) {
	fwrite( STDERR, "shots-isolate.php is not in mu-plugins, or NoticePulse is not active.\n" );
	exit( 1 );
}

global $wpdb;
$np_demo = array( $wpdb->prefix . 'npdemo_bars', $wpdb->prefix . 'npdemo_analytics', $wpdb->prefix . 'npdemo_leads' );

// ---------------------------------------------------------------- Clean up
$np_pages = array( 'np-shot-home', 'gift-guide', 'np-shot-sale' );
if ( in_array( '--clean', $argv, true ) ) {
	foreach ( $np_pages as $np_slug ) {
		$np_page = get_page_by_path( $np_slug );
		if ( $np_page ) {
			wp_trash_post( $np_page->ID );
			echo "trashed page {$np_page->ID}\n";
		}
	}
	remove_all_filters( 'query' );
	foreach ( $np_demo as $np_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$np_table}" ); // phpcs:ignore
		echo "dropped {$np_table}\n";
	}
	exit( 0 );
}

// ------------------------------------------------------------------ Tables
// create_tables() writes wp_noticepulse_*; the query filter turns that into
// wp_npdemo_*. Then start from empty, so a re-run gives the same set.
NoticePulse_DB::create_tables();
foreach ( $np_demo as $np_table ) {
	$wpdb->query( "TRUNCATE TABLE {$np_table}" ); // phpcs:ignore
}

// ------------------------------------------------------------------- Pages
$np_page = static function ( $slug, $title, $content ) {
	$existing = get_page_by_path( $slug, OBJECT, 'page' );
	$args     = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_name'    => $slug,
		'post_content' => wp_slash( $content ),
	);
	if ( $existing ) {
		$args['ID'] = $existing->ID;
		return (int) wp_update_post( $args );
	}
	return (int) wp_insert_post( $args );
};

$np_img = static function ( $id ) {
	return esc_url( (string) wp_get_attachment_url( $id ) );
};

// A storefront for the bars to sit on: a hero and three collections.
$np_hero  = $np_img( 27689 ); // Scandinavian living room.
$np_cards = array(
	array( 832, 'The living room edit', 'Sofas, rugs and lamps for slow evenings.' ),
	array( 27695, 'Reading corners', 'A chair, a lamp and somewhere to put the tea.' ),
	array( 27694, 'Before and after', 'One room, three weekends, very little money.' ),
);
$np_cols = '';
foreach ( $np_cards as $np_c ) {
	$np_cols .= '<!-- wp:column --><div class="wp-block-column">'
		. '<!-- wp:image {"aspectRatio":"4/3","scale":"cover","sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="' . $np_img( $np_c[0] ) . '" alt="" style="aspect-ratio:4/3;object-fit:cover"/></figure><!-- /wp:image -->'
		. '<!-- wp:heading {"level":3,"fontSize":"large"} --><h3 class="wp-block-heading has-large-font-size">' . esc_html( $np_c[1] ) . '</h3><!-- /wp:heading -->'
		. '<!-- wp:paragraph --><p>' . esc_html( $np_c[2] ) . '</p><!-- /wp:paragraph -->'
		. '</div><!-- /wp:column -->';
}
$np_home = '<!-- wp:cover {"url":"' . $np_hero . '","dimRatio":30,"minHeight":520,"contentPosition":"center left","align":"full"} -->'
	. '<div class="wp-block-cover alignfull has-custom-content-position is-position-center-left" style="min-height:520px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-30 has-background-dim"></span>'
	. '<img class="wp-block-cover__image-background" alt="" src="' . $np_hero . '" data-object-fit="cover"/><div class="wp-block-cover__inner-container">'
	. '<!-- wp:heading {"level":1,"fontSize":"xx-large"} --><h1 class="wp-block-heading has-xx-large-font-size">The winter edit</h1><!-- /wp:heading -->'
	. '<!-- wp:paragraph {"fontSize":"large"} --><p class="has-large-font-size">Warm wood, soft wool and lamps that make the dark evenings feel shorter.</p><!-- /wp:paragraph -->'
	. '</div></div><!-- /wp:cover -->'
	. '<!-- wp:spacer {"height":"48px"} --><div style="height:48px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->'
	. '<!-- wp:columns --><div class="wp-block-columns">' . $np_cols . '</div><!-- /wp:columns -->';

$np_home_id = $np_page( 'np-shot-home', 'Harbor & Pine', $np_home );
// Twenty Twenty-Five's template without the page title, so the hero starts under the header.
update_post_meta( $np_home_id, '_wp_page_template', 'page-no-title' );
$np_gift_id = $np_page(
	'gift-guide',
	'Gift Guide',
	'<!-- wp:paragraph --><p>Gifts for every room, all under $100.</p><!-- /wp:paragraph -->'
);
$np_checkout_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;

// -------------------------------------------------------------------- Bars
$np_elements = static function ( $icon = '' ) {
	return array(
		'icon'    => array( 'enabled' => '' !== $icon ? 1 : 0, 'value' => $icon ),
		'message' => array( 'enabled' => 1 ),
		'cta'     => array( 'enabled' => 1 ),
		'decline' => array( 'enabled' => 1 ),
	);
};

/**
 * One bar from a library template, with the demo store's copy laid over it.
 */
$np_bar = static function ( $template, $name, $over = array(), $meta = array() ) use ( $np_elements ) {
	$tpl    = NoticePulse_Templates::get_template( $template );
	$fields = $tpl ? $tpl['fields'] : array();
	$meta   = array_replace_recursive( isset( $fields['bar_meta'] ) ? $fields['bar_meta'] : array(), $meta );
	$icon   = isset( $fields['elements']['icon']['value'] ) ? $fields['elements']['icon']['value'] : '';
	if ( isset( $over['icon'] ) ) {
		$icon = $over['icon'];
		unset( $over['icon'] );
	}
	unset( $fields['bar_meta'], $fields['elements'] );
	$meta['elements'] = $np_elements( $icon );

	$data = array_merge(
		array(
			'cta_url'   => home_url( '/shop/' ),
			'is_active' => 1,
		),
		$fields,
		array( 'name' => $name ),
		$over
	);
	$data['bar_meta'] = wp_json_encode( $meta );
	$id               = NoticePulse_DB::insert_bar( $data );
	echo $id ? "bar {$id}: {$name}\n" : "FAILED: {$name} — {$GLOBALS['wpdb']->last_error}\n";
	return (int) $id;
};

$np_ids = array();

$np_ids[] = $np_bar(
	'gradient-mega-sale',
	'Winter Sale',
	array(
		'message'   => 'Winter Sale: up to <strong>40% off</strong> the living room edit',
		'cta_label' => 'Shop the sale',
		'icon'      => '❄️',
		'sort_order' => 1,
	),
	array( 'gradient' => array( 'color1' => '#7c3aed', 'color2' => '#14b8a6', 'angle' => 100 ) )
);

$np_ids[] = $np_bar(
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
			'end'          => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS + 14 * HOUR_IN_SECONDS + 32 * MINUTE_IN_SECONDS ),
			'show_hours'   => 1,
			'show_mins'    => 1,
			'show_seconds' => 1,
		),
	)
);

if ( class_exists( 'WooCommerce' ) ) {
	$np_ids[] = $np_bar(
		'woo-free-shipping',
		'Free Shipping Progress',
		array(
			'message'    => '🚚 You are only {free_shipping_left} away from free shipping',
			'bg_color'   => '#0f766e',
			'sort_order' => 9,
		),
		array( 'woo' => array( 'goal_override' => 100, 'reached_message' => '🎉 Your order ships free!' ) )
	);
}

$np_ids[] = $np_bar(
	'marquee-trust',
	'Store Highlights',
	array(
		'message'    => '✅ Free delivery over $100 · ↩ 60-day returns · 🌲 Solid wood, made to last · 💬 Real people on live chat · ⭐ Rated 4.9 by 2,400 customers',
		'bg_color'   => '#111827',
		'text_color' => '#e5e7eb',
		'sort_order' => 4,
	)
);

$np_ids[] = $np_bar(
	'carousel-promo',
	'Promo Carousel',
	array(
		'bg_color'      => '#4c1d95',
		'btn_txt_color' => '#4c1d95',
		'sort_order'    => 5,
	),
	array(
		'ticker' => array(
			'messages' => array(
				array( 'text' => '🚚 Free delivery on every order over $100', 'cta_label' => 'Shop now', 'cta_url' => '' ),
				array( 'text' => '🛋 New in: the Nordic sectional, in four colours', 'cta_label' => 'See it', 'cta_url' => '' ),
				array( 'text' => '🎁 Gift cards, delivered by email in a minute', 'cta_label' => 'Buy one', 'cta_url' => '' ),
			),
			'show_arrows' => 1,
		),
	)
);

$np_ids[] = $np_bar(
	'newsletter',
	'Newsletter',
	array(
		'message'    => 'Get 10% off your first order when you join our letter',
		'bg_color'   => '#0f766e',
		'icon'       => '✉️',
		'sort_order' => 6,
	),
	array( 'email' => array( 'placeholder' => 'you@example.com', 'btn_label' => 'Get 10% off' ) )
);

$np_ids[] = $np_bar(
	'welcome10',
	'Welcome Coupon',
	array(
		'message'    => '👋 New here? Take 10% off your first order with this code',
		'bg_color'   => '#6d28d9',
		'sort_order' => 7,
	),
	// The template's label already starts with 📋 and the bar adds its own icon.
	array( 'coupon' => array( 'btn_label' => 'Copy code' ) )
);

$np_ids[] = $np_bar(
	'gdpr-friendly',
	'Cookie Notice',
	array(
		'message'    => '🍪 We use cookies to remember your basket and to see which pages are useful.',
		'position'   => 'bottom',
		'bg_color'   => '#111827',
		'sort_order' => 8,
	),
	array( 'gdpr' => array( 'accept_label' => 'Accept', 'decline_label' => 'Decline', 'policy_label' => 'Privacy policy' ) )
);

$np_ids[] = $np_bar(
	'support-line',
	'Call Us',
	array(
		'message'    => '📞 Questions about sizes or delivery? Talk to a person.',
		'bg_color'   => '#1d4ed8',
		'sort_order' => 3,
	)
);

// The support-forum story behind 2.3.1: everywhere except the gift guide.
$np_ids[] = $np_bar(
	'gradient-mega-sale',
	'Holiday Promo',
	array(
		'message'    => 'Holiday gifts, wrapped for free until December 20',
		'cta_label'  => 'See the gift guide',
		'cta_url'    => get_permalink( $np_gift_id ),
		'visibility' => 'exclude',
		'page_ids'   => implode( ',', array_filter( array( $np_gift_id, $np_checkout_id ) ) ),
		'icon'       => '🎁',
		'sort_order' => 10,
	),
	array(
		'gradient'      => array( 'color1' => '#be123c', 'color2' => '#7c3aed', 'angle' => 110 ),
		// 2.4.0: and off every product page, so the buy button has the room.
		'display_rules' => array( 'home' => 0, 'post_types' => array( 'product' ) ),
	)
);

// 2.4.0: a sale page with the countdown inside the content (NoticePulse Bar block).
$np_sale_id = $np_page(
	'np-shot-sale',
	'The Winter Sale',
	'<!-- wp:paragraph {"fontSize":"large"} --><p class="has-large-font-size">Up to 40% off the living room edit: sofas, rugs and lamps, until Sunday at midnight.</p><!-- /wp:paragraph -->'
	. '<!-- wp:noticepulse/bar {"barId":' . (int) $np_ids[1] . ',"barType":"countdown"} /-->'
	. '<!-- wp:spacer {"height":"24px"} --><div style="height:24px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->'
	. '<!-- wp:columns --><div class="wp-block-columns">' . $np_cols . '</div><!-- /wp:columns -->'
);

// -------------------------------------------------------------- Analytics
// Thirty days per bar, with a weekly rhythm and a slow climb, so the chart has
// a shape and the click-through rates differ believably between bar types.
mt_srand( 20261205 );
$np_rates = array( 0.071, 0.054, 0.093, 0.021, 0.047, 0.038, 0.066, 0.012, 0.029, 0.058 );
$np_scale = array( 1.0, 0.72, 0.64, 0.9, 0.55, 0.46, 0.4, 0.95, 0.22, 0.6 );
$np_rows  = 0;
foreach ( $np_ids as $np_i => $np_id ) {
	if ( ! $np_id ) {
		continue;
	}
	for ( $np_d = 29; $np_d >= 0; $np_d-- ) {
		$np_date = gmdate( 'Y-m-d', time() - $np_d * DAY_IN_SECONDS );
		$np_dow  = (int) gmdate( 'N', time() - $np_d * DAY_IN_SECONDS );
		$np_base = 380 + ( 29 - $np_d ) * 9 + ( $np_dow >= 6 ? 140 : 0 );
		$np_imp  = (int) round( $np_base * $np_scale[ $np_i % 10 ] * ( 0.85 + mt_rand( 0, 30 ) / 100 ) );
		$np_clk  = (int) round( $np_imp * $np_rates[ $np_i % 10 ] * ( 0.8 + mt_rand( 0, 40 ) / 100 ) );
		foreach ( array( 'impression' => $np_imp, 'click' => $np_clk ) as $np_type => $np_count ) {
			$wpdb->insert(
				$wpdb->prefix . 'noticepulse_analytics',
				array( 'bar_id' => $np_id, 'event_type' => $np_type, 'event_date' => $np_date, 'count' => $np_count, 'variant' => 'a' )
			);
			++$np_rows;
		}
	}
}
echo "analytics rows: {$np_rows}\n";

// Leads for the Newsletter bar, at reserved example.com addresses only.
$np_news = $np_ids[ class_exists( 'WooCommerce' ) ? 5 : 4 ];
for ( $np_l = 1; $np_l <= 312; $np_l++ ) {
	$wpdb->insert(
		$wpdb->prefix . 'noticepulse_leads',
		array(
			'bar_id'     => $np_news,
			'email'      => 'reader' . $np_l . '@example.com',
			'created_at' => gmdate( 'Y-m-d H:i:s', time() - mt_rand( 0, 29 * DAY_IN_SECONDS ) ),
		)
	);
}
echo "leads: 312\n";

echo "home page: {$np_home_id} (" . get_permalink( $np_home_id ) . ")\n";
echo "gift guide: {$np_gift_id}, checkout: {$np_checkout_id}\n";
echo "sale page: {$np_sale_id} (" . get_permalink( $np_sale_id ) . ")\n";
