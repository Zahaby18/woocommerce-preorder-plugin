<?php
/**
 * Menambahkan tab "Pre-Order" di WooCommerce > Settings.
 *
 * Setting disimpan sebagai satu option array 'wpo_settings' supaya
 * mudah dibaca di seluruh plugin lewat WPO_Settings::get_settings().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Settings {

	const OPTION_KEY = 'wpo_settings';
	const TAB_SLUG   = 'wpo_preorder';

	public static function init() {
		// Daftarkan tab baru di deretan tab WooCommerce Settings.
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
		// Render isi tab.
		add_action( 'woocommerce_settings_tabs_' . self::TAB_SLUG, array( __CLASS__, 'render_tab' ) );
		// Simpan saat tombol "Save changes" ditekan.
		add_action( 'woocommerce_update_options_' . self::TAB_SLUG, array( __CLASS__, 'save' ) );
	}

	/**
	 * Ambil setting plugin dengan default yang aman.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'leadtime_mode' => 'calendar',
			'holidays'      => '',
			'notice_text'   => 'Produk ini pre-order. Estimasi pengiriman {n} hari setelah pembayaran berhasil.',
		);
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Tambah tab "Pre-Order" ke daftar tab.
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB_SLUG ] = __( 'Pre-Order', 'woo-preorder' );
		return $tabs;
	}

	/**
	 * Definisi field — dipakai bersama oleh render & save
	 * supaya konsisten (WooCommerce settings API pattern).
	 */
	private static function get_fields() {
		$settings = self::get_settings();

		return array(
			array(
				'title' => __( 'Pengaturan Pre-Order', 'woo-preorder' ),
				'type'  => 'title',
				'desc'  => __( 'Atur bagaimana estimasi tanggal kirim pre-order dihitung.', 'woo-preorder' ),
				'id'    => 'wpo_section_title',
			),
			array(
				'title'    => __( 'Perhitungan lead time', 'woo-preorder' ),
				'desc'     => __( 'Cara menghitung jumlah hari lead time produk pre-order.', 'woo-preorder' ),
				'id'       => 'wpo_field_leadtime_mode',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'default'  => $settings['leadtime_mode'],
				'options'  => array(
					'calendar' => __( 'Hari kalender (termasuk Sabtu, Minggu, libur)', 'woo-preorder' ),
					'business' => __( 'Hari kerja (lewati Sabtu, Minggu, dan tanggal libur)', 'woo-preorder' ),
				),
			),
			array(
				'title'             => __( 'Tanggal libur', 'woo-preorder' ),
				'desc'              => __( 'Hanya dipakai jika mode "Hari kerja" dipilih. Satu tanggal per baris, format YYYY-MM-DD. Contoh: 2026-06-01', 'woo-preorder' ),
				'id'                => 'wpo_field_holidays',
				'type'              => 'textarea',
				'css'               => 'min-width:320px;min-height:140px;font-family:monospace;',
				'default'           => $settings['holidays'],
				'custom_attributes' => array( 'placeholder' => "2026-06-01\n2026-06-17\n2026-08-17" ),
			),
			array(
				'title'    => __( 'Teks notice di halaman produk', 'woo-preorder' ),
				'desc'     => __( 'Gunakan {n} sebagai placeholder jumlah hari lead time produk.', 'woo-preorder' ),
				'id'       => 'wpo_field_notice_text',
				'type'     => 'textarea',
				'css'      => 'min-width:320px;min-height:80px;',
				'default'  => $settings['notice_text'],
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wpo_section_end',
			),
		);
	}

	/**
	 * Render isi tab memakai helper WooCommerce.
	 */
	public static function render_tab() {
		WC_Admin_Settings::output_fields( self::get_fields() );
	}

	/**
	 * Simpan. Field WooCommerce dengan id 'wpo_field_*' tersimpan sebagai
	 * option terpisah, lalu kita kumpulkan jadi satu array 'wpo_settings'.
	 */
	public static function save() {
		WC_Admin_Settings::save_fields( self::get_fields() );

		$mode     = get_option( 'wpo_field_leadtime_mode', 'calendar' );
		$holidays = get_option( 'wpo_field_holidays', '' );
		$notice   = get_option( 'wpo_field_notice_text', '' );

		// Sanitasi.
		$mode = in_array( $mode, array( 'calendar', 'business' ), true ) ? $mode : 'calendar';

		update_option( self::OPTION_KEY, array(
			'leadtime_mode' => $mode,
			'holidays'      => sanitize_textarea_field( $holidays ),
			'notice_text'   => sanitize_textarea_field( $notice ),
		) );
	}
}
