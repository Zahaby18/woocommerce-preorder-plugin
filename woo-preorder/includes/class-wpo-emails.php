<?php
/**
 * Pendaftar email Pre-Order.
 *
 * Class email aktual (WPO_Email_Preorder) berada di file terpisah
 * 'class-wpo-email-preorder.php' dan baru di-require DI DALAM callback
 * 'woocommerce_email_classes'. Alasannya: class induk WC_Email baru
 * tersedia saat WooCommerce memuat sistem email-nya. Me-require lebih
 * dini (mis. saat plugins_loaded) menyebabkan fatal error
 * "Class 'WC_Email' not found".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Emails {

	public static function init() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_email_class' ) );

		// Picu email saat order masuk status "preorder".
		// Memakai hook SPESIFIK 'woocommerce_order_status_preorder' (bukan
		// 'woocommerce_order_status_changed' yang umum) karena hook spesifik
		// ini di-fire WooCommerce untuk SEMUA jalur menuju status preorder:
		// baik interceptor otomatis (processing -> preorder) maupun
		// perubahan manual oleh admin (mis. on-hold -> preorder langsung).
		add_action( 'woocommerce_order_status_' . WPO_STATUS_SLUG, array( __CLASS__, 'trigger_on_preorder' ), 20, 2 );
	}

	/**
	 * Picu action kustom yang di-listen oleh email class.
	 *
	 * PENTING: sebelum mem-fire action, kita panggil WC()->mailer().
	 * Pemanggilan ini memaksa WooCommerce menginisialisasi seluruh
	 * sistem email-nya — termasuk filter 'woocommerce_email_classes'
	 * yang meng-instansiasi WPO_Email_Preorder dan mendaftarkan
	 * listener 'wpo_order_became_preorder' di constructor-nya.
	 *
	 * Tanpa ini, bila status order berubah SEBELUM mailer ter-load
	 * (skenario umum saat admin mengubah status manual dari halaman
	 * order), action 'wpo_order_became_preorder' akan di-fire tanpa
	 * ada listener — email tidak terkirim dan tidak ada error.
	 *
	 * @param int           $order_id
	 * @param WC_Order|null $order
	 */
	public static function trigger_on_preorder( $order_id, $order = null ) {
		// Pastikan sistem email WooCommerce (dan email class kita) ter-load.
		if ( function_exists( 'WC' ) && WC() ) {
			WC()->mailer();
		}

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		do_action( 'wpo_order_became_preorder', $order_id, $order );
	}

	/**
	 * Daftarkan email pre-order ke WooCommerce.
	 *
	 * File class di-require di sini (lazy) karena pada titik ini
	 * WC_Email DIJAMIN sudah ter-load.
	 */
	public static function register_email_class( $emails ) {
		if ( ! class_exists( 'WPO_Email_Preorder' ) ) {
			require_once WPO_PLUGIN_DIR . 'includes/class-wpo-email-preorder.php';
		}
		$emails['WPO_Email_Preorder'] = new WPO_Email_Preorder();
		return $emails;
	}
}
