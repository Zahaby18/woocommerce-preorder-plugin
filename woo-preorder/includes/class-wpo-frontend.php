<?php
/**
 * Penyesuaian tampilan di sisi pembeli (frontend).
 *
 *  - Tombol "Add to Cart" -> "Pre-Order" pada produk pre-order.
 *  - Badge "PRE-ORDER" pada gambar produk (single + loop/shop).
 *  - Notice estimasi pengiriman di halaman produk.
 *  - Label pada item pre-order di keranjang & checkout.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Frontend {

	public static function init() {
		// Teks tombol di halaman produk tunggal.
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( __CLASS__, 'single_button_text' ), 10, 2 );
		// Teks tombol di halaman shop/arsip (loop).
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'loop_button_text' ), 10, 2 );

		// Badge "PRE-ORDER" pada gambar produk.
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'badge_single' ), 25 );
		add_action( 'woocommerce_before_shop_loop_item_title', array( __CLASS__, 'badge_loop' ), 15 );

		// Notice estimasi di halaman produk tunggal (di bawah harga).
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'single_notice' ), 25 );

		// Label pada nama item di keranjang & checkout.
		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'cart_item_label' ), 10, 3 );

		// Notice ringkas di atas keranjang & checkout bila ada item pre-order.
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'cart_notice' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'cart_notice' ) );

		// Muat CSS kecil untuk badge & notice.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function enqueue_assets() {
		wp_enqueue_style(
			'wpo-frontend',
			WPO_PLUGIN_URL . 'assets/css/preorder.css',
			array(),
			WPO_VERSION
		);
	}

	/**
	 * Teks tombol pada halaman produk tunggal.
	 */
	public static function single_button_text( $text, $product ) {
		if ( $product && WPO_Helpers::is_product_preorder( $product ) ) {
			return __( 'Pre-Order Sekarang', 'woo-preorder' );
		}
		return $text;
	}

	/**
	 * Teks tombol pada loop/shop. Hanya diganti bila tombol memang
	 * tombol "add to cart" biasa (produk simple & purchasable).
	 */
	public static function loop_button_text( $text, $product ) {
		if ( $product && WPO_Helpers::is_product_preorder( $product ) && $product->is_purchasable() && $product->is_in_stock() ) {
			return __( 'Pre-Order', 'woo-preorder' );
		}
		return $text;
	}

	/**
	 * Badge pada halaman produk tunggal.
	 */
	public static function badge_single() {
		global $product;
		if ( $product && WPO_Helpers::is_product_preorder( $product ) ) {
			echo '<span class="wpo-badge wpo-badge--single">' . esc_html__( 'PRE-ORDER', 'woo-preorder' ) . '</span>';
		}
	}

	/**
	 * Badge pada item di loop/shop.
	 */
	public static function badge_loop() {
		global $product;
		if ( $product && WPO_Helpers::is_product_preorder( $product ) ) {
			echo '<span class="wpo-badge wpo-badge--loop">' . esc_html__( 'PRE-ORDER', 'woo-preorder' ) . '</span>';
		}
	}

	/**
	 * Notice estimasi di halaman produk tunggal.
	 *
	 * Estimasi dihitung dari "hari ini" sebagai gambaran untuk pembeli.
	 * Estimasi final yang mengikat tetap dihitung saat order dibayar
	 * (lihat WPO_Order::store_ship_date_snapshot).
	 */
	public static function single_notice() {
		global $product;
		if ( ! $product || ! WPO_Helpers::is_product_preorder( $product ) ) {
			return;
		}

		$lead     = WPO_Helpers::get_product_lead_time( $product );
		$settings = WPO_Settings::get_settings();
		$template = isset( $settings['notice_text'] ) ? $settings['notice_text'] : '';

		// Ganti placeholder {n} dengan angka lead time.
		$text = str_replace( '{n}', (string) $lead, $template );

		// Tanggal estimasi indikatif dari hari ini.
		$est         = WPO_Helpers::calculate_ship_date( $lead );
		$est_display = WPO_Helpers::format_display_date( $est );

		echo '<div class="wpo-product-notice">';
		echo '<p class="wpo-product-notice__main">' . esc_html( $text ) . '</p>';
		if ( $est_display ) {
			echo '<p class="wpo-product-notice__date">';
			printf(
				/* translators: %s: tanggal estimasi */
				esc_html__( 'Jika dibayar hari ini, estimasi siap kirim sekitar %s.', 'woo-preorder' ),
				'<strong>' . esc_html( $est_display ) . '</strong>'
			);
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * Tambah label "(Pre-Order)" pada nama item di keranjang/checkout.
	 *
	 * @param string $name
	 * @param array  $cart_item
	 * @param string $cart_item_key
	 */
	public static function cart_item_label( $name, $cart_item, $cart_item_key ) {
		$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
		if ( $product && WPO_Helpers::is_product_preorder( $product ) ) {
			$lead = WPO_Helpers::get_product_lead_time( $product );
			$name .= ' <span class="wpo-cart-tag">' . sprintf(
				/* translators: %d: jumlah hari */
				esc_html__( '(Pre-Order — lead time %d hari)', 'woo-preorder' ),
				$lead
			) . '</span>';
		}
		return $name;
	}

	/**
	 * Notice di atas keranjang/checkout jika keranjang mengandung
	 * minimal satu item pre-order. Menjelaskan bahwa seluruh pesanan
	 * dikirim bersamaan mengikuti lead time terlama.
	 */
	public static function cart_notice() {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$max_lead     = 0;
		$has_preorder = false;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( $product && WPO_Helpers::is_product_preorder( $product ) ) {
				$has_preorder = true;
				$max_lead     = max( $max_lead, WPO_Helpers::get_product_lead_time( $product ) );
			}
		}

		if ( ! $has_preorder ) {
			return;
		}

		$est         = WPO_Helpers::calculate_ship_date( $max_lead );
		$est_display = WPO_Helpers::format_display_date( $est );

		echo '<div class="woocommerce-info wpo-cart-notice">';
		printf(
			/* translators: 1: jumlah hari, 2: tanggal estimasi */
			esc_html__( 'Keranjang kamu berisi produk pre-order. Seluruh pesanan akan dikirim bersamaan setelah produk pre-order siap (estimasi %1$d hari, sekitar %2$s).', 'woo-preorder' ),
			(int) $max_lead,
			esc_html( $est_display )
		);
		echo '</div>';
	}
}
