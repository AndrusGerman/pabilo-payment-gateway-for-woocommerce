<?php
/**
 * WooCommerce Blocks integration for Pabilo.
 *
 * @package Pabilo_PG_Gateway
 */

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Pabilo_PG_Blocks_Integration extends AbstractPaymentMethodType {

    /** @var Pabilo_PG_Gateway|null Gateway instance. */
    private $gateway;

    /** @var string Payment method identifier. */
    protected $name = 'pabilo_gateway';

    public function initialize() {
        $this->settings = get_option( 'woocommerce_pabilo_gateway_settings', array() );
        $gateways       = WC()->payment_gateways()->payment_gateways();
        $this->gateway  = isset( $gateways[ $this->name ] ) ? $gateways[ $this->name ] : null;
    }

    public function is_active() {
        return $this->gateway && $this->gateway->is_available();
    }

    public function get_payment_method_script_handles() {
        $plugin_file = defined( 'PABILOPG_PLUGIN_FILE' )
            ? PABILOPG_PLUGIN_FILE
            : dirname( __DIR__ ) . '/pabilo-payment-gateway-for-woocommerce.php';
        $script_path = 'assets/js/pabilo-blocks.js';
        $script_file = plugin_dir_path( $plugin_file ) . $script_path;

        if ( ! is_readable( $script_file ) ) {
            return array();
        }

        wp_register_script(
            'pabilopg-blocks-integration',
            plugins_url( $script_path, $plugin_file ),
            array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ),
            defined( 'PABILOPG_VERSION' ) ? PABILOPG_VERSION : '1.0.7',
            true
        );

        return array( 'pabilopg-blocks-integration' );
    }

    public function get_payment_method_data() {
        $supports = array( 'products' );
        if ( $this->gateway ) {
            $supports = array_values( array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) );
        }

        return array(
            'title'       => $this->gateway ? $this->gateway->get_title() : $this->get_setting( 'title', 'Pago Móvil / Transferencia (Pabilo)' ),
            'description' => $this->gateway ? wp_strip_all_tags( $this->gateway->get_description() ) : wp_strip_all_tags( $this->get_setting( 'description' ) ),
            'supports'    => $supports,
            'icon'        => $this->gateway ? $this->gateway->icon : 'https://pabilo.app/pabilo_favicon_light.png',
        );
    }
}
