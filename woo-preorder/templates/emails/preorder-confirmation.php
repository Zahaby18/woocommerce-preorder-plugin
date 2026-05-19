<?php
/**
 * Template email HTML — Konfirmasi Pre-Order.
 *
 * Bisa di-override dari theme dengan menyalin file ini ke:
 *   yourtheme/woocommerce/emails/preorder-confirmation.php
 *
 * @var WC_Order $order
 * @var string   $ship_date
 * @var string   $email_heading
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Header email WooCommerce (logo, dll).
 */
do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p>
	<?php
	printf(
		/* translators: %s: nama customer */
		esc_html__( 'Halo %s,', 'woo-preorder' ),
		esc_html( $order->get_billing_first_name() )
	);
	?>
</p>

<p>
	<?php
	printf(
		/* translators: %s: nomor order */
		esc_html__( 'Terima kasih! Pre-order kamu dengan nomor #%s sudah kami terima dan pembayaran berhasil dikonfirmasi.', 'woo-preorder' ),
		esc_html( $order->get_order_number() )
	);
	?>
</p>

<?php if ( ! empty( $ship_date ) ) : ?>
	<p style="padding:12px 16px;background:#f4f6ff;border:1px solid #c9d4ff;border-radius:6px;">
		<?php
		printf(
			/* translators: %s: tanggal estimasi */
			esc_html__( 'Estimasi pesanan kamu siap dikirim: %s. Seluruh isi pesanan akan dikirim bersamaan setelah produk pre-order siap.', 'woo-preorder' ),
			'<strong>' . esc_html( $ship_date ) . '</strong>'
		);
		?>
	</p>
<?php endif; ?>

<p>
	<?php esc_html_e( 'Kami akan mengabari kembali begitu pesanan kamu mulai diproses untuk pengiriman.', 'woo-preorder' ); ?>
</p>

<h2><?php esc_html_e( 'Ringkasan Pesanan', 'woo-preorder' ); ?></h2>

<?php
/*
 * Tabel detail order standar WooCommerce.
 */
do_action( 'woocommerce_email_order_details', $order, false, false, $email );

/*
 * Alamat penagihan & pengiriman.
 */
do_action( 'woocommerce_email_customer_details', $order, false, false, $email );

/*
 * Footer email WooCommerce.
 */
do_action( 'woocommerce_email_footer', $email );
