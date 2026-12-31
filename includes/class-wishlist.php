<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PB_Wishlist {
	private static $instance = null;
	private $single_rendered = false;
	const COOKIE_NAME = 'auto_commerce_wishlist';
	const META_KEY = '_auto_commerce_wishlist';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'render_single_button' ) );
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_single_button' ), 35 );
		add_action( 'woocommerce_after_shop_loop_item', array( $this, 'render_archive_button' ), 15 );
		add_filter( 'render_block_woocommerce/product-button', array( $this, 'render_block_button' ), 10, 3 );
		add_shortcode( 'auto_commerce_wishlist', array( $this, 'render_wishlist_page' ) );
		add_shortcode( 'auto_commerce_wishlist_count', array( $this, 'render_count_shortcode' ) );
		add_shortcode( 'auto_commerce_wishlist_button', array( $this, 'button_shortcode' ) );
		add_filter( 'wp_nav_menu_objects', array( $this, 'add_menu_badge' ) );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'cart_item_button' ), 20, 3 );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'account_menu' ) );
		add_filter( 'woocommerce_get_endpoint_url', array( $this, 'account_url' ), 10, 4 );
		add_action( 'wp_login', array( $this, 'merge_cookie_into_user' ), 10, 2 );
		foreach ( array( 'state', 'toggle', 'move_all', 'move_one' ) as $action ) {
			$method = 'ajax_' . $action;
			add_action( 'wp_ajax_auto_commerce_wishlist_' . $action, array( $this, $method ) );
			add_action( 'wp_ajax_nopriv_auto_commerce_wishlist_' . $action, array( $this, $method ) );
		}
	}

	public function assets() {
		wp_enqueue_style( 'auto-commerce-wishlist', PB_WISHLIST_URL . 'assets/css/wishlist.css', array(), PB_WISHLIST_VERSION );
		$color = sanitize_hex_color( PB_Wishlist_Theme_Color_Detector::get_accent_color() ) ?: '#b8860b';
		wp_add_inline_style( 'auto-commerce-wishlist', ':root{--auto-commerce-wishlist-accent:' . $color . ';}' );
		wp_enqueue_script( 'auto-commerce-wishlist', PB_WISHLIST_URL . 'assets/js/wishlist.js', array( 'jquery' ), PB_WISHLIST_VERSION, true );
		wp_localize_script( 'auto-commerce-wishlist', 'AutoCommerceWishlist', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'strings' => array(
				'add' => __( 'Add to Wishlist', 'auto-commerce-wishlist' ),
				'remove' => __( 'Remove from wishlist', 'auto-commerce-wishlist' ),
				'saved' => __( 'Saved', 'auto-commerce-wishlist' ),
				'added' => __( 'Product saved to wishlist.', 'auto-commerce-wishlist' ),
				'removed' => __( 'Product removed from wishlist.', 'auto-commerce-wishlist' ),
				'error' => __( 'Could not update your wishlist. Please try again.', 'auto-commerce-wishlist' ),
				'moving' => __( 'Moving…', 'auto-commerce-wishlist' ),
				'copied' => __( 'Link copied!', 'auto-commerce-wishlist' ),
				'copy' => __( 'Copy this link:', 'auto-commerce-wishlist' ),
			),
		) );
	}

	// Preserve associative ID => timestamp maps; only sequential arrays are legacy ID lists.
	public static function normalize( $items ) {
		if ( ! is_array( $items ) || empty( $items ) ) {
			return array();
		}
		$legacy = array_keys( $items ) === range( 0, count( $items ) - 1 );
		$clean = array();
		foreach ( $items as $key => $value ) {
			if ( ! is_numeric( $value ) ) {
				continue;
			}
			$id = absint( $legacy ? $value : $key );
			if ( $id ) {
				$clean[ $id ] = $legacy ? time() : min( time(), absint( $value ) ?: time() );
			}
		}
		return $clean;
	}

	public function get_items() {
		if ( is_user_logged_in() ) {
			return self::normalize( get_user_meta( get_current_user_id(), self::META_KEY, true ) );
		}
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) && is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return self::normalize( json_decode( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ), true ) );
		}
		return array();
	}

	private function save_items( $items ) {
		if ( is_user_logged_in() ) {
			$removed = array_diff_key( $this->get_items(), $items );
			if ( $removed ) {
				foreach ( array( '_auto_commerce_wishlist_reminder_sent', '_auto_commerce_wishlist_stock_notified' ) as $meta_key ) {
					$sent = get_user_meta( get_current_user_id(), $meta_key, true );
					if ( is_array( $sent ) ) {
						update_user_meta( get_current_user_id(), $meta_key, array_diff_key( $sent, $removed ) );
					}
				}
			}
			update_user_meta( get_current_user_id(), self::META_KEY, $items );
			delete_transient( 'auto_commerce_wishlist_report_data' );
		} else {
			$json = wp_json_encode( $items );
			wc_setcookie( self::COOKIE_NAME, $json, time() + 30 * DAY_IN_SECONDS, is_ssl(), true );
			$_COOKIE[ self::COOKIE_NAME ] = $json;
		}
	}

	public function merge_cookie_into_user( $login, $user ) {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return;
		}
		$guest = self::normalize( json_decode( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ), true ) );
		$existing = self::normalize( get_user_meta( $user->ID, self::META_KEY, true ) );
		foreach ( $guest as $id => $time ) {
			if ( self::public_product( $id ) ) {
				$existing[ $id ] = isset( $existing[ $id ] ) ? min( $existing[ $id ], $time ) : $time;
			}
		}
		update_user_meta( $user->ID, self::META_KEY, $existing );
		delete_transient( 'auto_commerce_wishlist_report_data' );
		wc_setcookie( self::COOKIE_NAME, '', time() - HOUR_IN_SECONDS );
		unset( $_COOKIE[ self::COOKIE_NAME ] );
	}

	public static function public_product( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product || 'publish' !== $product->get_status() || post_password_required( $id ) || get_post_field( 'post_password', $id ) ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent || 'publish' !== $parent->get_status() || get_post_field( 'post_password', $parent->get_id() ) ) {
				return false;
			}
		}
		return $product;
	}

	public function render_single_button() {
		if ( ! $this->single_rendered && PB_Wishlist_Settings::show_on_single() ) {
			global $product;
			if ( $product instanceof WC_Product ) {
				$this->single_rendered = true;
				echo $this->button_html( $product->get_id(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	public function render_archive_button() {
		if ( PB_Wishlist_Settings::show_on_archive() ) {
			$this->render_button();
		}
	}

	public function render_button() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo $this->button_html( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	public function render_block_button( $content, $block, $instance ) {
		if ( ! PB_Wishlist_Settings::show_on_archive() || is_admin() || false !== strpos( $content, 'auto-commerce-wishlist-btn' ) ) {
			return $content;
		}
		$id = isset( $instance->context['postId'] ) ? absint( $instance->context['postId'] ) : 0;
		return $id && 'product' === get_post_type( $id ) ? $content . $this->button_html( $id ) : $content;
	}

	public function button_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'auto_commerce_wishlist_button' );
		$id = absint( $atts['id'] ) ?: get_the_ID();
		return $this->button_html( $id );
	}

	private function button_html( $id, $single = false ) {
		$product = self::public_product( $id );
		if ( ! $product ) {
			return '';
		}
		$choices = PB_Wishlist_Settings::get_icon_choices();
		$icon = $choices[ PB_Wishlist_Settings::get_selected_icon() ]['svg'];
		$show = PB_Wishlist_Settings::get_show_label();
		return sprintf(
			'<button type="button" class="button auto-commerce-wishlist-btn%s" data-product-id="%d" data-parent-id="%d" data-variation-aware="%d" aria-pressed="false" aria-label="%s"><span class="auto-commerce-wishlist-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">%s</svg></span>%s</button>',
			$show ? '' : ' auto-commerce-wishlist-no-label', absint( $id ), absint( $id ), $single && $product->is_type( 'variable' ) ? 1 : 0,
			esc_attr__( 'Add to wishlist', 'auto-commerce-wishlist' ), $icon,
			$show ? '<span class="auto-commerce-wishlist-label">' . esc_html__( 'Add to Wishlist', 'auto-commerce-wishlist' ) . '</span>' : ''
		);
	}

	public function add_menu_badge( $items ) {
		$id = PB_Wishlist_Settings::get_wishlist_page_id();
		if ( is_admin() || ! $id ) {
			return $items;
		}
		$url = get_permalink( $id );
		if ( ! $url ) {
			return $items;
		}
		foreach ( $items as $item ) {
			if ( untrailingslashit( $item->url ) === untrailingslashit( $url ) && false === strpos( $item->title, 'auto-commerce-wishlist-menu-badge' ) ) {
				$item->title .= ' ' . $this->render_count_shortcode();
			}
		}
		return $items;
	}

	public function render_count_shortcode() {
		return '<span class="auto-commerce-wishlist-menu-badge" aria-live="polite">0</span>';
	}

	public static function wishlist_url() {
		$id = PB_Wishlist_Settings::get_wishlist_page_id();
		return $id && get_permalink( $id ) ? get_permalink( $id ) : home_url( '/wishlist/' );
	}

	public function cart_item_button( $name, $cart_item, $cart_item_key ) {
		if ( ! is_cart() || ! get_option( 'auto_commerce_wishlist_cart_button', true ) ) {
			return $name;
		}
		$id = ! empty( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : absint( $cart_item['product_id'] );
		return $name . '<div class="auto-commerce-wishlist-cart-save">' . $this->button_html( $id ) . '</div>';
	}

	public function account_menu( $items ) {
		if ( ! get_option( 'auto_commerce_wishlist_account_menu', true ) ) {
			return $items;
		}
		$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
		unset( $items['customer-logout'] );
		$items['acw-wishlist'] = __( 'Wishlist', 'auto-commerce-wishlist' );
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	public function account_url( $url, $endpoint, $value, $permalink ) {
		return 'acw-wishlist' === $endpoint ? self::wishlist_url() : $url;
	}

	private function payload( $items ) {
		$data = array( 'ids' => array_map( 'absint', array_keys( $items ) ), 'count' => count( $items ), 'nonce' => wp_create_nonce( 'auto_commerce_wishlist_nonce' ) );
		if ( ! empty( $_POST['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only display selection.
			$data['html'] = $this->wishlist_html( $items );
		}
		return $data;
	}

	public function ajax_state() {
		nocache_headers();
		wp_send_json_success( $this->payload( $this->get_items() ) );
	}

	public function ajax_toggle() {
		check_ajax_referer( 'auto_commerce_wishlist_nonce', 'nonce' );
		$id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$items = $this->get_items();
		$remove = isset( $_POST['operation'] ) && 'remove' === $_POST['operation'];
		$add = isset( $_POST['operation'] ) && 'add' === $_POST['operation'];
		if ( $remove || ( ! $add && isset( $items[ $id ] ) ) ) {
			unset( $items[ $id ] );
			$action = 'removed';
		} else {
			if ( ! self::public_product( $id ) ) {
				wp_send_json_error( array( 'message' => __( 'This product is unavailable.', 'auto-commerce-wishlist' ) ) );
			}
			if ( ! isset( $items[ $id ] ) && count( $items ) >= ( is_user_logged_in() ? 500 : 100 ) ) {
				wp_send_json_error( array( 'message' => __( 'Your wishlist is full. Remove an item first.', 'auto-commerce-wishlist' ) ) );
			}
			$items[ $id ] = isset( $items[ $id ] ) ? $items[ $id ] : time();
			$action = 'added';
		}
		$this->save_items( $items );
		wp_send_json_success( array_merge( $this->payload( $items ), array( 'action' => $action ) ) );
	}

	// Only items with all required WooCommerce variation attributes can be moved directly.
	public static function can_move( $product ) {
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return false;
		}
		if ( $product->is_type( 'simple' ) ) {
			return true;
		}
		if ( ! $product->is_type( 'variation' ) ) {
			return false;
		}
		foreach ( $product->get_variation_attributes() as $value ) {
			if ( '' === $value ) {
				return false;
			}
		}
		return true;
	}

	private function move( $items, $ids ) {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		$added = 0;
		foreach ( $ids as $id ) {
			if ( ! isset( $items[ $id ] ) ) {
				continue;
			}
			$product = self::public_product( $id );
			if ( ! self::can_move( $product ) ) {
				continue;
			}
			$variation = $product->is_type( 'variation' ) ? $id : 0;
			$parent = $variation ? $product->get_parent_id() : $id;
			$attrs = $variation ? $product->get_variation_attributes() : array();
			$valid = apply_filters( 'woocommerce_add_to_cart_validation', true, $parent, 1, $variation, $attrs, array() );
			if ( ! $valid ) {
				continue;
			}
			try {
				$key = WC()->cart->add_to_cart( $parent, 1, $variation, $attrs );
			} catch ( Exception $e ) {
				$key = false;
			}
			if ( $key ) {
				unset( $items[ $id ] );
				$added++;
			}
		}
		$this->save_items( $items );
		wp_send_json_success( array_merge( $this->payload( $items ), array(
			'added' => $added,
			'cart_url' => wc_get_cart_url(),
			'message' => $added ? sprintf( _n( '%d item moved to cart.', '%d items moved to cart.', $added, 'auto-commerce-wishlist' ), $added ) : __( 'No items could be moved. Check availability or select product options first.', 'auto-commerce-wishlist' ),
		) ) );
	}

	public function ajax_move_all() {
		check_ajax_referer( 'auto_commerce_wishlist_nonce', 'nonce' );
		$items = $this->get_items();
		$this->move( $items, array_keys( $items ) );
	}

	public function ajax_move_one() {
		check_ajax_referer( 'auto_commerce_wishlist_nonce', 'nonce' );
		$this->move( $this->get_items(), array( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 ) );
	}

	public function render_wishlist_page() {
		if ( isset( $_GET['pb_share'] ) && is_string( $_GET['pb_share'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only share.
			return PB_Wishlist_Share::render_shared_view( sanitize_text_field( wp_unslash( $_GET['pb_share'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		// Personal data is fetched after page load, never embedded in a cacheable page.
		return '<div class="auto-commerce-wishlist-view" aria-busy="true"><p>' . esc_html__( 'Loading your wishlist…', 'auto-commerce-wishlist' ) . '</p><noscript>' . esc_html__( 'Enable JavaScript to view your wishlist.', 'auto-commerce-wishlist' ) . '</noscript></div>';
	}

	private function wishlist_html( $items ) {
		if ( ! $items ) {
			return '<div class="auto-commerce-wishlist-empty"><p>' . esc_html__( 'Your wishlist is empty.', 'auto-commerce-wishlist' ) . '</p><a class="button" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Explore products', 'auto-commerce-wishlist' ) . '</a></div>';
		}
		arsort( $items );
		ob_start();
		?>
		<div class="auto-commerce-wishlist-toolbar">
			<button type="button" class="button auto-commerce-wishlist-move-all"><?php esc_html_e( 'Move All to Cart', 'auto-commerce-wishlist' ); ?></button>
			<?php echo PB_Wishlist_Share::render_share_buttons( array_keys( $items ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<label><?php esc_html_e( 'Search saved items', 'auto-commerce-wishlist' ); ?> <input type="search" class="auto-commerce-wishlist-search"></label>
		</div>
		<div class="auto-commerce-wishlist-grid">
			<?php foreach ( $items as $id => $timestamp ) :
				$product = self::public_product( $id ); ?>
				<article class="auto-commerce-wishlist-item">
					<?php if ( $product ) : ?>
						<a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo wp_kses_post( $product->get_image( 'medium' ) ); ?><h3><?php echo esc_html( $product->get_name() ); ?></h3></a>
						<div class="auto-commerce-wishlist-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
						<div class="auto-commerce-wishlist-stock"><?php echo wp_kses_post( wc_get_stock_html( $product ) ); ?></div>
					<?php else : ?>
						<h3><?php esc_html_e( 'Unavailable product', 'auto-commerce-wishlist' ); ?></h3>
					<?php endif; ?>
					<div class="auto-commerce-wishlist-actions">
						<?php if ( self::can_move( $product ) ) : ?>
							<button type="button" class="button auto-commerce-wishlist-move-one" data-product-id="<?php echo absint( $id ); ?>"><?php esc_html_e( 'Move to Cart', 'auto-commerce-wishlist' ); ?></button>
						<?php elseif ( $product ) : ?>
							<a class="button" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php esc_html_e( 'View product', 'auto-commerce-wishlist' ); ?></a>
						<?php endif; ?>
						<button type="button" class="button auto-commerce-wishlist-remove" data-product-id="<?php echo absint( $id ); ?>"><?php esc_html_e( 'Remove', 'auto-commerce-wishlist' ); ?></button>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
