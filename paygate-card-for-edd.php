<?php
/**
 * Plugin Name: PayGate.to Card Payments for Easy Digital Downloads
 * Plugin URI: https://paygate.to/instant-payment-gateway/easy-digital-downloads/
 * Description: Accept Visa, Mastercard, Apple Pay and Google Pay in Easy Digital Downloads with instant payouts in USDC to your own wallet. No KYC.
 * Version: 1.0.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: PayGate.to
 * Author URI: https://paygate.to/
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: paygate-edd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Card payments through PayGate.to's hosted checkout, paid out instantly in USDC (Polygon).
 */
final class PayGate_EDD_Card {

    const ID      = 'paygate_card';
    const VERSION = '1.0.1';
    const NAME    = 'PayGate.to Card Payments for Easy Digital Downloads';

    /** Native coins a card payout can arrive in => their PayGate.to coin path (priced via info.php). */
    const NATIVE_PAYOUTS = array(
        'polygon_pol' => 'polygon/pol',
        'eth'         => 'eth',
        'bep20_bnb'   => 'bep20/bnb',
    );

    public static function boot() {
        if ( ! self::edd_ready() ) {
            add_action( 'admin_notices', array( __CLASS__, 'missing_edd_notice' ) );

            return;
        }
        add_filter( 'edd_payment_gateways', array( __CLASS__, 'register' ) );
        add_filter( 'edd_settings_sections_gateways', array( __CLASS__, 'section' ) );
        add_filter( 'edd_settings_gateways', array( __CLASS__, 'settings' ) );
        add_action( 'edd_' . self::ID . '_cc_form', array( __CLASS__, 'checkout_note' ) );
        add_action( 'edd_gateway_' . self::ID, array( __CLASS__, 'process_purchase' ) );
        add_action( 'init', array( __CLASS__, 'listen' ) );
        add_action( 'admin_notices', array( __CLASS__, 'endpoint_notice' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );
    }

    public static function register( $gateways ) {
        $gateways[ self::ID ] = array(
            'admin_label'    => __( 'PayGate.to Card Payments', 'paygate-edd' ),
            'checkout_label' => __( 'Credit / debit card', 'paygate-edd' ),
            'supports'       => array(),
        );

        return $gateways;
    }

    public static function section( $sections ) {
        $sections[ self::ID ] = __( 'PayGate.to Card', 'paygate-edd' );

        return $sections;
    }

    public static function settings( $settings ) {
        $settings[ self::ID ] = array(
            self::ID . '_header'          => array(
                'id'   => self::ID . '_header',
                'name' => '<strong>' . __( 'PayGate.to Card Payments', 'paygate-edd' ) . '</strong>',
                'desc' => '',
                'type' => 'header',
            ),
            self::ID . '_wallet'          => array(
                'id'   => self::ID . '_wallet',
                'name' => __( 'USDC (Polygon) wallet for payouts', 'paygate-edd' ),
                'desc' => __( 'A self-custodial wallet you control, starting with 0x. Every payment is forwarded to it instantly. Never use an exchange deposit address.', 'paygate-edd' ),
                'type' => 'text',
                'size' => 'regular',
            ),
            self::ID . '_provider'        => array(
                'id'   => self::ID . '_provider',
                'name' => __( 'Provider (optional)', 'paygate-edd' ),
                'desc' => sprintf(
                    /* translators: %s: provider status URL */
                    __( 'Leave empty for the hosted page with every provider that works for the customer (recommended), or enter one provider id such as wert or stripe. <a href="%s" target="_blank" rel="noopener">Provider ids and status</a>', 'paygate-edd' ),
                    '' !== self::api_host() ? 'https://' . self::api_host() . '/control/provider-status' : 'https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint'
                ),
                'type' => 'text',
                'size' => 'regular',
            ),
            self::ID . '_tolerance'       => array(
                'id'      => self::ID . '_tolerance',
                'name'    => __( 'Fees tolerance', 'paygate-edd' ),
                'desc'    => __( 'Share of the order total (in USD) that must arrive for the order to complete. Card providers take their fee from the payment; a much lower amount means the customer edited the payment link.', 'paygate-edd' ),
                'type'    => 'select',
                'options' => array(
                    '0.60' => __( '60% (default)', 'paygate-edd' ),
                    '0.70' => '70%',
                    '0.80' => '80%',
                    '0.90' => '90%',
                ),
                'std'     => '0.60',
            ),
            self::ID . '_api_domain'      => array(
                'id'   => self::ID . '_api_domain',
                'name' => __( 'Dedicated API endpoint (required)', 'paygate-edd' ),
                'desc' => sprintf(
                    /* translators: %s: custom domain guide URL */
                    __( 'Your free DDoS-protected endpoint, for example api-yourshop-1a2b3c4d5e6f7a8b9c0d1e2f.paygate.to (<a href="%s" target="_blank" rel="noopener">get yours</a>), or your own API domain. The shared api.paygate.to is no longer accepted.', 'paygate-edd' ),
                    'https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint'
                ),
                'type' => 'text',
                'size' => 'regular',
            ),
            self::ID . '_checkout_domain' => array(
                'id'   => self::ID . '_checkout_domain',
                'name' => __( 'Checkout domain (required)', 'paygate-edd' ),
                'desc' => sprintf(
                    /* translators: %s: custom domain guide URL */
                    __( 'Your own white-label checkout domain, for example checkout.yourdomain.com (<a href="%s" target="_blank" rel="noopener">custom domain guide</a>). PayGate addresses such as checkout.paygate.to are no longer accepted.', 'paygate-edd' ),
                    'https://paygate.to/white-label-api-custom-domain-guide/'
                ),
                'type' => 'text',
                'size' => 'regular',
            ),
            self::ID . '_theme'           => array(
                'id'   => self::ID . '_theme',
                'name' => __( 'Checkout colour (optional)', 'paygate-edd' ),
                'desc' => __( 'Hex code or CSS colour name for the hosted page, for example #7c3aed.', 'paygate-edd' ),
                'type' => 'text',
                'size' => 'regular',
            ),
            self::ID . '_logo_url'        => array(
                'id'   => self::ID . '_logo_url',
                'name' => __( 'Checkout logo URL (optional)', 'paygate-edd' ),
                'desc' => __( 'Your logo on the hosted page (https URL).', 'paygate-edd' ),
                'type' => 'text',
                'size' => 'regular',
            ),
        );

        return $settings;
    }

    public static function action_links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=download&page=edd-settings&tab=gateways&section=' . self::ID ) ) . '">' . esc_html__( 'Settings', 'paygate-edd' ) . '</a>' );

        return $links;
    }

