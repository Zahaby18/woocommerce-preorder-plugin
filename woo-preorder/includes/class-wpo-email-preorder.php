<?php
/**
 * Class email konfirmasi Pre-Order.
 *
 * File ini HANYA boleh di-require dari dalam callback
 * 'woocommerce_email_classes' (lihat class-wpo-emails.php), karena
 * di situlah class induk WC_Email dijamin sudah tersedia.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Pengaman: bila entah bagaimana file ini ter-load sebelum WC_Email ada,
// berhenti dengan tenang alih-alih memicu fatal error.
if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

if ( class_exists( 'WPO_Email_Preorder' ) ) {
	return;
}

/**
 * Email konfirmasi pre-order. Terpicu saat order masuk status "preorder".
 */
class WPO_Email_Preorder extends WC_Email {

	public function __construct() {
		$this->id             = 'wpo_preorder_confirmation';
		$this->title          = __( 'Konfirmasi Pre-Order', 'woo-preorder' );
		$this->description    = __( 'Dikirim ke customer saat order mereka masuk status Pre-Order.', 'woo-preorder' );
		$this->customer_email = true;

		$this->heading = __( 'Pre-Order kamu sudah kami terima', 'woo-preorder' );
		$this->subject = __( 'Pre-Order kamu di {site_title} sudah diterima', 'woo-preorder' );

		$this->template_html  = 'emails/preorder-confirmation.php';
		$this->template_plain = 'emails/preorder-confirmation-plain.php';
		$this->template_base  = WPO_PLUGIN_DIR . 'templates/';

		// Pemicu: action kustom dari WPO_Emails::trigger_on_preorder().
		add_action( 'wpo_order_became_preorder', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();
	}

	/**
	 * Siapkan data lalu kirim email.
	 *
	 * @param int           $order_id
	 * @param WC_Order|null $order
	 */
	public function trigger( $order_id, $order = null ) {
		$this->setup_locale();

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( $order instanceof WC_Order ) {
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->placeholders['{order_number}'] = $order->get_order_number();
			$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		}

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send(
				$this->get_recipient(),
				$this->get_subject(),
				$this->get_content(),
				$this->get_headers(),
				$this->get_attachments()
			);
		}

		$this->restore_locale();
	}

	/**
	 * Render isi email versi HTML.
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'         => $this->object,
				'ship_date'     => $this->get_ship_date_display(),
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => false,
				'plain_text'    => false,
				'email'         => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Render isi email versi plain text.
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'         => $this->object,
				'ship_date'     => $this->get_ship_date_display(),
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => false,
				'plain_text'    => true,
				'email'         => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Ambil tanggal estimasi kirim (snapshot order meta) siap tampil.
	 *
	 * @return string
	 */
	private function get_ship_date_display() {
		if ( ! $this->object instanceof WC_Order ) {
			return '';
		}
		$ymd = $this->object->get_meta( WPO_ORDER_META_SHIP_DATE );
		return WPO_Helpers::format_display_date( $ymd );
	}
}
