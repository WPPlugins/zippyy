<?php
/**
 * Plugin Name: Zippyy
 * Description: Zippyy channel integration. Sends WooCommerce order events to the Zippyy shipping platform.
 * Version:     1.1.0
 * Author:      Koushik Mondal
 * Author URI:  https://zippyy.ai
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Requires Plugins: woocommerce
 * Text Domain: zippyy
 * ------------------
 * @package Zippyy
 */

/*
 * Prevent direct access.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Define Plugin Version
 */
if ( ! defined( 'ZIPPYY_VERSION' ) ) {
    define( 'ZIPPYY_VERSION', '1.1.0' );
}

/**
 *  Plugin Active Class
 */
if ( ! class_exists( 'Zippyy_Active' ) ) {
    require_once __DIR__ . '/class-zippyy-active.php';
}

/**
 * Zippyy root directory
 */
if ( ! defined( 'ZIPPYY_PLUGIN_DIR' ) ) {
    define( 'ZIPPYY_PLUGIN_DIR', __DIR__ );
}

/**
 * Zippyy file directory
 */
if ( ! defined( 'ZIPPYY_PLUGIN_DIR_URL' ) ) {
    define( 'ZIPPYY_PLUGIN_DIR_URL', __FILE__ );
}

/**
 * Zippyy assets directory.
 */
if ( ! defined( 'ZIPPYY_ASSETS_DIR_URL' ) ) {
    define( 'ZIPPYY_ASSETS_DIR_URL', '/assets/' );
}

/**
 * Zippyy template directory
 */
if ( ! defined( 'ZIPPYY_TEMPLATE_DIR' ) ) {
    define( 'ZIPPYY_TEMPLATE_DIR', ZIPPYY_PLUGIN_DIR . '/templates/' );
}

/**
 * Plugin Register Activation Hook
 */
register_activation_hook( __FILE__, function() {
    $woocommerce_status = Zippyy_Active::woocommerce_active_check(); // True if woocommerce is active

    if ( false === $woocommerce_status ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die( esc_html__( 'Oops! You tried installing the plugin without activating woocommerce. Please install and activate woocommerce and then try again.', 'zippyy' ), '', array( 'back_link' => 1 ) );
    }
});

register_uninstall_hook( __FILE__, 'zippyy_woocommerce_uninstall' );

/**
 * Delete all settings data when uninstalled
 */
function zippyy_woocommerce_uninstall() {
    delete_option( 'zippyy_woocommerce_settings' );
    delete_option( 'zippyy_weight_enabled' );
    delete_option( 'enablenp_weight' ); // Legacy option name, removed if it still exists.
    delete_option( 'zippyy_webhook_secret' );
    delete_option( 'zippyy_webhook_endpoint' );
}

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 */
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

/**
 * Woocommerce Zippyy
 */
