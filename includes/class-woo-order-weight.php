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
class Zippyy_Order_Weight {
    private $meta_key;
    public function __construct() {

		$this->meta_key    = 'order_weight';
		//$this->load_dependencies();
		//$this->set_locale();
		$this->define_order_weight_hooks();
		//$this->define_public_hooks();

	}
    /**
	* Get all order ID's
	*
	* @since    0.8
	*/


	public function woo_get_all_orders_id(  ) {
		$args = array(
    	'return' => 'ids',
			'limit' => -1,
		);
		$orders = wc_get_orders( $args );
		return $orders;
	}
	
    	/**
	 * @since     0.1.0
	 * @return    string    The order weight meta-key
	 */

	 public function woo_get_weight_meta_key() {
		 return $this->meta_key;
		//return 'order_weight';
	}

	/**
	 * @since     0.1.0
	 * @return    string    The WooCommerce weight unit
	 */

	public function woo_get_woocommerce_weight_unit() {
		return esc_attr( get_option( 'woocommerce_weight_unit' ) );
	}

	/**
	 * Protecting meta-keys used by plugin
	 *
	 * @since    0.3.5
	 */

	public function woo_protecting_meta_keys( $protected, $meta_key ) {
		if ( 'order_weight' === $meta_key ) {
			return true;
		};
		if ( 'order_weight_unit' === $meta_key ) {
			return true;
		}
		return $protected;
	}
    /**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 */
	public function define_order_weight_hooks() {
        add_action( 'woocommerce_checkout_update_order_meta', array($this,'woo_add_order_weight'), 10, 2 );
        add_action( 'woocommerce_update_order', array($this,'woo_update_order_weight'), 10, 2 );
        add_action( 'woocommerce_admin_order_data_after_shipping_address', array($this,'woo_add_weight_to_single_order'), 10, 2 );
        // Orders list: legacy (posts) screen and HPOS screen.
        add_filter( 'manage_edit-shop_order_columns', array($this,'woo_add_column_weight'), 20 );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array($this,'woo_add_column_weight'), 20 );
        add_action( 'manage_shop_order_posts_custom_column', array($this,'woo_populate_weight_column'), 2, 2 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array($this,'woo_populate_weight_column'), 2, 2 );
        add_filter( 'manage_edit-shop_order_sortable_columns', array($this,'woo_make_weight_column_sortable'), 20 );
        add_filter( 'manage_woocommerce_page_wc-orders_sortable_columns', array($this,'woo_make_weight_column_sortable'), 20 );
        add_filter( 'request', array($this,'woo_sortable_by_weight_query') );
        add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array($this,'woo_sortable_by_weight_hpos_query') );
        add_filter( 'manage_edit-product_columns', array($this,'woo_add_product_column_weight'), 20 );
        add_action( 'manage_product_posts_custom_column', array($this,'woo_populate_product_weight_column'), 2 );
        add_filter( 'manage_edit-product_sortable_columns', array($this,'woo_make_product_weight_column_sortable'), 20 );
        add_filter( 'request', array($this,'woo_sortable_by_product_weight_query' ));
        add_filter( 'is_protected_meta', array($this, 'woo_protecting_meta_keys'), 20, 4 );
        add_filter( 'woocommerce_rest_prepare_shop_order_object', array($this, 'woo_api_order_response'), 20, 4 );
        add_filter( 'woocommerce_api_create_order', array($this, 'woo_api_create_order'), 10, 4 );
        add_filter( 'woocommerce_api_edit_order', array($this, 'woo_api_edit_order_data'), 10, 4 );
    }

	/**
	 * When order is created, save the order weight using order metadata
	 *
	 * @since    0.1.0
	 */

	public function woo_add_order_weight( $order_id, $posted ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$order->update_meta_data( $this->woo_get_weight_meta_key(), WC()->cart->cart_contents_weight );
		$order->save_meta_data();
	}

    /**
	 * Save order weight when updating order in WordPress admin
	 *
	 * @since    0.4.5
	 */

	public function woo_update_order_weight( $order_id ) {
		$the_order = wc_get_order( $order_id );
		if ( ! $the_order ) {
			return;
		}
		$weight = null;

		foreach ( $the_order->get_items() as $item ) {
			if ( $item['product_id'] > 0 ) {
				$_product = $item->get_product();
				if ( $_product && ! $_product->is_virtual() ) {
					$weight += (float) $_product->get_weight() * (float) $item['qty'];
				}
			}
		}
		$existing_weight = $the_order->get_meta( $this->woo_get_weight_meta_key() );

		if ( $weight != $existing_weight ) {
			$weight_unit = $this->woo_get_woocommerce_weight_unit();

			$check_public_setting = get_option( 'zippyy_enable_order_notes' );
			if ( $check_public_setting == 'yes' ) {
				$note = sprintf(
					/* translators: 1: order weight, 2: weight unit (for example kg). */
					__( 'Order weight updated to %1$s %2$s.', 'zippyy' ),
					$weight,
					$weight_unit
				);
				$the_order->add_order_note( $note, false, false );
			}
			// save_meta_data() does not re-fire woocommerce_update_order, so no recursion.
			$the_order->update_meta_data( $this->woo_get_weight_meta_key(), $weight );
			$the_order->save_meta_data();
		}
	}

	/**
	 * Add order weight to single order view
	 *
	 * @since    0.1.0
	 */

	public function woo_add_weight_to_single_order( $order ) {
	
		echo '<div class="order_data_column">';
			echo '<p>';
			echo '<strong>' . esc_html__( 'Weight', 'zippyy' ) . ':</strong><br>';
			print esc_attr( $order->get_meta( 'order_weight' ) . ' ' . $this->woo_get_woocommerce_weight_unit() );
			echo '</p>';
			echo '</div>';
	}
    	/**
	 * Add order weight column to order management
	 *
	 * @since    0.1.0
	 */

	public function woo_add_column_weight( $columns ) {
		$offset          = 6;
		$updated_columns = array_slice( $columns, 0, $offset, true ) +
		array( 'order_weight' => esc_html__( 'Weight', 'zippyy' ) ) +
		array_slice( $columns, $offset, null, true );
		return $updated_columns;
	}
    	/**
	 * Populate order weight column with order weight metadata
	 *
	 * @since    0.1.0
	 */

	public function woo_populate_weight_column( $column, $order = null ) {
		if ( 'order_weight' !== $column ) {
			return;
		}
		// Legacy screen passes only the column; HPOS screen passes the order object.
		if ( ! $order instanceof WC_Order ) {
			global $post;
			$order = $post ? wc_get_order( $post->ID ) : null;
		}
		$weight = $order ? $order->get_meta( $this->woo_get_weight_meta_key() ) : '';
		if ( $weight > 0 ) {
			print esc_html( $weight . ' ' . $this->woo_get_woocommerce_weight_unit() );
		} else {
			print '<span aria-hidden="true">&#151;</span>';
		}
	}

	/**
	 * Make the added order weight column sortable in order management
	 *
	 * @since    0.1.0
	*/

	public function woo_make_weight_column_sortable( $columns ) {

		$columns['order_weight'] = 'order_weight';
		return $columns;

	}
    /**
	 * Make sure that order weight column sorts by correct metakey and metavalue
	 *
	 * @since    0.1.0
	 */

	public function woo_sortable_by_weight_query( $vars ) {
		if ( isset( $vars['orderby'] ) && 'order_weight' === $vars['orderby'] ) {
			$vars = array_merge(
				$vars,
				array(
					'meta_key' => $this->woo_get_weight_meta_key(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required to sort the admin orders list by weight.
					'orderby'  => 'meta_value_num',
				)
			);
		}
		return $vars;
	}

	/**
	 * Sort by order weight on the HPOS orders screen
	 */
	public function woo_sortable_by_weight_hpos_query( $args ) {
		if ( isset( $args['orderby'] ) && 'order_weight' === $args['orderby'] ) {
			$args['meta_key'] = $this->woo_get_weight_meta_key(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required to sort the admin orders list by weight.
			$args['orderby']  = 'meta_value_num';
		}
		return $args;
	}

	/**
	 * Add product weight column to product management
	 *
	 * @since    0.3.0
	 */

	public function woo_add_product_column_weight( $columns ) {
		$offset          = 8;
		$updated_columns = array_slice( $columns, 0, $offset, true ) +
		array( 'product_weight' => esc_html__( 'Weight', 'zippyy' ) ) +
		array_slice( $columns, $offset, null, true );
		return $updated_columns;
	}
    /**
	 * Populate product weight column with product weight
	 *
	 * @since    0.3.0
	 */

	public function woo_populate_product_weight_column( $column ) {

		global $post;
		if ( 'product_weight' === $column ) {
			global $product;
			if ( $product->has_weight() ) {
				echo esc_attr( $product->get_weight() . ' ' . $this->woo_get_woocommerce_weight_unit() );
			} else {
				print '<span aria-hidden="true">&#151;</span>';
			}
		}
	}
    /**
	 * Make the added product weight column sortable in products view
	 *
	 * @since    0.3.0
	 */

	public function woo_make_product_weight_column_sortable( $columns ) {
		$columns['product_weight'] = 'product_weight';
		return $columns;
	}
    /**
	 * Make sure that product weight column sorts by correct metakey and metavalue
	 *
	 * @since    0.3.0
	 */

	public function woo_sortable_by_product_weight_query( $vars ) {
		if ( isset( $vars['post_type'] ) && 'product' === $vars['post_type'] ) {
			if ( isset( $vars['orderby'] ) && 'product_weight' === $vars['orderby'] ) {
				$vars = array_merge(
					$vars,
					array(
						'meta_key' => '_weight', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required to sort the admin products list by weight.
						'orderby'  => 'meta_value_num',
					)
				);
			}
		}
		return $vars;
	}
    /**
	 * Adding weight and weight unit to WooCommerce Order API response
	 *
	 * @since    0.3.5
	 */

	public function woo_api_order_response( $response, $order ) {
		$response->data['weight']      = $order->get_meta( 'order_weight' );
		$response->data['weight_unit'] = $this->woo_get_woocommerce_weight_unit();
		return $response;
	}
    	/**
	 * Creating orders in WooCommerce Orders API with weight
	 *
	 * @since    0.3.5
	 */

	public function woo_api_create_order( $order_id, $data ) {
		//print_r($data); die;

		$this->data = $data;
		$has_weight = isset( $data['weight'] ) ? $data['weight'] : 0;

		if ( $has_weight ) {
			$weight = wc_format_decimal( $this->data['weight'] );
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$order->update_meta_data( 'order_weight', $weight );
				$order->update_meta_data( 'order_weight_unit', $this->woo_get_woocommerce_weight_unit() );
				$order->save_meta_data();
			}
		}

		return $this->data;
	}
    /**
	 * Editing of orders in WooCommerce Orders API with weight
	 *
	 * @since    0.3.5
	 */

	public function woo_api_edit_order_data( $order_id, $data ) {
		return $this->woo_api_create_order( $order_id, $data );
	 }
    
   
    

}
