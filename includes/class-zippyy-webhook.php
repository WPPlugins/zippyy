<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Sends WooCommerce order snapshots to Zippyy.
 *
 * The first send happens immediately after the request ends (checkout is not slowed down).
 * A failed send is retried with back-off through Action Scheduler (bundled with WooCommerce).
 * Each request is signed (HMAC-SHA256, same scheme as native WooCommerce webhooks)
 * when a webhook secret is configured under WooCommerce > Settings > Zippyy.
 */
class Zippyy_Webhook {

    const DEFAULT_ENDPOINT = 'https://external.zippyy.ai/in/woocommerce/webhook';
    const ACTION           = 'zippyy_deliver_webhook';
    const GROUP            = 'zippyy';
    const MAX_ATTEMPTS     = 5;

    // Seconds to wait before attempt 2, 3, 4, 5.
    const BACKOFF = [ 60, 300, 900, 3600 ];

    // Orders to send at the end of this PHP request (checkout fires several hooks).
    private static $queued = [];

    private static $shutdown_hooked = false;

    public function __construct() {
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'queue_webhook' ], 999, 1 );
        add_action( 'woocommerce_order_status_changed', [ $this, 'queue_webhook_from_status' ], 999, 3 );
        add_action( self::ACTION, [ $this, 'deliver' ], 10, 2 );
    }

    /**
     * Wrapper for status change hook.
     * Status values intentionally ignored as we always send the latest order snapshot.
     */
    public function queue_webhook_from_status( $order_id, $_old_status, $_new_status ) {
        $this->queue_webhook( $order_id );
    }

    /**
     * Remember this order and send it once at the end of the current request.
     * The snapshot is built at that point, so it always carries the latest order
     * state, and several hooks firing for one order produce a single send.
     */
    public function queue_webhook( $order_id ) {
        try {
            $order_id = absint( $order_id );
            if ( ! $order_id || isset( self::$queued[ $order_id ] ) ) {
                return;
            }
            self::$queued[ $order_id ] = true;

            if ( ! self::$shutdown_hooked ) {
                self::$shutdown_hooked = true;
                add_action( 'shutdown', [ $this, 'flush_queue' ], 100 );
            }

        // Catch Throwable to ensure no webhook error ever breaks the checkout process
        } catch ( Throwable $e ) {
            wc_get_logger()->error(
                sprintf( 'Zippyy Webhook queue error for Order %d: %s', $order_id, $e->getMessage() ),
                [ 'source' => 'zippyy-webhook' ]
            );
        }
    }

    /**
     * Runs at the end of the request. The response is flushed to the customer first
     * (when the server supports it), then each order is sent immediately.
     * Only a failed send falls back to Action Scheduler for retries.
     */
    public function flush_queue() {
        $order_ids    = array_keys( self::$queued );
        self::$queued = [];

        if ( empty( $order_ids ) ) {
            return;
        }

        if ( function_exists( 'fastcgi_finish_request' ) ) {
            fastcgi_finish_request();
        } elseif ( function_exists( 'litespeed_finish_request' ) ) {
            litespeed_finish_request();
        }
        ignore_user_abort( true );

        foreach ( $order_ids as $order_id ) {
            $this->deliver( $order_id, 1 );
        }
    }

    /**
     * Background job: build the order snapshot and POST it. Reschedules on transient failure.
     */
    public function deliver( $order_id, $attempt = 1 ) {
        $logger  = wc_get_logger();
        $attempt = max( 1, (int) $attempt );

        try {
            $order = wc_get_order( $order_id );
            if ( ! $order ) {
                return;
            }

            $payload = $this->get_woocommerce_payload( $order );
            if ( ! $payload ) {
                return;
            }

            $result = $this->post_to_endpoint( $payload );

            if ( 'ok' === $result ) {
                return;
            }

            if ( 'retry' === $result && $attempt < self::MAX_ATTEMPTS && function_exists( 'as_schedule_single_action' ) ) {
                $delay = self::BACKOFF[ min( $attempt, count( self::BACKOFF ) ) - 1 ];
                as_schedule_single_action( time() + $delay, self::ACTION, [ absint( $order_id ), $attempt + 1 ], self::GROUP );
                return;
            }

            $logger->error(
                sprintf( 'Order %d webhook not delivered (attempt %d, result: %s). Giving up.', $order_id, $attempt, $result ),
                [ 'source' => 'zippyy-webhook' ]
            );

        } catch ( Throwable $e ) {
            $logger->error(
                sprintf( 'Zippyy Webhook Fatal Error for Order %d: %s', $order_id, $e->getMessage() ),
                [ 'source' => 'zippyy-webhook' ]
            );
        }
    }

    private function get_woocommerce_payload( $order ) {
        if ( ! class_exists( 'WC_REST_Orders_Controller' ) ) {
            $controller_path = WC_ABSPATH . 'includes/rest-api/Controllers/Version3/class-wc-rest-orders-controller.php';

            if ( file_exists( $controller_path ) ) {
                /*
                 * ⚠️ ARCHITECTURAL DEPENDENCY:
                 * This implementation intentionally reuses WooCommerce's internal REST serializer
                 * to keep the payload identical to the native webhook.
                 * If WooCommerce refactors its file structure or namespaces in a future major version,
                 * this will throw a RuntimeException. Always regression test on major WC upgrades.
                 */
                require_once $controller_path;
            } else {
                throw new RuntimeException( 'WC_REST_Orders_Controller is unavailable. File path may have changed in this WooCommerce version.' );
            }
        }

        $controller = new WC_REST_Orders_Controller();
        $request    = new WP_REST_Request( 'GET' );

        $response = $controller->prepare_object_for_response( $order, $request );

        $server = rest_get_server();
        if ( empty( $server ) ) {
            global $wp_rest_server;
            $wp_rest_server = new WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core WordPress global, initialised only when not yet set.
            do_action( 'rest_api_init', $wp_rest_server ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, needed to build the REST response when run outside a REST request.
            $server = rest_get_server();
        }

        // Extract data and format _links exactly as the native REST API does
        $data = $server->response_to_data( $response, false );

        return $this->ensure_store_link( $data );
    }

    /**
     * Zippyy derives the store URL from _links.self[0].href (everything before "/wp-json").
     * On sites with plain permalinks WordPress emits "?rest_route=/wc/v3/orders/N" instead,
     * which has no "/wp-json", so rewrite that one link to the pretty form.
     * Links that already contain "/wp-json" are left untouched.
     */
    private function ensure_store_link( $data ) {
        $href = $data['_links']['self'][0]['href'] ?? '';

        if ( false === strpos( $href, '/wp-json' ) ) {
            $data['_links']['self'][0] = [
                'href' => untrailingslashit( home_url() ) . '/wp-json/wc/v3/orders/' . ( $data['id'] ?? 0 ),
            ];
        }

        return $data;
    }

    /**
     * @return string 'ok' | 'retry' (transient failure) | 'fail' (do not retry)
     */
    private function post_to_endpoint( $payload ) {
        $logger   = wc_get_logger();
        $order_id = $payload['id'] ?? 0;

        $endpoint = apply_filters( 'zippyy_webhook_endpoint', get_option( 'zippyy_webhook_endpoint', self::DEFAULT_ENDPOINT ) );

        if ( empty( $endpoint ) || ! filter_var( $endpoint, FILTER_VALIDATE_URL ) ) {
            $logger->error( 'Invalid Zippyy webhook endpoint configured.', [ 'source' => 'zippyy-webhook' ] );
            return 'fail';
        }

        $body = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( false === $body ) {
            $logger->error(
                sprintf( 'Failed to JSON encode payload for Order %d.', $order_id ),
                [ 'source' => 'zippyy-webhook' ]
            );
            return 'fail';
        }

        $version = defined( 'ZIPPYY_VERSION' ) ? ZIPPYY_VERSION : '1.0.0';
        $headers = [
            'Content-Type'         => 'application/json',
            'Accept'               => 'application/json',
            'User-Agent'           => 'Zippyy-WooCommerce/' . $version,
            'X-WC-Webhook-Source'  => home_url( '/' ),
            'X-WC-Webhook-Topic'   => 'order.updated',
        ];

        // Same scheme as native WooCommerce webhooks: base64( HMAC-SHA256( body, secret ) ).
        $secret = (string) get_option( 'zippyy_webhook_secret', '' );
        if ( '' !== $secret ) {
            $headers['X-WC-Webhook-Signature'] = base64_encode( hash_hmac( 'sha256', $body, $secret, true ) );
        } else {
            $logger->warning( 'No Zippyy webhook secret configured; sending unsigned webhook.', [ 'source' => 'zippyy-webhook' ] );
        }

        // Runs in a background job, so a blocking call is safe and lets us see failures.
        $response = wp_remote_post( $endpoint, [
            'timeout'  => apply_filters( 'zippyy_webhook_timeout', 15 ),
            'blocking' => true,
            'headers'  => $headers,
            'body'     => $body,
        ] );

        if ( is_wp_error( $response ) ) {
            $logger->error(
                sprintf( 'Order %d webhook connection error: %s', $order_id, $response->get_error_message() ),
                [ 'source' => 'zippyy-webhook' ]
            );
            return 'retry';
        }

        $status_code = (int) wp_remote_retrieve_response_code( $response );

        if ( $status_code >= 200 && $status_code < 300 ) {
            return 'ok';
        }

        $logger->error(
            sprintf( 'Order %d webhook failed. HTTP=%d Body=%s', $order_id, $status_code, wp_remote_retrieve_body( $response ) ),
            [ 'source' => 'zippyy-webhook' ]
        );

        // Server errors, throttling and timeouts are worth retrying; other 4xx are not.
        return ( $status_code >= 500 || 408 === $status_code || 429 === $status_code ) ? 'retry' : 'fail';
    }
}
