<?php
/**
 * Template email PLAIN TEXT — Konfirmasi Pre-Order.
 *
 * @var WC_Order $order
 * @var string   $ship_date
 * @var string   $email_heading
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

printf(
	/* translators: %s: nama customer */
	esc_html__( 'Halo %s,', 'woo-preorder' ),
	esc_html( $order->get_billing_first_name() )
);
echo "\n\n";

printf(
	/* translators: %s: nomor order */
	esc_html__( 'Terima kasih! Pre-order kamu dengan nomor #%s sudah kami terima dan pembayaran berhasil dikonfirmasi.', 'woo-preorder' ),
	esc_html( $order->get_order_number() )
);
echo "\n\n";

if ( ! empty( $ship_date ) ) {
	printf(
		/* translators: %s: tanggal estimasi */
		esc_html__( 'Estimasi pesanan siap dikirim: %s.', 'woo-preorder' ),
		esc_html( $ship_date )
	);
	echo "\n";
	esc_html_e( 'Seluruh isi pesanan akan dikirim bersamaan setelah produk pre-order siap.', 'woo-preorder' );
	echo "\n\n";
}

esc_html_e( 'Kami akan mengabari kembali begitu pesanan kamu mulai diproses untuk pengiriman.', 'woo-preorder' );
echo "\n\n";

echo "----------------------------------------\n\n";
echo esc_html__( 'Ringkasan Pesanan', 'woo-preorder' ) . "\n\n";

do_action( 'woocommerce_email_order_details', $order, false, true, $email );

echo "\n----------------------------------------\n\n";

do_action( 'woocommerce_email_customer_details', $order, false, true, $email );

echo "\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
