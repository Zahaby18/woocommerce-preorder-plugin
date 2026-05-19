<?php
/**
 * Mendaftarkan custom order status "Pre-Order" (wc-preorder).
 *
 * Status ini berada di antara pembayaran diterima dan pemrosesan kirim:
 *   pending  ->  preorder  ->  processing  ->  completed
 *
 * Tujuannya agar admin mudah memfilter order yang barangnya belum siap
 * dikirim, dan agar email konfirmasi pre-order bisa dipicu tepat.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Status {

	public static function init() {
		// 1. Daftarkan post status ke WordPress.
		add_action( 'init', array( __CLASS__, 'register_status' ) );

		// 2. Sisipkan ke daftar status order WooCommerce (dropdown + filter).
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_to_order_statuses' ) );

		// 3. Daftarkan agar dihitung di laporan "needs processing" jika perlu,
		//    dan agar status dianggap "dibayar" (paid) oleh WooCommerce.
		add_filter( 'woocommerce_order_is_paid_statuses', array( __CLASS__, 'mark_as_paid_status' ) );

		// 4. Bulk action di halaman daftar order: "Ubah ke Pre-Order".
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'register_bulk_action' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'register_bulk_action' ) );
	}

	/**
	 * Register post status. WordPress menyimpan status order dengan key
	 * berprefix "wc-" (mis. wc-preorder).
	 */
	public static function register_status() {
		register_post_status( WPO_STATUS_KEY, array(
			'label'                     => _x( 'Pre-Order', 'Order status', 'woo-preorder' ),
			'public'                    => false,
			'internal'                  => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: jumlah order */
			'label_count'               => _n_noop(
				'Pre-Order <span class="count">(%s)</span>',
				'Pre-Order <span class="count">(%s)</span>',
				'woo-preorder'
			),
		) );
	}

	/**
	 * Sisipkan "Pre-Order" tepat setelah "Processing" di dropdown status order.
	 */
	public static function add_to_order_statuses( $statuses ) {
		$reordered = array();
		foreach ( $statuses as $key => $label ) {
			$reordered[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$reordered[ WPO_STATUS_KEY ] = _x( 'Pre-Order', 'Order status', 'woo-preorder' );
			}
		}
		// Fallback: kalau 'wc-processing' tidak ada, tetap tambahkan di akhir.
		if ( ! isset( $reordered[ WPO_STATUS_KEY ] ) ) {
			$reordered[ WPO_STATUS_KEY ] = _x( 'Pre-Order', 'Order status', 'woo-preorder' );
		}
		return $reordered;
	}

	/**
	 * Anggap status "preorder" sebagai status yang sudah dibayar.
	 * Penting: customer memang sudah membayar di muka, hanya barangnya
	 * yang belum siap. Ini membuat laporan penjualan tetap akurat.
	 */
	public static function mark_as_paid_status( $statuses ) {
		$statuses[] = WPO_STATUS_SLUG;
		return $statuses;
	}

	/**
	 * Tambah opsi bulk "Ubah ke Pre-Order" di daftar order.
	 * WooCommerce otomatis menangani eksekusinya untuk status terdaftar.
	 */
	public static function register_bulk_action( $actions ) {
		$actions[ 'mark_' . WPO_STATUS_SLUG ] = __( 'Ubah ke Pre-Order', 'woo-preorder' );
		return $actions;
	}
}