    public static function checkout_note() {
        echo '<p class="paygate-edd-note">' . esc_html__( 'You will pay securely by card, Apple Pay or Google Pay on the next page.', 'paygate-edd' ) . '</p>';
    }

    /**
     * Checkout: records the pending order, creates its PayGate.to wallet and sends the customer to the payment page.
     */
    public static function process_purchase( $purchase_data ) {
        if ( ! wp_verify_nonce( $purchase_data['gateway_nonce'], 'edd-gateway' ) ) {
            wp_die( esc_html__( 'Nonce verification has failed', 'paygate-edd' ), esc_html__( 'Error', 'paygate-edd' ), array( 'response' => 403 ) );
        }
        $wallet = (string) self::opt( 'wallet' );
        if ( '' === $wallet ) {
            edd_set_error( 'paygate_not_configured', __( 'This payment method is not available right now.', 'paygate-edd' ) );
            edd_send_back_to_checkout( '?payment-mode=' . self::ID );
            return;
        }
        if ( '' === self::api_host() || '' === self::checkout_host() ) {
            edd_set_error( 'paygate_not_configured', __( 'This payment method is not set up yet. Please choose another payment method or contact the store.', 'paygate-edd' ) );
            edd_send_back_to_checkout( '?payment-mode=' . self::ID );
            return;
        }

        $order_id = self::build_order(
            array(
                'price'        => $purchase_data['price'],
                'date'         => isset( $purchase_data['date'] ) ? $purchase_data['date'] : null,
                'user_email'   => $purchase_data['user_email'],
                'purchase_key' => $purchase_data['purchase_key'],
                'currency'     => edd_get_currency(),
                'downloads'    => $purchase_data['downloads'],
                'user_info'    => $purchase_data['user_info'],
                'cart_details' => $purchase_data['cart_details'],
                'gateway'      => self::ID,
                'status'       => 'pending',
            )
        );
        if ( ! $order_id ) {
            edd_record_gateway_error( __( 'Payment Error', 'paygate-edd' ), __( 'The order could not be created before sending the customer to PayGate.to.', 'paygate-edd' ) );
            edd_send_back_to_checkout( '?payment-mode=' . self::ID );
            return;
        }
        EDD()->session->set( 'edd_resume_payment', $order_id );

        $created = self::request( 'GET', 'https://' . self::api_host() . '/control/wallet.php?address=' . rawurlencode( $wallet ) . '&callback=' . rawurlencode( self::callback_url( $order_id ) ) );
        if ( null === $created || empty( $created['address_in'] ) || ! is_string( $created['address_in'] ) ) {
            edd_insert_payment_note( $order_id, __( 'PayGate.to: the payment could not be started (wallet request failed).', 'paygate-edd' ) );
            edd_set_error( 'paygate_unavailable', __( 'Payment could not be started. Please try again in a moment.', 'paygate-edd' ) );
            edd_send_back_to_checkout( '?payment-mode=' . self::ID );
            return;
        }

        $provider = (string) self::opt( 'provider' );
        $query    = 'address=' . self::keep_encoded( $created['address_in'] )
            . '&amount=' . rawurlencode( self::amount( $purchase_data['price'] ) )
            . ( '' !== $provider ? '&provider=' . rawurlencode( $provider ) : '' )
            . '&email=' . rawurlencode( (string) $purchase_data['user_email'] )
            . '&currency=' . rawurlencode( strtoupper( edd_get_currency() ) );
        if ( '' === $provider ) {
            foreach ( array( 'theme' => 'theme', 'logo_url' => 'logo' ) as $setting => $param ) {
                $value = (string) self::opt( $setting );
                if ( '' !== $value ) {
                    $query .= '&' . $param . '=' . rawurlencode( $value );
                }
            }
            if ( '' !== (string) self::opt( 'checkout_domain' ) ) {
                $query .= '&domain=' . rawurlencode( self::checkout_host() );
            }
        }
        $url = 'https://' . self::checkout_host() . '/' . ( '' !== $provider ? 'process-payment.php' : 'pay.php' ) . '?' . $query;

        wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- PayGate.to's checkout host
        exit;
    }

