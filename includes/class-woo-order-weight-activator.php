<?php
/**
 * Exit if accessed directly.
 *
 * @package Zippyy
 * @author Bulbul Islam <bulbulislam@nimbuspost.com>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Zippyy_Order_Weight_Activator {

	/**
	 * Checking if WooCommerce is activated
	 *
	 *
	 * @since    0.3.5
	 */

	public static function woocommerce_check() {
		// Check if WooCommerce is activated
		if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress filter, not a hook defined by this plugin.
				// Deactivate the plugin
				deactivate_plugins( __FILE__ );

				// Throw an error in the WordPress admin console
				$error_message = __( 'This plugin requires <a href="http://wordpress.org/extend/plugins/woocommerce/">WooCommerce</a>.', 'zippyy' );
				die( esc_html( $error_message ) );
		}
	}

	/**
	 * Clean-up order meta data from versions before 0.3.5
	 *
	 *
	 * @since    0.3.5
	 */

	public static function meta_cleanup() {

		$order_ids = wc_get_orders( array(
			'limit'      => -1,
			'return'     => 'ids',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time migration of legacy order meta, not run on front-end requests.
				array(
					'key'     => '_order_weight',
					'compare' => 'EXISTS',
				),
			),
		) );

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}
			$order->update_meta_data( 'order_weight', $order->get_meta( '_order_weight' ) );
			$order->update_meta_data( 'order_weight_unit', get_option( 'woocommerce_weight_unit' ) );
			$order->save_meta_data();
		}
	}

}
