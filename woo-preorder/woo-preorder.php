<?php
/**
 * Plugin Name: Woo Pre-Order
 * Description: Fitur pre-order untuk WooCommerce tanpa plugin pihak ketiga. Menandai produk sebagai pre-order, menghitung estimasi kirim per produk, custom order status, dan email konfirmasi.
 * Version:     1.0.3
 * Author:      Tim Internal
 * Text Domain: woo-preorder
 * Requires PHP: 7.4
 *
 * Plugin ini sengaja dibuat payment-agnostic & shipping-agnostic.
 * Tidak ada kode yang terikat ke Midtrans, ePeken, COD, atau BACS.
 * Saat go-live (ganti BACS -> Midtrans, aktifkan ePeken), plugin ini
 * TIDAK perlu diubah.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Cegah akses langsung.
}

// ---------------------------------------------------------------------------
// Konstanta plugin
// ---------------------------------------------------------------------------
define( 'WPO_VERSION', '1.0.3' );
define( 'WPO_PLUGIN_FILE', __FILE__ );
define( 'WPO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Slug status custom. WordPress menyimpan status order dengan prefix "wc-".
// Jadi key internal = "wc-preorder", tapi slug yang dipakai di update_status() = "preorder".
define( 'WPO_STATUS_SLUG', 'preorder' );
define( 'WPO_STATUS_KEY', 'wc-preorder' );

// Meta key (dipakai konsisten di seluruh plugin, makanya dijadikan konstanta).
define( 'WPO_PRODUCT_META_ENABLED', '_wpo_is_preorder' );      // 'yes' / '' pada produk
define( 'WPO_PRODUCT_META_LEADTIME', '_wpo_lead_time_days' );  // angka hari pada produk
define( 'WPO_ORDER_META_SHIP_DATE', '_wpo_estimated_ship_date' ); // snapshot tanggal di order
define( 'WPO_ORDER_META_IS_PREORDER', '_wpo_order_has_preorder' ); // penanda cepat di order

/**
 * Bootstrap plugin.
 *
 * Dijalankan di 'plugins_loaded' supaya kita bisa memastikan WooCommerce
 * sudah ter-load lebih dulu. Kalau WooCommerce tidak aktif, plugin berhenti
 * dengan rapi (admin notice) dan TIDAK menyebabkan fatal error.
 */
function wpo_bootstrap() {

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Woo Pre-Order membutuhkan WooCommerce yang aktif untuk dapat berfungsi.', 'woo-preorder' );
			echo '</p></div>';
		} );
		return;
	}

	// Muat semua class komponen.
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-helpers.php';
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-settings.php';
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-status.php';
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-product.php';
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-order.php';
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-frontend.php';
	require_once WPO_PLUGIN_DIR . 'includes/class-wpo-emails.php';

	// Inisialisasi tiap komponen. Tiap class punya satu tanggung jawab.
	// Tiap class hanya MENDAFTARKAN hook di sini; eksekusi yang memakai
	// fungsi terjemahan baru berjalan pada 'init' atau setelahnya.
	WPO_Status::init();
	WPO_Settings::init();
	WPO_Product::init();
	WPO_Order::init();
	WPO_Frontend::init();
	WPO_Emails::init();
}
add_action( 'plugins_loaded', 'wpo_bootstrap' );

/**
 * Muat file terjemahan (text domain) pada hook 'init'.
 *
 * WordPress 6.7+ memunculkan notice "_load_textdomain_just_in_time was
 * called incorrectly" jika fungsi terjemahan dipanggil sebelum 'init'.
 * Memuat text domain di 'init' adalah waktu yang benar dan menghilangkan
 * notice tersebut.
 */
add_action( 'init', function () {
	load_plugin_textdomain(
		'woo-preorder',
		false,
		dirname( plugin_basename( WPO_PLUGIN_FILE ) ) . '/languages'
	);
} );

/**
 * Deklarasi kompatibilitas dengan HPOS (High Performance Order Storage).
 * WooCommerce modern menyimpan order di tabel custom, bukan wp_posts.
 * Plugin ini memang HPOS-safe (selalu pakai API WC_Order), jadi kita
 * deklarasikan dukungannya secara eksplisit.
 */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			WPO_PLUGIN_FILE,
			true
		);
	}
} );

/**
 * Saat aktivasi: register status lalu flush rewrite rules sekali,
 * supaya filter status order langsung tampil di admin tanpa perlu
 * kunjungan halaman tambahan.
 */
register_activation_hook( __FILE__, function () {
	// Pastikan default setting tersimpan saat pertama aktif.
	if ( false === get_option( 'wpo_settings' ) ) {
		add_option( 'wpo_settings', array(
			'leadtime_mode' => 'calendar', // 'calendar' | 'business'
			'holidays'      => '',          // daftar tanggal libur, 1 per baris (YYYY-MM-DD)
			'notice_text'   => 'Produk ini pre-order. Estimasi pengiriman {n} hari setelah pembayaran berhasil.',
		) );
	}
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );
