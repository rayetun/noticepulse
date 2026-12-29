<?php
/**
 * Public-facing functionality for NoticePulse.
 *
 * v2.0.0 adds the hook API that Pro (and free bar types) plug into:
 *
 *   noticepulse_active_bars          — filter eligible bars (Pro: geo/role/AB)
 *   noticepulse_bar_data_attributes  — filter data-* attrs  (Pro: countdown, triggers)
 *   noticepulse_bar_inline_styles    — filter inline style   (Pro: gradients)
 *
 * @package NoticePulse
 * @since   1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NoticePulse_Public
 */
class NoticePulse_Public {

	/**
	 * Single instance.
	 *
	 * @var NoticePulse_Public
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return NoticePulse_Public
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'wp_enqueue_scripts',              array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer',                       array( $this, 'render_bars' ) );
		add_action( 'wp_ajax_nopriv_noticepulse_track', array( $this, 'handle_tracking' ) );
		add_action( 'wp_ajax_noticepulse_track',        array( $this, 'handle_tracking' ) );
	}

	/**
	 * Enqueue public assets — only when bars are actually visible.
	 */
	public function enqueue_assets() {
		$bars = $this->get_eligible_bars();
		if ( empty( $bars ) ) {
			return;
		}
		self::enqueue_core();
	}

