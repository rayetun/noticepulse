<?php
/**
 * NoticePulse — the NoticePulse Bar block.
 *
 * One dynamic block, `noticepulse/bar`, that draws an existing bar inside a
 * post or page instead of pinned to the top or bottom of the site. It offers
 * the bar types that make sense inline (Countdown, Marquee, WooCommerce Free
 * Shipping), each also listed as its own inserter variation.
 *
 * The block stores only the bar's ID. The bar is drawn by the same
 * NoticePulse_Public::render_bar() as site-wide bars (with `inline`), so its
 * text, design and analytics stay in one place. A block bar shows wherever it
 * is placed, whether or not the bar is switched on site-wide; page rules,
 * display triggers and the close button apply to site-wide bars only.
 *
 * @package NoticePulse
 * @since   2.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NoticePulse_Blocks {

	/**
	 * Bar types the block can show.
	 */
	const TYPES = array( 'countdown', 'marquee', 'woo_free_shipping' );

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Runs on `init` (from NoticePulse::init()).
	 */
	private function __construct() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		// The editor canvas styles named in block.json. (Not a front-end
		// `style`: classic themes would load it on every page. The front end
		// enqueues it in render(), only where the block is used.)
		wp_register_style( 'noticepulse-public', NOTICEPULSE_PLUGIN_URL . 'public/css/noticepulse-public.css', array(), NOTICEPULSE_VERSION );
		wp_register_style( 'np-marquee', NOTICEPULSE_PLUGIN_URL . 'public/css/np-marquee.css', array( 'noticepulse-public' ), NOTICEPULSE_VERSION );

		$type = register_block_type(
			NOTICEPULSE_PLUGIN_DIR . 'blocks/bar',
			array( 'render_callback' => array( $this, 'render' ) )
		);

		if ( $type && ! empty( $type->editor_script_handles ) ) {
			foreach ( $type->editor_script_handles as $handle ) {
				wp_set_script_translations( $handle, 'noticepulse' );
			}
		}

		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
	}

	/**
	 * The bars the editor can offer, plus links into NoticePulse.
	 */
	public function editor_data() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'noticepulse/bar' );
		if ( ! $type || empty( $type->editor_script_handles ) ) {
			return;
		}

		$bars = array();
		foreach ( NoticePulse_DB::get_all_bars() as $bar ) {
			if ( ! in_array( $bar->bar_type ?? '', self::TYPES, true ) ) {
				continue;
			}
			if ( 'woo_free_shipping' === $bar->bar_type && ! class_exists( 'WooCommerce' ) ) {
				continue;
			}
			$bars[] = array(
				'id'     => absint( $bar->id ),
				'name'   => '' !== trim( (string) $bar->name ) ? (string) $bar->name : sprintf( /* translators: %d: bar ID. */ __( 'Bar #%d', 'noticepulse' ), absint( $bar->id ) ),
				'type'   => (string) $bar->bar_type,
				'active' => (bool) $bar->is_active,
			);
		}

		$data = array(
			'bars'    => $bars,
			'woo'     => class_exists( 'WooCommerce' ),
			'newUrl'  => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=noticepulse&action=new' ) : '',
			'listUrl' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=noticepulse' ) : '',
		);

		wp_add_inline_script(
			$type->editor_script_handles[0],
			'window.noticepulseBlock = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * Draw the chosen bar.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$in_editor = defined( 'REST_REQUEST' ) && REST_REQUEST;
		$bar_id    = absint( $attributes['barId'] ?? 0 );
		$bar       = $bar_id ? NoticePulse_DB::get_bar( $bar_id ) : null;
		$type      = $bar ? (string) ( $bar->bar_type ?? '' ) : '';

		if ( ! $bar || ! in_array( $type, self::TYPES, true ) ) {
			return $in_editor ? $this->editor_notice( __( 'This bar no longer exists. Choose another in the block settings.', 'noticepulse' ) ) : '';
		}
		if ( 'woo_free_shipping' === $type && ! class_exists( 'NoticePulse_Woo_Shipping' ) ) {
			return $in_editor ? $this->editor_notice( __( 'Free-shipping bars need WooCommerce to be active.', 'noticepulse' ) ) : '';
		}
		if ( 'countdown' === $type && $this->countdown_over( $bar ) ) {
			return $in_editor ? $this->editor_notice( __( 'This countdown has ended, so it is hidden on the site. Set a new end date in NoticePulse.', 'noticepulse' ) ) : '';
		}

		NoticePulse_Public::enqueue_core();
		if ( 'countdown' === $type && class_exists( 'NoticePulse_Countdown' ) ) {
			NoticePulse_Countdown::enqueue_assets();
		} elseif ( 'marquee' === $type && class_exists( 'NoticePulse_Marquee' ) ) {
			NoticePulse_Marquee::enqueue_assets();
		} elseif ( 'woo_free_shipping' === $type ) {
			NoticePulse_Woo_Shipping::enqueue_assets();
		}

		// The editor preview has no cart: show the tokens as an empty-cart
		// example rather than dropping them.
		if ( $in_editor ) {
			add_filter( 'noticepulse_bar_message', array( $this, 'sample_tokens' ), 5, 2 );
		}

		ob_start();
		// Escaped where it is built, as for site-wide bars in wp_footer.
		NoticePulse_Public::get_instance()->render_bar( $bar, array( 'inline' => true ) );
		$html = (string) ob_get_clean();

		if ( $in_editor ) {
			remove_filter( 'noticepulse_bar_message', array( $this, 'sample_tokens' ), 5 );
		}

		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * Whether a countdown bar's end has passed and it hides itself then.
	 *
	 * @param object $bar Bar row.
	 * @return bool
	 */
	private function countdown_over( $bar ) {
		$meta = NoticePulse_DB::get_meta( $bar, 'countdown' );
		$end  = ! empty( $meta['end'] ) ? strtotime( $meta['end'] ) : 0;
		return $end && $end < time() && (int) ( $meta['hide_on_expire'] ?? 1 );
	}

	/**
	 * Editor preview: cart tokens as an empty cart (the goal when one is set).
	 *
	 * @param string $message Bar message.
	 * @param object $bar     Bar row.
	 * @return string
	 */
	public function sample_tokens( $message, $bar ) {
		$goal = (float) ( NoticePulse_DB::get_meta( $bar, 'woo' )['goal_override'] ?? 0 );
		$fmt  = static function ( $amount ) {
			return function_exists( 'wc_price' )
				? html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' )
				: number_format_i18n( (float) $amount, 2 );
		};
		return str_replace(
			array( '{free_shipping_left}', '{free_shipping_goal}', '{cart_total}' ),
			$goal > 0 ? array( $fmt( $goal ), $fmt( $goal ), $fmt( 0 ) ) : array( '…', '…', '…' ),
			(string) $message
		);
	}

	/**
	 * A short note shown in the editor only.
	 *
	 * @param string $text Note.
	 * @return string
	 */
	private function editor_notice( $text ) {
		return sprintf( '<div %1$s><p>%2$s</p></div>', get_block_wrapper_attributes(), esc_html( $text ) );
	}
}
