<?php
/**
 * Logika inti pada level order.
 *
 * Tanggung jawab:
 *  1. Interceptor: begitu order masuk "processing" (dari payment method
 *     APAPUN — BACS, COD, Midtrans), kalau mengandung item pre-order,
 *     lempar status ke "preorder".
 *  2. Snapshot: simpan tanggal estimasi kirim sekali saja ke order meta.
 *  3. Tampilkan info pre-order di halaman detail order admin.
 *
 * Catatan desain: kita memakai hook 'woocommerce_order_status_changed'
 * yang bersifat umum, bukan hook spesifik payment. Inilah alasan plugin
 * TIDAK perlu diubah saat staging (BACS) berpindah ke live (Midtrans).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Order {

	public static function init() {
		// Interceptor status — prioritas 20 agar berjalan setelah plugin
		// payment selesai menetapkan statusnya.
		// Jalur OTOMATIS: order masuk "processing" -> dilempar ke "preorder".
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'maybe_redirect_to_preorder' ), 20, 4 );

		// Pengaman jalur MANUAL: berapa pun jalannya, setiap kali order
		// benar-benar berstatus "preorder", pastikan snapshot tanggal
		// estimasi sudah dibuat. Hook 'woocommerce_order_status_preorder'
		// di-fire WooCommerce setiap order masuk status preorder, baik
		// lewat interceptor otomatis maupun perubahan manual oleh admin
		// (mis. on-hold -> preorder langsung). Prioritas 5 agar berjalan
		// SEBELUM email preorder (yang dipicu di prioritas lebih besar),
		// sehingga data tanggal sudah siap saat email disusun.
		add_action( 'woocommerce_order_status_' . WPO_STATUS_SLUG, array( __CLASS__, 'ensure_snapshot' ), 5, 2 );

		// Tampilkan ringkasan pre-order di panel admin order.
		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'render_admin_box' ) );

		// Tampilkan estimasi kirim ke customer di halaman "Order received"
		// dan di halaman detail order pada akun mereka.
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_customer_notice' ) );
	}

	/**
	 * Interceptor utama.
	 *
	 * Menghadang DUA status tujuan:
	 *  - 'processing' : jalur normal setelah pembayaran (BACS/Midtrans).
	 *  - 'completed'  : jaring pengaman. Sebagian gateway/konfigurasi
	 *                   (mis. plugin Midtrans tertentu) menggerakkan order
	 *                   langsung ke 'completed' setelah bayar, melompati
	 *                   'processing'. Tanpa penanganan ini, order pre-order
	 *                   akan tampil "selesai" padahal barang belum ada.
	 *
	 * @param int      $order_id
	 * @param string   $old_status
	 * @param string   $new_status
	 * @param WC_Order $order
	 */
	public static function maybe_redirect_to_preorder( $order_id, $old_status, $new_status, $order ) {

		// Hanya bertindak saat order masuk "processing" atau "completed".
		if ( 'processing' !== $new_status && 'completed' !== $new_status ) {
			return;
		}

		// Penjaga anti-loop & anti-tarik-balik: kalau transisi datang DARI
		// "preorder", berarti admin SENGAJA memajukan order (barang sudah
		// siap, mulai dikirim, atau selesai). Jangan tarik kembali.
		if ( WPO_STATUS_SLUG === $old_status ) {
			return;
		}

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// Tidak ada item pre-order? Biarkan status apa adanya.
		if ( ! WPO_Helpers::order_has_preorder_item( $order ) ) {
			return;
		}

		// Penjaga tambahan khusus tujuan "completed":
		// Order pre-order yang sah HANYA boleh sampai "completed" lewat
		// jalur preorder -> processing -> completed (sudah dicegah guard
		// $old_status di atas). Jika order tiba di "completed" tapi SUDAH
		// punya snapshot, berarti ia pernah jadi pre-order dan ini
		// penyelesaian normal — jangan diutak-atik. Jika BELUM punya
		// snapshot, berarti gateway melompati alur — order ini ditarik.
		if ( 'completed' === $new_status && $order->get_meta( WPO_ORDER_META_SHIP_DATE ) ) {
			return;
		}

		// Simpan snapshot tanggal estimasi (sekali saja) SEBELUM ubah status,
		// supaya data sudah tersedia saat email konfirmasi terpicu.
		self::store_ship_date_snapshot( $order );

		// Lempar ke status pre-order.
		$order->update_status(
			WPO_STATUS_SLUG,
			__( 'Order berisi produk pre-order — otomatis dialihkan ke status Pre-Order.', 'woo-preorder' )
		);
	}

	/**
	 * Pastikan snapshot tanggal estimasi ada setiap order masuk "preorder".
	 *
	 * Dipicu oleh hook 'woocommerce_order_status_preorder'. Ini menutup
	 * jalur MANUAL: ketika admin mengubah status order langsung ke
	 * "preorder" (mis. dari on-hold), interceptor otomatis tidak berjalan,
	 * sehingga snapshot perlu dijamin di sini. store_ship_date_snapshot()
	 * sendiri sudah idempotent (tidak menimpa bila sudah ada), jadi aman
	 * dipanggil walau snapshot sebelumnya sudah dibuat oleh interceptor.
	 *
	 * @param int           $order_id
	 * @param WC_Order|null $order
	 */
	public static function ensure_snapshot( $order_id, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		self::store_ship_date_snapshot( $order );
	}

	/**
	 * Simpan tanggal estimasi kirim ke order meta — HANYA jika belum ada.
	 *
	 * Ini "snapshot": nilainya dibekukan. Kalau admin nanti mengubah lead
	 * time produk, order yang sudah berjalan tetap memakai estimasi awal.
	 *
	 * @param WC_Order $order
	 */
	public static function store_ship_date_snapshot( $order ) {
		// Sudah pernah disimpan -> jangan hitung ulang.
		if ( $order->get_meta( WPO_ORDER_META_SHIP_DATE ) ) {
			return;
		}

		$max_lead = WPO_Helpers::get_order_max_lead_time( $order );

		// Titik mulai perhitungan = tanggal dibayar bila tersedia,
		// jika tidak, pakai hari ini.
		$paid_date = $order->get_date_paid();
		$from      = $paid_date ? $paid_date->date( 'Y-m-d' ) : '';

		$ship_date = WPO_Helpers::calculate_ship_date( $max_lead, $from );

		$order->update_meta_data( WPO_ORDER_META_SHIP_DATE, $ship_date );
		$order->update_meta_data( WPO_ORDER_META_IS_PREORDER, 'yes' );
		$order->save();
	}

	/**
	 * Kotak ringkasan pre-order di halaman detail order admin.
	 *
	 * @param WC_Order $order
	 */
	public static function render_admin_box( $order ) {
		if ( 'yes' !== $order->get_meta( WPO_ORDER_META_IS_PREORDER ) ) {
			return;
		}
		$ship_date = $order->get_meta( WPO_ORDER_META_SHIP_DATE );
		$display   = WPO_Helpers::format_display_date( $ship_date );
		?>
		<div class="wpo-admin-box" style="margin-top:12px;padding:10px 12px;background:#fff8e5;border-left:4px solid #ffb900;">
			<strong><?php esc_html_e( 'Order Pre-Order', 'woo-preorder' ); ?></strong><br>
			<?php esc_html_e( 'Estimasi siap dikirim:', 'woo-preorder' ); ?>
			<strong><?php echo esc_html( $display ? $display : '—' ); ?></strong>
			<p style="margin:6px 0 0;color:#666;font-size:12px;">
				<?php esc_html_e( 'Saat barang sudah siap, ubah status order ke "Processing" untuk mulai proses pengiriman.', 'woo-preorder' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Notice estimasi kirim untuk customer (halaman thank-you & akun).
	 *
	 * @param WC_Order $order
	 */
	public static function render_customer_notice( $order ) {
		if ( 'yes' !== $order->get_meta( WPO_ORDER_META_IS_PREORDER ) ) {
			return;
		}
		$ship_date = $order->get_meta( WPO_ORDER_META_SHIP_DATE );
		$display   = WPO_Helpers::format_display_date( $ship_date );
		if ( ! $display ) {
			return;
		}
		?>
		<section class="wpo-customer-notice" style="margin:1.5em 0;padding:1em 1.25em;background:#f4f6ff;border:1px solid #c9d4ff;border-radius:6px;">
			<h2 style="margin-top:0;font-size:1.05em;"><?php esc_html_e( 'Informasi Pre-Order', 'woo-preorder' ); ?></h2>
			<p style="margin:0;">
				<?php
				printf(
					/* translators: %s: tanggal estimasi */
					esc_html__( 'Pesanan ini berisi produk pre-order. Seluruh pesanan akan dikirim bersamaan, dengan estimasi siap kirim pada %s.', 'woo-preorder' ),
					'<strong>' . esc_html( $display ) . '</strong>'
				);
				?>
			</p>
		</section>
		<?php
	}
}
