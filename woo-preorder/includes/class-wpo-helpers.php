<?php
/**
 * Kumpulan fungsi bantu yang dipakai lintas komponen.
 *
 * Semua method static — class ini cuma namespace, bukan object yang
 * perlu di-instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Helpers {

	/**
	 * Apakah sebuah produk berstatus pre-order?
	 *
	 * @param WC_Product|int $product Object produk atau ID-nya.
	 * @return bool
	 */
	public static function is_product_preorder( $product ) {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		// Untuk produk variable, penanda preorder dibaca dari produk induk.
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent instanceof WC_Product ) {
				$product = $parent;
			}
		}

		return 'yes' === $product->get_meta( WPO_PRODUCT_META_ENABLED );
	}

	/**
	 * Ambil lead time (jumlah hari) sebuah produk pre-order.
	 *
	 * @param WC_Product|int $product
	 * @return int Jumlah hari. 0 jika bukan pre-order atau tidak diisi.
	 */
	public static function get_product_lead_time( $product ) {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product instanceof WC_Product ) {
			return 0;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent instanceof WC_Product ) {
				$product = $parent;
			}
		}

		if ( 'yes' !== $product->get_meta( WPO_PRODUCT_META_ENABLED ) ) {
			return 0;
		}

		$days = (int) $product->get_meta( WPO_PRODUCT_META_LEADTIME );
		return max( 0, $days );
	}

	/**
	 * Apakah sebuah order mengandung minimal satu item pre-order?
	 *
	 * Inilah aturan inti: 1 item pre-order saja sudah cukup membuat
	 * SELURUH order diperlakukan sebagai pre-order (sesuai keputusan
	 * "order campuran = rekomendasi 1").
	 *
	 * @param WC_Order $order
	 * @return bool
	 */
	public static function order_has_preorder_item( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product && self::is_product_preorder( $product ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hitung lead time TERBESAR dari seluruh item pre-order dalam order.
	 *
	 * Produk non-preorder otomatis terhitung 0, jadi tidak mempengaruhi
	 * hasil MAX. Order campuran B(7) + C(14) + A(non) menghasilkan 14.
	 *
	 * @param WC_Order $order
	 * @return int
	 */
	public static function get_order_max_lead_time( $order ) {
		$max = 0;
		if ( ! $order instanceof WC_Order ) {
			return $max;
		}
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product ) {
				$max = max( $max, self::get_product_lead_time( $product ) );
			}
		}
		return $max;
	}

	/**
	 * Hitung tanggal kirim estimasi.
	 *
	 * Mengikuti setting: mode 'calendar' (semua hari dihitung) atau
	 * 'business' (lewati Sabtu, Minggu, dan tanggal libur dari setting).
	 *
	 * @param int    $lead_days  Jumlah hari lead time.
	 * @param string $from_date  Tanggal mulai (Y-m-d). Default: hari ini.
	 * @return string Tanggal estimasi dalam format Y-m-d.
	 */
	public static function calculate_ship_date( $lead_days, $from_date = '' ) {
		$lead_days = max( 0, (int) $lead_days );

		try {
			$date = empty( $from_date )
				? new DateTime( 'now', wp_timezone() )
				: new DateTime( $from_date, wp_timezone() );
		} catch ( Exception $e ) {
			$date = new DateTime( 'now', wp_timezone() );
		}

		$settings = WPO_Settings::get_settings();
		$mode     = isset( $settings['leadtime_mode'] ) ? $settings['leadtime_mode'] : 'calendar';

		if ( 'business' === $mode ) {
			$holidays = self::get_holiday_list();
			$added    = 0;
			// Maju satu hari demi satu, hanya hitung hari kerja yang valid.
			while ( $added < $lead_days ) {
				$date->modify( '+1 day' );
				$weekday = (int) $date->format( 'N' ); // 1 (Senin) - 7 (Minggu)
				if ( $weekday >= 6 ) {
					continue; // Sabtu/Minggu — tidak dihitung.
				}
				if ( in_array( $date->format( 'Y-m-d' ), $holidays, true ) ) {
					continue; // Tanggal libur — tidak dihitung.
				}
				$added++;
			}
		} else {
			// Mode kalender: tambah langsung.
			$date->modify( '+' . $lead_days . ' day' );
		}

		return $date->format( 'Y-m-d' );
	}

	/**
	 * Ambil daftar tanggal libur dari setting sebagai array Y-m-d.
	 *
	 * @return string[]
	 */
	public static function get_holiday_list() {
		$settings = WPO_Settings::get_settings();
		$raw      = isset( $settings['holidays'] ) ? $settings['holidays'] : '';
		if ( empty( $raw ) ) {
			return array();
		}

		$lines    = preg_split( '/\r\n|\r|\n/', $raw );
		$holidays = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			// Terima hanya format YYYY-MM-DD yang valid.
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $line ) ) {
				$holidays[] = $line;
			}
		}
		return $holidays;
	}

	/**
	 * Format tanggal Y-m-d menjadi tampilan ramah pembaca,
	 * mengikuti locale & format tanggal situs (mis. "30 Mei 2026").
	 *
	 * @param string $ymd
	 * @return string
	 */
	public static function format_display_date( $ymd ) {
		if ( empty( $ymd ) ) {
			return '';
		}
		$ts = strtotime( $ymd );
		if ( ! $ts ) {
			return $ymd;
		}
		return date_i18n( get_option( 'date_format', 'j F Y' ), $ts );
	}
}