if ( ! class_exists( 'Zippyy_Woocommerce' ) ) {
    
    /**
     * Zippyy Woocommerce Class
     */
    class Zippyy_Woocommerce {
        
        /**
         * Constructor
         */
        public function __construct() {
            // Handle links on plugin page.
            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'zippyy_plugin_action_links' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'zippyy_settings_assets' ) );

            // Enable order weight
            add_action( 'wp_ajax_zippyy_weight_enable', array( $this, 'weight_enable' ) );

            // Disable order weight
            add_action( 'wp_ajax_zippyy_weight_disable', array( $this, 'weight_disable' ) );
            
            // Save webhook secret (admin only)
            add_action( 'wp_ajax_zippyy_save_webhook_secret', array( $this, 'save_webhook_secret' ) );

            // Create New tabs Woocommerce Settings
            add_filter( 'woocommerce_settings_tabs_array', array( $this, 'zippyy_new_setting_tab' ), 21 );
            add_action( 'woocommerce_settings_zippyy', array( $this, 'zippyy_tab_content' ) );
        }

        /**
         * Plugin action links on Plugin page.
         * @param array $links available links.
         * @return array
         */
        public function zippyy_plugin_action_links( $links ) {
            $plugin_links = array(
                '<a href="' . admin_url( 'admin.php?page=wc-settings&tab=zippyy' ) . '">' . __( 'Settings', 'zippyy' ) . '</a>',
                '<a href="https://in.app.zippyy.ai/">' . __( 'Sign Up', 'zippyy' ) . '</a>',
            );

            return array_merge( $plugin_links, $links );
        }
        
        /**
         * Load the settings CSS and JS, only on WooCommerce > Settings > Zippyy.
         *
         * @param string $hook_suffix Current admin page hook suffix.
         */
        public function zippyy_settings_assets( $hook_suffix ) {
            if ( 'woocommerce_page_wc-settings' !== $hook_suffix ) {
                return;
            }

            // Read-only check of which settings tab is open; nothing is saved here.
            $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( 'zippyy' !== $tab ) {
                return;
            }

            wp_enqueue_style( 'zippyy-settings-style', plugin_dir_url( __FILE__ ) . 'assets/css/np-settings-style.css', array(), ZIPPYY_VERSION );
            wp_enqueue_script( 'zippyy-settings-script', plugin_dir_url( __FILE__ ) . 'assets/js/np-script.js', array( 'jquery' ), ZIPPYY_VERSION, true );
            wp_localize_script( 'zippyy-settings-script', 'zippyy_weight_enable',
                array(
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'weight-nonce' )
                )
            );
            wp_localize_script( 'zippyy-settings-script', 'zippyy_weight_disable',
                array(
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'weightdisable-nonce' )
                )
            );
            wp_localize_script( 'zippyy-settings-script', 'zippyy_webhook',
                array(
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'zippyy-webhook-nonce' )
                )
            );
        }

        /**
         * Save the webhook secret used to sign requests sent to Zippyy.
         */
        public function save_webhook_secret() {
            check_ajax_referer( 'zippyy-webhook-nonce', 'nonce' );

            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_send_json_error( 'Permission denied.', 403 );
            }

            $secret = isset( $_POST['secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';
            update_option( 'zippyy_webhook_secret', $secret );
            wp_send_json_success();
        }
        
        public function zippyy_new_setting_tab( $tabs ) {
            // position (after Products)
            $pos = 8;
            // new tab slug and title
            $new_tab = array( 'zippyy' => 'Zippyy' );

            // add into an appropriate position of an existing array
            $tabs = array_slice( $tabs, 0, $pos, true ) + $new_tab + array_slice( $tabs, $pos, NULL, true );

            return $tabs;
        }

        public function zippyy_tab_content() {
            require_once plugin_dir_path( __FILE__ ) . 'templates/woo-setting-page.php';
        }

        public function weight_enable() {
            check_ajax_referer( 'weight-nonce', 'nonce' );

            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_send_json_error( 'Permission denied.', 403 );
            }

            require_once plugin_dir_path( __FILE__ ) . 'includes/class-woo-order-weight-activator.php';
            
            Zippyy_Order_Weight_Activator::meta_cleanup();

            $settings = apply_filters( 'zippyy_enablenp_weight', "yes" );
            update_option( 'zippyy_weight_enabled', $settings );
            delete_option( 'enablenp_weight' );
        }
        
        public function weight_disable() {
            check_ajax_referer( 'weightdisable-nonce', 'nonce' );

            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_send_json_error( 'Permission denied.', 403 );
            }

            delete_option( 'zippyy_weight_enabled' );
            delete_option( 'enablenp_weight' );
        }
    }
    
    new Zippyy_Woocommerce();
}

/**
 * Initialize Order Weight Logic
 */
$zippyy_ow = get_option( 'zippyy_weight_enabled' );
if ( false === $zippyy_ow ) {
    // One-time carry-over of the setting saved under the earlier option name.
    $zippyy_legacy_ow = get_option( 'enablenp_weight' );
    if ( false !== $zippyy_legacy_ow ) {
        update_option( 'zippyy_weight_enabled', $zippyy_legacy_ow );
        delete_option( 'enablenp_weight' );
        $zippyy_ow = $zippyy_legacy_ow;
    }
}
if ( 'yes' === $zippyy_ow ) {
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-woo-order-weight.php';
    new Zippyy_Order_Weight();
} else {
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-woo-order-weight-deactivator.php';
    Zippyy_Order_Weight_Deactivator::deactivate();
}

/**
 * Initialize Direct Lambda Webhook Logic
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/class-zippyy-webhook.php';
new Zippyy_Webhook();