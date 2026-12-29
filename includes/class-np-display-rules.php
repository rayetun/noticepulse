<?php
/**
 * NoticePulse — extra page rules.
 *
 * Two additions to "Only these pages" / "All pages except…":
 *   - Homepage: the front page, including a front page that lists the latest
 *     posts (which has no page to pick).
 *   - Whole post types: e.g. every post, or every product.
 * Stored in bar_meta.display_rules; read by NoticePulse_Public.
 *
 * Plus a "Hide NoticePulse bars on this page" box in the post editor, stored
 * as post meta `_noticepulse_hide_bars` (site-wide bars only; a NoticePulse
 * Bar block placed on the page still shows).
 *
 * @package NoticePulse
 * @since   2.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NoticePulse_Display_Rules {

	const HIDE_META = '_noticepulse_hide_bars';

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'noticepulse_save_bar_data', array( $this, 'save_fields' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_post' ), 10, 2 );
	}

	/**
	 * Post types a bar can target as a whole, as slug => plural label.
	 *
	 * @return array
	 */
	public static function post_type_options() {
		$options = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$options[ $type->name ] = $type->labels->name;
		}
		return $options;
	}

	/**
	 * Save the homepage / post-type rules into bar_meta.
	 *
	 * @param array $data Bar data being saved.
	 * @return array
	 */
	public function save_fields( $data ) {
		if (
			! isset( $_POST['noticepulse_nonce'] ) ||
			! wp_verify_nonce( sanitize_key( $_POST['noticepulse_nonce'] ), 'noticepulse_save_bar' )
		) {
			return $data;
		}

		$allowed = array_keys( self::post_type_options() );
		$types   = isset( $_POST['display_post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['display_post_types'] ) ) : array();
		$values  = array(
			'home'       => empty( $_POST['display_home'] ) ? 0 : 1,
			'post_types' => array_values( array_intersect( $types, $allowed ) ),
		);

		$data['bar_meta'] = NoticePulse_DB::set_meta( $data['bar_meta'] ?? '', 'display_rules', $values );
		return $data;
	}

	/**
	 * Add the box to every public post type's editor.
	 */
	public function add_meta_box() {
		foreach ( array_keys( self::post_type_options() ) as $post_type ) {
			add_meta_box(
				'noticepulse-hide-bars',
				__( 'NoticePulse', 'noticepulse' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'low'
			);
		}
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'noticepulse_hide_bars', 'noticepulse_hide_bars_nonce' );
		?>
		<label>
			<input type="checkbox" name="noticepulse_hide_bars" value="1" <?php checked( (bool) get_post_meta( $post->ID, self::HIDE_META, true ) ); ?>>
			<?php esc_html_e( 'Hide notification bars on this page', 'noticepulse' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Turns off every site-wide NoticePulse bar here. A NoticePulse Bar block placed in the content still shows.', 'noticepulse' ); ?></p>
		<?php
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_post( $post_id, $post ) {
		if ( ! isset( $_POST['noticepulse_hide_bars_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['noticepulse_hide_bars_nonce'] ), 'noticepulse_hide_bars' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['noticepulse_hide_bars'] ) ) {
			update_post_meta( $post_id, self::HIDE_META, 1 );
		} else {
			delete_post_meta( $post_id, self::HIDE_META );
		}
	}
}