	/**
	 * Enqueue the core bar stylesheet and script.
	 *
	 * Called for site-wide bars, and by the NoticePulse Bar block when it
	 * renders a bar inside content. Safe to call more than once.
	 *
	 * @since 2.4.0
	 */
	public static function enqueue_core() {
		if ( wp_script_is( 'noticepulse-public', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style(
			'noticepulse-public',
			NOTICEPULSE_PLUGIN_URL . 'public/css/noticepulse-public.css',
			array(),
			NOTICEPULSE_VERSION
		);

		wp_enqueue_script(
			'noticepulse-public',
			NOTICEPULSE_PLUGIN_URL . 'public/js/noticepulse-public.js',
			array(),
			NOTICEPULSE_VERSION,
			true
		);

		wp_localize_script(
			'noticepulse-public',
			'noticepulseData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'noticepulse_track' ),
			)
		);
	}

	/**
	 * Get bars eligible for the current page and visitor.
	 *
	 * The noticepulse_active_bars filter lets Pro features (geo-targeting,
	 * role targeting, A/B testing) remove bars that should not show.
	 *
	 * @return array
	 */
	private function get_eligible_bars() {
		$bars = NoticePulse_DB::get_active_bars();
		if ( empty( $bars ) ) {
			return array();
		}

		// "Hide NoticePulse bars on this page" (post editor, 2.4.0).
		if ( is_singular() && get_post_meta( get_queried_object_id(), '_noticepulse_hide_bars', true ) ) {
			return array();
		}

		$eligible = array();
		foreach ( $bars as $bar ) {
			if ( ! $this->bar_passes_visibility( $bar ) ) {
				continue;
			}
			if ( ! $this->bar_passes_user_status( $bar ) ) {
				continue;
			}
			if ( ! $this->bar_passes_device( $bar ) ) {
				continue;
			}
			$eligible[] = $bar;
		}

		/**
		 * Filter the eligible bars for the current page/visitor.
		 *
		 * Pro uses this to remove bars that fail geo/role/AB targeting.
		 * Free bar-type classes can also use it to add bar-type-specific
		 * display rules (e.g. GDPR bar hides after consent is given).
		 *
		 * @since 2.0.0
		 * @param array $eligible Array of bar objects.
		 */
		return apply_filters( 'noticepulse_active_bars', $eligible );
	}

	/**
	 * Check page visibility rules for a bar.
	 *
	 * @param object $bar Bar object.
	 * @return bool
	 */
	private function bar_passes_visibility( $bar ) {
		if ( 'all' === $bar->visibility || '' === $bar->visibility ) {
			return true;
		}
		$rules = self::display_rules( $bar );
		if ( empty( $bar->page_ids ) && ! $rules['home'] && ! $rules['post_types'] ) {
			return true;
		}
		$raw_ids  = empty( $bar->page_ids ) ? array() : array_map( 'absint', explode( ',', $bar->page_ids ) );
		$page_ids = array_filter( $raw_ids );
		if ( 'specific' === $bar->visibility ) {
			// Pre-2.3.1 match on the queried object ID is kept as-is (unfiltered,
			// as before); the post-only matches (e.g. the WooCommerce Shop page)
			// and the 2.4.0 rules only add to it.
			if ( $raw_ids && in_array( get_queried_object_id(), $raw_ids, true ) ) {
				return true;
			}
			return (bool) array_intersect( $this->current_page_ids(), $page_ids ) || $this->matches_rules( $rules );
		}
		if ( 'exclude' === $bar->visibility ) {
			// Show everywhere except the listed pages.
			return ! array_intersect( $this->current_page_ids(), $page_ids ) && ! $this->matches_rules( $rules );
		}
		return true;
	}

	/**
	 * A bar's extra page rules: the homepage, and whole post types.
	 *
	 * @since 2.4.0
	 * @param object $bar Bar object.
	 * @return array{home:bool,post_types:string[]}
	 */
	public static function display_rules( $bar ) {
		$meta = NoticePulse_DB::get_meta( $bar, 'display_rules' );
		return array(
			'home'       => ! empty( $meta['home'] ),
			'post_types' => isset( $meta['post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $meta['post_types'] ) ) ) : array(),
		);
	}

	/**
	 * Whether the current request matches a bar's homepage / post-type rules.
	 *
	 * "Homepage" is the front page, whether it shows a static page or the
	 * latest posts.
	 *
	 * @since 2.4.0
	 * @param array $rules From display_rules().
	 * @return bool
	 */
	private function matches_rules( $rules ) {
		if ( $rules['home'] && ( is_front_page() || ( is_home() && 'posts' === get_option( 'show_on_front' ) ) ) ) {
			return true;
		}
		return $rules['post_types'] && is_singular( $rules['post_types'] );
	}

	/**
	 * Post IDs that represent the current request, for page targeting.
	 *
	 * Only real posts (pages, posts, products...) count, so a category or tag
	 * archive can never collide with a page that shares its numeric ID.
	 *
	 * @since 2.3.1
	 * @return int[]
	 */
	private function current_page_ids() {
		$ids    = array();
		$object = get_queried_object();
		if ( $object instanceof WP_Post ) {
			$ids[] = (int) $object->ID;
		}
		// The WooCommerce Shop page renders as a product archive, so its page ID
		// is not the queried object. Match it explicitly.
		if ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() ) {
			$shop = (int) wc_get_page_id( 'shop' );
			if ( $shop > 0 ) {
				$ids[] = $shop;
			}
		}
		return $ids;
	}

	/**
	 * Check user login status for a bar.
	 *
	 * @param object $bar Bar object.
	 * @return bool
	 */
	private function bar_passes_user_status( $bar ) {
		if ( 'all' === $bar->user_status ) {
			return true;
		}
		if ( 'logged_in' === $bar->user_status ) {
			return is_user_logged_in();
		}
		if ( 'logged_out' === $bar->user_status ) {
			return ! is_user_logged_in();
		}
		return true;
	}

	/**
	 * Check that at least one device type is enabled for a bar.
	 *
	 * @param object $bar Bar object.
	 * @return bool
	 */
	private function bar_passes_device( $bar ) {
		return ( $bar->show_desktop || $bar->show_tablet || $bar->show_mobile );
	}

	/**
	 * Render eligible bars in wp_footer.
	 */
	public function render_bars() {
		$bars = $this->get_eligible_bars();
		if ( empty( $bars ) ) {
			return;
		}
		foreach ( $bars as $bar ) {
			$this->render_bar( $bar );
		}
	}

	/**
	 * Render a single bar's HTML.
	 *
	 * Three hook points let Pro and free bar-type classes customise output:
	 *   noticepulse_bar_inline_styles    — override background (e.g. gradient)
	 *   noticepulse_bar_data_attributes  — add data-* attrs (countdown, triggers, GDPR, etc.)
	 *
	 * @param object $bar Bar object.
	 */
	public function render_bar( $bar, $args = array() ) {
		$bar_id = absint( $bar->id );

		// Inline: drawn inside content by the NoticePulse Bar block (2.4.0)
		// instead of pinned to the top or bottom of the page.
		$inline = ! empty( $args['inline'] );

		// Build device CSS classes.
		$device_classes = array();
		if ( ! $bar->show_desktop ) {
			$device_classes[] = 'np-hide-desktop';
		}
		if ( ! $bar->show_tablet ) {
			$device_classes[] = 'np-hide-tablet';
		}
		if ( ! $bar->show_mobile ) {
			$device_classes[] = 'np-hide-mobile';
		}

		// Build inline styles.
		// FIX: Include --np-btn-bg and --np-btn-txt as CSS custom properties so
		// JS button-building scripts can read user's saved colors via getComputedStyle.
		// --np-btn-radius lets EVERY bar type's button (GDPR / email / coupon /
		// call / carousel) honour the Button Style setting — not just the
		// standard CTA. Feature button CSS reads var(--np-btn-radius).
		$bar_style = sprintf(
			'background-color:%s;color:%s;--np-btn-bg:%s;--np-btn-txt:%s;--np-btn-radius:%s;',
			esc_attr( sanitize_hex_color( $bar->bg_color ) ),
			esc_attr( sanitize_hex_color( $bar->text_color ) ),
			esc_attr( sanitize_hex_color( $bar->btn_bg_color ) ),
			esc_attr( sanitize_hex_color( $bar->btn_txt_color ) ),
			esc_attr( $this->get_border_radius( $bar->btn_radius ) )
		);

		/**
		 * Filter the bar's inline style string.
		 *
		 * Pro uses this to replace the solid background with a gradient.
		 * Google Fonts uses it to inject font-family.
		 *
		 * @since 2.0.0
		 * @param string $bar_style CSS style string.
		 * @param object $bar       Bar object.
		 */
		$bar_style = apply_filters( 'noticepulse_bar_inline_styles', $bar_style, $bar );

		$btn_style = sprintf(
			'background-color:%s;color:%s;',
			esc_attr( sanitize_hex_color( $bar->btn_bg_color ) ),
			esc_attr( sanitize_hex_color( $bar->btn_txt_color ) )
		);

		$close_style = sprintf(
			'color:%s;',
			esc_attr( sanitize_hex_color( $bar->close_color ) )
		);

		// Build data attributes.
		$data_attrs = sprintf(
			'data-bar-id="%d" data-position="%s" data-sticky="%s" data-cookie-days="%d" data-bar-type="%s"',
			$bar_id,
			esc_attr( $bar->position ),
			$bar->is_sticky ? '1' : '0',
			absint( $bar->cookie_days ),
			esc_attr( isset( $bar->bar_type ) ? $bar->bar_type : 'standard' )
		);
		if ( $inline ) {
			$data_attrs .= ' data-inline="1"';
		}

		/**
		 * Filter the bar element's data-* attributes string.
		 *
		 * Pro uses this to add: data-countdown-end, data-trigger-type,
		 * data-geo-match, data-ab-variant, data-ga4-id etc.
		 * Free bar types use it to add: data-gdpr, data-ticker, data-phone.
		 *
		 * @since 2.0.0
		 * @param string $data_attrs Space-separated data-* attribute string.
		 * @param object $bar        Bar object.
		 */
		$data_attrs = apply_filters( 'noticepulse_bar_data_attributes', $data_attrs, $bar );

		$position_class = ( 'bottom' === $bar->position ) ? 'np-bar--bottom' : 'np-bar--top';
		$sticky_class   = $bar->is_sticky ? 'np-bar--sticky' : '';
		if ( $inline ) {
			$position_class = 'np-bar--inline';
			$sticky_class   = '';
		}
		$size_class     = 'np-bar--size-' . sanitize_html_class( $bar->font_size );
		$padding_class  = 'np-bar--padding-' . sanitize_html_class( $bar->bar_padding );
		$align_class    = 'np-bar--align-' . sanitize_html_class( $bar->text_align );
		$type_class     = 'np-bar--type-' . sanitize_html_class( isset( $bar->bar_type ) ? $bar->bar_type : 'standard' );
		$device_class   = implode( ' ', $device_classes );

		// Hide the GDPR "Decline" button when the Elements toggle is off. The
		// feature script still builds it; CSS hides it (no front-end JS change).
		$np_el_all      = NoticePulse_DB::get_meta( $bar, 'elements' );
		$np_decline_off = ( 'gdpr' === ( isset( $bar->bar_type ) ? $bar->bar_type : 'standard' ) )
			&& isset( $np_el_all['decline']['enabled'] ) && ! $np_el_all['decline']['enabled'];

		$all_classes = trim( implode( ' ', array_filter( array(
			'np-bar',
			$position_class,
			$sticky_class,
			$size_class,
			$padding_class,
			$align_class,
			$type_class,
			$device_class,
			$np_decline_off ? 'np-hide-decline' : '',
		) ) ) );

		?>
		<div class="<?php echo esc_attr( $all_classes ); ?>" style="<?php echo esc_attr( $bar_style ); ?>" <?php echo $data_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> role="<?php echo esc_attr( $inline ? 'region' : 'banner' ); ?>" aria-label="<?php esc_attr_e( 'Site notification', 'noticepulse' ); ?>">
			<div class="np-bar__inner">
				<div class="np-bar__content">
					<?php
					$np_type   = isset( $bar->bar_type ) ? $bar->bar_type : 'standard';
					$np_el     = NoticePulse_DB::get_meta( $bar, 'elements' );
					$np_icon   = ! empty( $np_el['icon']['enabled'] ) && '' !== ( $np_el['icon']['value'] ?? '' );
					$np_msg_on = isset( $np_el['message']['enabled'] ) ? (bool) $np_el['message']['enabled'] : true;
					if ( 'ticker' === $np_type || 'marquee' === $np_type ) { $np_msg_on = true; } // carousel/marquee need the message node to exist.
					$np_cta_on = isset( $np_el['cta']['enabled'] ) ? (bool) $np_el['cta']['enabled'] : true;

					// A feature module may fully own the markup for its own bar type.
					// Default false → core renders the standard icon/message/CTA below.
					$np_custom = apply_filters( 'noticepulse_render_bar_type', false, $np_type, $bar );
					?>
					<?php if ( false !== $np_custom ) : ?>
						<?php echo wp_kses_post( $np_custom ); ?>
					<?php else : ?>
					<?php if ( $np_icon ) : ?><span class="np-bar__icon"><?php echo esc_html( $np_el['icon']['value'] ); ?></span><?php endif; ?>
					<?php if ( $np_msg_on ) : ?><span class="np-bar__message"><?php echo wp_kses( apply_filters( 'noticepulse_bar_message', $bar->message, $bar ), $this->allowed_message_tags() ); ?></span><?php endif; ?>
					<?php if ( ! empty( $bar->cta_label ) && $np_cta_on ) : // label alone is enough; URL is optional ?>
						<a class="np-bar__cta"
							href="<?php echo ! empty( $bar->cta_url ) ? esc_url( $bar->cta_url ) : '#'; ?>"
							target="<?php echo esc_attr( $bar->cta_target ); ?>"
							rel="<?php echo ( '_blank' === $bar->cta_target ) ? 'noopener noreferrer' : ''; ?>"
							style="<?php echo esc_attr( $btn_style ); ?> border-radius: <?php echo esc_attr( $this->get_border_radius( $bar->btn_radius ) ); ?>;"
							data-bar-id="<?php echo esc_attr( $bar_id ); ?>"
							aria-label="<?php echo esc_attr( $bar->cta_label ); ?>"
						><?php echo esc_html( $bar->cta_label ); ?></a>
					<?php endif; ?>
					<?php endif; // noticepulse_render_bar_type ?>
				</div>

				<?php if ( $bar->show_close && ! $inline ) : ?>
					<button class="np-bar__close"
						style="<?php echo esc_attr( $close_style ); ?>"
						data-bar-id="<?php echo esc_attr( $bar_id ); ?>"
						aria-label="<?php esc_attr_e( 'Close notification', 'noticepulse' ); ?>"
						type="button"
					>&times;</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Get CSS border-radius value from slug.
	 *
	 * @param string $radius_slug sharp|rounded|pill.
	 * @return string CSS value.
	 */
	private function get_border_radius( $radius_slug ) {
		$map = array(
			'sharp'   => '0px',
			'rounded' => '4px',
			'pill'    => '50px',
		);
		return isset( $map[ $radius_slug ] ) ? $map[ $radius_slug ] : '4px';
	}

	/**
	 * Allowed HTML tags for bar message content.
	 *
	 * @return array
	 */
	private function allowed_message_tags() {
		return array(
			'strong' => array(),
			'em'     => array(),
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'span'   => array(
				'class' => array(),
				'style' => array(),
			),
			'br'     => array(),
		);
	}

	/**
	 * Handle AJAX analytics tracking.
	 */
	public function handle_tracking() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'noticepulse_track' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		$bar_id     = isset( $_POST['bar_id'] )     ? absint( $_POST['bar_id'] )             : 0;
		$event_type = isset( $_POST['event_type'] ) ? sanitize_key( $_POST['event_type'] )   : '';

		if ( ! $bar_id || ! in_array( $event_type, array( 'impression', 'click' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid parameters.' ), 400 );
		}

		$bar = NoticePulse_DB::get_bar( $bar_id );
		if ( ! $bar ) {
			wp_send_json_error( array( 'message' => 'Bar not found.' ), 404 );
		}

		$recorded = NoticePulse_Analytics::record_event( $bar_id, $event_type );

		if ( $recorded ) {
			wp_send_json_success();
		} else {
			wp_send_json_error( array( 'message' => 'Could not record event.' ), 500 );
		}
	}
}
