<?php
/**
 * Menambah field pre-order pada halaman edit produk.
 *
 * Memakai field NATIVE WooCommerce (bukan ACF) supaya plugin ini
 * self-contained dan tidak punya hard-dependency ke plugin lain.
 *
 * Dua field:
 *   - _wpo_is_preorder   (checkbox)
 *   - _wpo_lead_time_days (angka hari, muncul saat checkbox aktif)
 *
 * Field ditempatkan di tab "Inventory" pada panel data produk.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPO_Product {

	public static function init() {
		// Render field di tab Inventory.
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'render_fields' ) );
		// Simpan saat produk disimpan.
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_fields' ) );
		// Sedikit JS untuk show/hide field lead time mengikuti checkbox.
		add_action( 'admin_footer', array( __CLASS__, 'toggle_script' ) );
	}

	/**
	 * Render dua field di panel data produk.
	 */
	public static function render_fields() {
		global $post;
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return;
		}

		echo '<div class="options_group wpo-product-fields">';

		// Checkbox: aktifkan mode pre-order.
		woocommerce_wp_checkbox( array(
			'id'          => WPO_PRODUCT_META_ENABLED,
			'label'       => __( 'Produk Pre-Order', 'woo-preorder' ),
			'description' => __( 'Centang jika produk ini dijual sebagai pre-order.', 'woo-preorder' ),
			'value'       => $product->get_meta( WPO_PRODUCT_META_ENABLED ),
		) );

		// Angka: lead time dalam hari.
		woocommerce_wp_text_input( array(
			'id'                => WPO_PRODUCT_META_LEADTIME,
			'label'             => __( 'Lead time (hari)', 'woo-preorder' ),
			'description'       => __( 'Jumlah hari sampai produk siap dikirim, dihitung dari tanggal pembayaran. Contoh: 14', 'woo-preorder' ),
			'desc_tip'          => true,
			'type'              => 'number',
			'value'             => $product->get_meta( WPO_PRODUCT_META_LEADTIME ),
			'custom_attributes' => array(
				'min'  => '0',
				'step' => '1',
			),
		) );

		echo '</div>';
	}

	/**
	 * Simpan kedua field saat produk disimpan.
	 *
	 * @param int $post_id ID produk.
	 */
	public static function save_fields( $post_id ) {
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		// Checkbox: ada di $_POST hanya jika tercentang.
		$is_preorder = isset( $_POST[ WPO_PRODUCT_META_ENABLED ] ) ? 'yes' : '';
		$product->update_meta_data( WPO_PRODUCT_META_ENABLED, $is_preorder );

		// Lead time: simpan sebagai integer non-negatif.
		$lead_time = isset( $_POST[ WPO_PRODUCT_META_LEADTIME ] )
			? absint( wp_unslash( $_POST[ WPO_PRODUCT_META_LEADTIME ] ) )
			: 0;
		$product->update_meta_data( WPO_PRODUCT_META_LEADTIME, $lead_time );

		$product->save();
	}

	/**
	 * JS kecil: sembunyikan field lead time saat checkbox tidak aktif.
	 * Murni kenyamanan UI; data tetap tersimpan benar tanpa JS ini.
	 */
	public static function toggle_script() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}
		$cb   = esc_js( WPO_PRODUCT_META_ENABLED );
		$lead = esc_js( WPO_PRODUCT_META_LEADTIME );
		?>
		<script>
		( function ( $ ) {
			function wpoToggle() {
				var on = $( '#<?php echo $cb; ?>' ).is( ':checked' );
				$( '#<?php echo $lead; ?>' ).closest( '.form-field' ).toggle( on );
			}
			$( function () {
				wpoToggle();
				$( document ).on( 'change', '#<?php echo $cb; ?>', wpoToggle );
			} );
		} )( jQuery );
		</script>
		<?php
	}
}