    /**
     * PayGate.to's callback (?edd-listener=paygate_card): verified, then the order completes when enough arrived.
     */
    public static function listen() {
        if ( ! isset( $_GET['edd-listener'] ) || self::ID !== $_GET['edd-listener'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed by PayGate.to
            return;
        }
        list( $order, $params ) = self::authenticate();
        $txid = trim( (string) $params['txid_in'] );
        $coin = strtolower( (string) $params['coin'] );
        $seen = $params['value_coin'] . ' ' . $coin;

        if ( isset( $params['pending'] ) && '1' === $params['pending'] ) {
            self::respond( 200, 'ok' ); // unconfirmed: the confirmed callback follows
        }
        if ( ! self::lock( $order->id ) ) {
            self::respond( 503, 'busy, retry later' );
        }
        register_shutdown_function( array( __CLASS__, 'unlock' ), $order->id );
        $order = self::fresh_order( $order->id ); // inside the lock
        if ( self::already_recorded( $order->id, $txid ) ) {
            self::respond( 200, 'ok' );
        }
        if ( ! self::pays_us( $params, array( (string) self::opt( 'wallet' ) ) ) ) {
            /* translators: 1: amount and coin, 2: transaction id */
            self::problem( $order, $txid, sprintf( __( 'PayGate.to: received %1$s (%2$s), but the payout did not go to the wallet configured here. The order was not completed.', 'paygate-edd' ), $seen, $txid ) );
            self::respond( 200, 'ok' );
        }

        // Payouts arrive in USDC or USDT; some providers pay out in POL, ETH or BNB, priced in USD here.
        $received_usd = null;
        if ( preg_match( '/_(usdc|usdt)$/', $coin ) ) {
            $received_usd = (float) $params['value_coin'];
        } elseif ( isset( self::NATIVE_PAYOUTS[ $coin ] ) ) {
            $info = self::request( 'GET', 'https://' . self::api_host() . '/crypto/' . self::NATIVE_PAYOUTS[ $coin ] . '/info.php' );
            if ( null === $info || ! isset( $info['prices']['USD'] ) || ! is_numeric( $info['prices']['USD'] ) ) {
                self::respond( 503, 'price unavailable' ); // PayGate.to calls again
            }
            $received_usd = (float) $params['value_coin'] * (float) $info['prices']['USD'];
        }
        if ( null === $received_usd ) {
            /* translators: 1: amount and coin, 2: transaction id */
            self::problem( $order, $txid, sprintf( __( 'PayGate.to: received %1$s (%2$s) on the card payment address. Check it before releasing the order.', 'paygate-edd' ), $seen, $txid ) );
            self::respond( 200, 'ok' );
        }
        $order = self::fresh_order( $order->id ); // again, after the price lookup
        if ( ! $order ) {
            self::respond( 404, 'unknown order' );
        }
        if ( ! self::is_open( $order ) ) {
            self::not_open( $order, $txid, $seen );
        }

        $snapshot  = self::snapshot( $order );
        $total     = (float) $order->total;
        $currency  = strtoupper( (string) $order->currency );
        $tolerance = is_numeric( self::opt( 'tolerance', '0.60' ) ) ? max( 0.5, min( 1.0, (float) self::opt( 'tolerance', '0.60' ) ) ) : 0.60;
        $expected  = $total;
        if ( 'USD' !== $currency ) {
            $conversion = self::request( 'GET', 'https://' . self::api_host() . '/control/convert.php?value=' . rawurlencode( self::amount( $total ) ) . '&from=' . rawurlencode( strtolower( $currency ) ) );
            if ( null === $conversion || ! isset( $conversion['value_coin'] ) || ! is_numeric( $conversion['value_coin'] ) ) {
                self::respond( 503, 'conversion unavailable' ); // PayGate.to calls again
            }
            $expected = (float) $conversion['value_coin'];
            $order    = self::fresh_order( $order->id );
            if ( ! $order || self::snapshot( $order ) !== $snapshot ) {
                self::respond( 503, 'order changed, retry later' ); // checked again against the order as it is then
            }
        }
        $received = $expected > 0 ? $received_usd * $total / $expected : 0.0; // in the order currency
        if ( $received_usd < $tolerance * $expected ) {
            /* translators: 1: amount and coin, 2: USD received, 3: USD expected, 4: percentage, 5: transaction id */
            self::problem( $order, $txid, sprintf( __( 'PayGate.to: underpaid. Received %1$s (%2$s USD); the order total is %3$s USD and at least %4$d%% is required. TXID: %5$s', 'paygate-edd' ), $seen, number_format( $received_usd, 2, '.', '' ), number_format( $expected, 2, '.', '' ), (int) round( $tolerance * 100 ), $txid ), $received );
            self::respond( 200, 'ok' );
        }

        self::complete( $order, $txid, $received, $params );
        self::respond( 200, 'ok' );
    }

    // ------------------------------------------------------------------
    // Shared PayGate.to helpers (identical in the card and crypto plugins)
    // ------------------------------------------------------------------

    /** Order statuses a payment can still complete (plus On Hold, when this plugin put the order on hold). */
    const OPEN_STATUSES = array( 'pending', 'abandoned', 'failed' );

    /** Easy Digital Downloads 3 is loaded (also covers EDD Pro, whose plugin folder has another name). */
    private static function edd_ready() {
        return function_exists( 'edd_get_order' ) && function_exists( 'edd_add_order_transaction' );
    }

    public static function missing_edd_notice() {
        /* translators: %s: plugin name */
        echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( '%s needs Easy Digital Downloads 3.7 or newer.', 'paygate-edd' ), self::NAME ) ) . '</p></div>';
    }

    /** On activation: create the order-token secret now, before any checkout needs it. */
    public static function activate() {
        self::secret();
    }

    private static function is_open( $order ) {
        if ( in_array( $order->status, self::OPEN_STATUSES, true ) ) {
            return true;
        }

        // An order someone else put On Hold (for example for a fraud review) stays on hold.
        return 'on_hold' === $order->status && '' !== (string) edd_get_order_meta( $order->id, '_paygate_hold', true );
    }

    /**
     * The order as stored now. Another request may have changed it since this one first read it, so this
     * request's cached copies (order, its meta and transaction lists) are dropped first.
     */
    private static function fresh_order( $order_id ) {
        wp_cache_delete( (int) $order_id, 'edd-orders' );
        wp_cache_delete( 'last_changed', 'edd-orders' );
        wp_cache_delete( 'last_changed', 'edd-order_transactions' );
        wp_cache_delete( (int) $order_id, 'edd_order_meta' );

        return edd_get_order( $order_id );
    }

    /** What the order looked like when the callback was checked; compared again after slow network calls. */
    private static function snapshot( $order ) {
        return implode( '|', array( self::amount( $order->total ), strtoupper( (string) $order->currency ), (string) $order->status, (string) $order->gateway ) );
    }

    private static function opt( $key, $default = '' ) {
        $value = edd_get_option( self::ID . '_' . $key, $default );

        return is_string( $value ) ? trim( $value ) : $value;
    }

    /**
     * The store's API endpoint: a dedicated PayGate endpoint (api-….paygate.to) or its own API domain.
     * '' when not set, not valid, or another PayGate address such as the shared api.paygate.to.
     */
    private static function api_host() {
        $host = self::host( (string) self::opt( 'api_domain' ), '' );
        if ( preg_match( '/^api-(?:[a-z0-9]{1,34}-)?[0-9a-f]{24}\.paygate\.to$/', $host ) ) {
            return $host;
        }

        return self::is_paygate_host( $host ) ? '' : $host;
    }

    /** The store's own checkout domain; PayGate addresses such as checkout.paygate.to are not accepted. '' when not set. */
    private static function checkout_host() {
        $host = self::host( (string) self::opt( 'checkout_domain' ), '' );

        return self::is_paygate_host( $host ) ? '' : $host;
    }

    private static function is_paygate_host( $host ) {
        return 'paygate.to' === $host || 'paygate.sbs' === $host || (bool) preg_match( '/\.paygate\.(to|sbs)$/', $host );
    }

    /**
     * Admin notice while the gateway is active without its own API endpoint and checkout domain:
     * customers who choose it at checkout get an error until both are set.
     */
    public static function endpoint_notice() {
        if ( ! current_user_can( 'manage_shop_settings' ) || ! edd_is_gateway_active( self::ID ) || ( '' !== self::api_host() && '' !== self::checkout_host() ) ) {
            return;
        }
        echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'PayGate.to: card payments cannot be completed until you add your own API endpoint and checkout domain.', 'paygate-edd' ) . '</strong> '
            . esc_html__( 'The shared api.paygate.to and checkout.paygate.to no longer accept store payments.', 'paygate-edd' ) . ' '
            . '<a href="' . esc_url( 'https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get your dedicated endpoint', 'paygate-edd' ) . '</a>'
            . ' · <a href="' . esc_url( admin_url( 'edit.php?post_type=download&page=edd-settings&tab=gateways&section=' . self::ID ) ) . '">' . esc_html__( 'PayGate.to settings', 'paygate-edd' ) . '</a></p></div>';
    }

    private static function host( $value, $default ) {
        $host = strtolower( trim( $value ) );
        $host = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $host );
        $parts = explode( '/', $host, 2 );
        $host  = rtrim( $parts[0], '.' );
        if ( '' === $host || ! preg_match( '/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host ) ) {
            return $default;
        }

        return $host;
    }

    /** GET or POST (JSON) to the PayGate.to API; the decoded object, or null on any failure. */
    private static function request( $method, $url, $json = null ) {
        $args = array(
            'timeout'     => 30,
            'redirection' => 0,
            'user-agent'  => 'EDD-PayGate/' . self::VERSION,
            'headers'     => array( 'Accept' => 'application/json' ),
        );
        if ( null !== $json ) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body']                    = wp_json_encode( $json );
            $response                        = wp_remote_post( $url, $args );
        } else {
            $response = wp_remote_get( $url, $args );
        }
        if ( is_wp_error( $response ) ) {
            // Never log URLs: the callback URL inside them carries the order token.
            edd_debug_log( 'PayGate.to request to ' . wp_parse_url( $url, PHP_URL_HOST ) . ' failed: ' . preg_replace( '#[a-z][a-z0-9+.-]*://\S+#i', '[url]', $response->get_error_message() ) );

            return null;
        }
        if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return null;
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || ( isset( $data['status'] ) && is_string( $data['status'] ) && 'error' === strtolower( $data['status'] ) ) ) {
            return null;
        }

        return $data;
    }

    /** Values PayGate.to returns already percent-encoded are passed through; anything else is encoded. */
    private static function keep_encoded( $value ) {
        $value = (string) $value;
        if ( preg_match( '/%[0-9A-Fa-f]{2}/', $value ) && preg_match( '/^(?:[A-Za-z0-9._~-]|%[0-9A-Fa-f]{2})+$/', $value ) ) {
            return $value;
        }

        return rawurlencode( $value );
    }

    private static function amount( $value, $decimals = 2 ) {
        $text = number_format( (float) $value, $decimals, '.', '' );

        return false !== strpos( $text, '.' ) ? rtrim( rtrim( $text, '0' ), '.' ) : $text;
    }

    /**
     * This site's secret for order tokens, kept in the database. Created on activation; if it is missing,
     * the first request inserts it and every request then uses the stored value, so two requests at
     * the same moment cannot end up with different secrets.
     */
    private static function secret() {
        $secret = get_option( 'paygate_edd_secret' );
        if ( is_string( $secret ) && strlen( $secret ) >= 32 ) {
            return $secret;
        }
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('paygate_edd_secret', %s, 'no')", bin2hex( random_bytes( 32 ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        wp_cache_delete( 'paygate_edd_secret', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        $secret = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'paygate_edd_secret'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( strlen( $secret ) < 32 ) {
            // A shorter value was stored by hand: replace it once with a full-length secret.
            $secret = bin2hex( random_bytes( 32 ) );
            update_option( 'paygate_edd_secret', $secret, false );
        }

        return $secret;
    }

    private static function token( $order_id ) {
        return hash_hmac( 'sha256', 'paygate|' . self::ID . '|order|' . (int) $order_id, self::secret() );
    }

    /** Where PayGate.to sends callbacks: the site's index.php (from the WordPress settings, never the Host header). */
    private static function callback_base() {
        return home_url( 'index.php' );
    }

    /**
     * The callback URL for an order. Its base is saved with the order, so the signature is checked
     * against the exact URL PayGate.to was given even if the site's scheme or home URL changes later.
     */
    private static function callback_url( $order_id ) {
        $base = self::callback_base();
        edd_update_order_meta( $order_id, '_paygate_callback_base', $base );

        return $base . '?edd-listener=' . self::ID . '&order=' . (int) $order_id . '&pg_token=' . self::token( $order_id );
    }

    private static function signed_base( $order_id ) {
        $base = $order_id > 0 ? (string) edd_get_order_meta( $order_id, '_paygate_callback_base', true ) : '';

        return preg_match( '#^https?://[^?\#\s]+$#i', $base ) ? $base : self::callback_base();
    }

    /** The undecoded query string of the request. */
    private static function raw_query() {
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            $uri  = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified byte for byte
            $uri  = explode( '#', $uri, 2 );
            $mark = strpos( $uri[0], '?' );

            return false === $mark ? '' : substr( $uri[0], $mark + 1 );
        }

        return isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    }

    /** Query parameters; a repeated name keeps its last value (PayGate.to's, which comes last). */
    private static function parse_query( $raw ) {
        $params = array();
        foreach ( explode( '&', $raw ) as $pair ) {
            if ( '' === $pair ) {
                continue;
            }
            $eq                   = strpos( $pair, '=' );
            $name                 = urldecode( false === $eq ? $pair : substr( $pair, 0, $eq ) );
            $params[ $name ]      = false === $eq ? '' : urldecode( substr( $pair, $eq + 1 ) );
        }

        return $params;
    }

    /** PayGate.to's RSA signature over the callback URL ($base) plus the raw query. Empty string when valid. */
    private static function verify_signature( $base ) {
        $signature = isset( $_SERVER['HTTP_X_PAYGATE_SIGNATURE'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_X_PAYGATE_SIGNATURE'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ( '' === $signature ) {
            return 'signature_absent';
        }
        if ( ! function_exists( 'openssl_verify' ) ) {
            return 'openssl_unavailable';
        }
        $key_id = isset( $_SERVER['HTTP_X_PAYGATE_KEY_ID'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_X_PAYGATE_KEY_ID'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $key_id = '' === $key_id ? 'v1' : $key_id;
        if ( ! preg_match( '/^[A-Za-z0-9_-]{1,32}$/', $key_id ) ) {
            return 'unknown_key_id';
        }
        $file = __DIR__ . '/keys/paygate_callback_public_' . $key_id . '.pem';
        $pem  = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( ! is_string( $pem ) || '' === $pem ) {
            return 'unknown_key_id';
        }
        $public_key = openssl_pkey_get_public( $pem );
        if ( false === $public_key ) {
            return 'bad_public_key';
        }
        $raw = base64_decode( $signature, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
        if ( false === $raw || '' === $raw ) {
            return 'signature_not_base64';
        }
        $query  = self::raw_query();
        $signed = '' === $query ? $base : $base . '?' . $query;
        $result = openssl_verify( $signed, $raw, $public_key, OPENSSL_ALGO_SHA256 );

        return 1 === $result ? '' : ( -1 === $result ? 'openssl_error' : 'signature_mismatch' );
    }

    private static function respond( $code, $text ) {
        status_header( $code );
        nocache_headers();
        header( 'Content-Type: text/plain; charset=utf-8' );
        echo esc_html( $text );
        exit;
    }

    /**
     * When PayGate.to lists the payout addresses (address_out), at least 90% of the payment must go
     * to the wallets configured here, so a leaked callback URL cannot be registered with another wallet.
     */
    private static function pays_us( array $params, array $wallets ) {
        if ( ! isset( $params['address_out'] ) || '' === trim( (string) $params['address_out'] ) ) {
            return true; // nothing to compare with
        }
        $shares = json_decode( (string) $params['address_out'], true );
        if ( ! is_array( $shares ) ) {
            return false;
        }
        $ours = array();
        foreach ( $wallets as $wallet ) {
            if ( '' !== trim( (string) $wallet ) ) {
                $ours[] = strtolower( trim( (string) $wallet ) );
            }
        }
        $share = 0.0;
        foreach ( $shares as $address => $value ) {
            if ( in_array( strtolower( trim( (string) $address ) ), $ours, true ) && is_numeric( $value ) ) {
                $share += (float) $value;
            }
        }

        return $share >= 0.9;
    }

    /** Checks the request; returns [order, params] or answers and exits. */
    private static function authenticate() {
        $params   = self::parse_query( self::raw_query() );
        $order_id = isset( $params['order'] ) ? (int) $params['order'] : 0;
        $reason   = self::verify_signature( self::signed_base( $order_id ) );
        if ( '' !== $reason ) {
            edd_debug_log( 'PayGate.to callback rejected: ' . $reason );
            self::respond( 403, 'invalid signature' );
        }
        if ( $order_id < 1 || ! hash_equals( self::token( $order_id ), isset( $params['pg_token'] ) ? (string) $params['pg_token'] : '' ) ) {
            self::respond( 403, 'invalid order token' );
        }
        $order = edd_get_order( $order_id );
        if ( ! $order || self::ID !== $order->gateway || ! isset( $params['txid_in'], $params['value_coin'], $params['coin'] ) || '' === trim( (string) $params['txid_in'] ) ) {
            self::respond( 404, 'unknown order or missing payment data' );
        }

        return array( $order, $params );
    }

    /**
     * One callback (or checkout resuming the order) per order at a time. MySQL locks are server-wide,
     * so the name includes this site's database and table prefix.
     */
    private static function lock_name( $order_id ) {
        global $wpdb;

        return 'paygate_edd_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 12 ) . '_' . (int) $order_id;
    }

    private static function lock( $order_id ) {
        global $wpdb;

        // A MySQL named lock: it must reach the database every time, so it cannot be cached.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 20)', self::lock_name( $order_id ) ) );
    }

    public static function unlock( $order_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $order_id ) ) );
    }

    /**
     * Checkout: builds the order. When the customer resumes an earlier order, it is rebuilt only while no
     * PayGate.to callback for it is being processed, so a payment is never checked against a changing cart.
     */
    private static function build_order( array $order_data ) {
        $resume = (int) EDD()->session->get( 'edd_resume_payment' );
        if ( $resume > 0 && ! self::lock( $resume ) ) {
            edd_set_error( 'paygate_busy', __( 'A payment for this order is being confirmed. Please wait a moment and refresh the page.', 'paygate-edd' ) );

            return 0;
        }
        $order_id = edd_build_order( $order_data );
        if ( $resume > 0 ) {
            self::unlock( $resume );
        }

        return (int) $order_id;
    }

    private static function already_recorded( $order_id, $txid ) {
        $found = edd_get_order_transactions(
            array(
                'object_id'      => (int) $order_id,
                'object_type'    => 'order',
                'transaction_id' => $txid,
                'number'         => 1,
                'fields'         => 'ids',
            )
        );

        return ! empty( $found );
    }

    /** Records an incoming payment on the order (shown with the order in the admin area); $total is what arrived, in the order currency. */
    private static function record( $order_id, $txid, $status, $total ) {
        edd_add_order_transaction(
            array(
                'object_id'      => (int) $order_id,
                'object_type'    => 'order',
                'transaction_id' => $txid,
                'gateway'        => self::ID,
                'status'         => $status,
                'total'          => (float) $total,
            )
        );
    }

    /**
     * A payment that did not complete the order: noted on the order, which is put on hold for review
     * (orders that are already complete or refunded keep their status).
     */
    private static function problem( $order, $txid, $note, $received = 0 ) {
        self::record( $order->id, $txid, 'failed', round( (float) $received, 2 ) );
        edd_insert_payment_note( $order->id, $note );
        if ( in_array( $order->status, self::OPEN_STATUSES, true ) ) {
            edd_update_order_meta( $order->id, '_paygate_hold', $txid );
            edd_update_order_status( $order->id, 'on_hold' );
        }
    }

    /** A payment for an order that is no longer open: noted and recorded, the order keeps its status. */
    private static function not_open( $order, $txid, $seen ) {
        if ( 'on_hold' === $order->status ) {
            /* translators: 1: amount and coin, 2: transaction id */
            $note = sprintf( __( 'PayGate.to: received %1$s (%2$s) while the order is On Hold. It was not completed: check the payment before releasing the order.', 'paygate-edd' ), $seen, $txid );
        } else {
            /* translators: 1: order status, 2: amount and coin, 3: transaction id */
            $note = sprintf( __( 'PayGate.to: extra payment. The order is %1$s, so %2$s (%3$s) was not applied. Refund the customer if needed.', 'paygate-edd' ), $order->status, $seen, $txid );
        }
        self::problem( $order, $txid, $note );
        self::respond( 200, 'ok' );
    }

    /** A payment that completes the order. */
    private static function complete( $order, $txid, $received, $params ) {
        self::record( $order->id, $txid, 'complete', round( (float) $received, 2 ) );
        /* translators: 1: amount and coin, 2: incoming transaction id, 3: payout transaction id */
        edd_insert_payment_note( $order->id, sprintf( __( 'PayGate.to: received %1$s. TXID in: %2$s, payout: %3$s', 'paygate-edd' ), $params['value_coin'] . ' ' . strtolower( (string) $params['coin'] ), trim( (string) $params['txid_in'] ), isset( $params['txid_out'] ) ? (string) $params['txid_out'] : '' ) );
        edd_delete_order_meta( $order->id, '_paygate_hold' );
        edd_update_order_status( $order->id, 'complete' );
    }
}

register_activation_hook( __FILE__, array( 'PayGate_EDD_Card', 'activate' ) );
add_action( 'plugins_loaded', array( 'PayGate_EDD_Card', 'boot' ) );
