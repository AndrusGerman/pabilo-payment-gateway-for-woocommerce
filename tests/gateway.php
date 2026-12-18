<?php
// CLI only. Usage: php tests/gateway.php /path/to/unpacked/woocommerce [plugin-directory]
// The WooCommerce settings, gateway and Blocks base classes are real. No network or store is used.
if ( 'cli' !== PHP_SAPI ) {
    exit;
}
define( 'ABSPATH', __DIR__ . '/' );
$wc = $argv[1];
$root = $argv[2] ?? dirname( __DIR__ );
require $wc . '/includes/abstracts/abstract-wc-settings-api.php';
require $wc . '/includes/abstracts/abstract-wc-payment-gateway.php';
require $wc . '/src/Blocks/Integrations/IntegrationInterface.php';
require $wc . '/src/Blocks/Payments/PaymentMethodTypeInterface.php';
require $wc . '/src/Blocks/Payments/Integrations/AbstractPaymentMethodType.php';

const SETTINGS = 'woocommerce_pabilo_gateway_settings';
const FIRST_BANK = '660000000000000000000001';
const SECOND_BANK = '660000000000000000000002';
const THIRD_BANK = '660000000000000000000003';
const OWNER_ID = '660000000000000000000004';
const LINK_ID = '660000000000000000000005';
const LINK_URL = 'https://pabilo.app/pay/' . LINK_ID;
const API = 'https://api.pabilo.app';
$checks = 0;
function check( $condition, $name ) {
    if ( ! $condition ) {
        throw new RuntimeException( $name );
    }
    ++$GLOBALS['checks'];
}

function add_action() {}
function add_filter() {}
function do_action() {}
function apply_filters( $key, $value ) { return $value; }
function __( $text ) { return $text; }
function esc_html_e( $text ) { echo esc_html( $text ); }
function esc_html( $text ) { return htmlspecialchars( $text ); }
function esc_attr( $text ) { return esc_html( $text ); }
function wp_kses_post( $text ) { return $text; }
function wpautop( $text ) { return $text; }
function wp_unslash( $text ) { return $text; }
function wp_strip_all_tags( $text ) { return strip_tags( $text ); }
function sanitize_text_field( $text ) { return trim( strip_tags( $text ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function wp_list_pluck( $rows, $field ) { return array_map( function ( $r ) use ( $field ) { return $r[ $field ]; }, $rows ); }
function disabled( $a, $b ) { if ( $a === $b ) { echo 'disabled'; } }
function selected( $a, $b ) { if ( $a === $b ) { echo 'selected="selected"'; } }
function is_admin() { return $GLOBALS['admin']; }
function current_user_can( $permission ) { return is_admin() && 'manage_woocommerce' === $permission; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; return true; }
function wc_add_notice( $message ) { $GLOBALS['notices'][] = $message; }
function wc_get_order() { return $GLOBALS['order']; }
function add_query_arg( $key, $id, $url ) { return "$url?$key=$id"; }
function WC() {
    return new class {
        public $cart = null;
        public function api_request_url() { return 'https://shop.invalid/hook'; }
        public function payment_gateways() {
            return new class {
                public function payment_gateways() { return array( 'pabilo_gateway' => $GLOBALS['gateway'] ); }
            };
        }
    };
}
function wc_get_logger() { return new class { public function error() {} public function debug() {} }; }
function is_wp_error( $result ) { return false; }
function wp_remote_get( $url, $request ) { return call_fixture( 'GET', $url, $request ); }
function wp_remote_post( $url, $request ) { return call_fixture( 'POST', $url, $request ); }
function wp_remote_request( $url, $request ) { return call_fixture( $request['method'], $url, $request ); }
function wp_remote_retrieve_body( $result ) { return json_encode( $result[1] ); }
function wp_remote_retrieve_response_code( $result ) { return $result[0]; }
function call_fixture( $method, $url, $request ) {
    global $banks, $link, $created, $patches, $admin, $calls, $outage;
    ++$calls;
    if ( 'GET' === $method && API . '/v2/paymentlink/' . LINK_ID . '/info' === $url ) {
        check( empty( $request['headers']['appkey'] ), 'Public status needs no credential' );
        return array( $outage ? 503 : 200, array( 'data' => array( 'payment_link' => $link ) ) );
    }
    check( ! empty( $request['headers']['appkey'] ) && 0 === $request['redirection'], 'Server-only authenticated request' );
    if ( 'GET' === $method && $admin ) {
        if ( API . '/me' === $url ) {
            return array( 200, array( 'user' => array( 'id' => OWNER_ID ) ) );
        }
        if ( API . '/me/usersbank' === $url ) {
            return array( $outage ? 503 : 200, array( 'user_banks' => $banks ) );
        }
    }
    $body = json_decode( $request['body'] ?? '', true );
    if ( 'POST' === $method && API . '/v2/paymentlink' === $url ) {
        if ( empty( $body ) ) {
            return array( 400, array( 'error' => 'BAD_REQUEST', 'message' => 'methods is required' ) );
        }
        $created[] = $body;
        $link = array_merge( $body, array(
            'id' => LINK_ID, 'url' => LINK_URL, 'status' => 'pending', 'user_id' => OWNER_ID,
            'user_bank_id' => $body['methods'][0]['user_bank_id'], 'version' => 2,
        ) );
        return array( 200, array( 'paymentlink' => $link ) );
    }
    if ( 'PATCH' === $method && API . '/paymentlink/' . LINK_ID . '/patch' === $url ) {
        ++$patches;
        $link['amount'] = $body['amount'];
        return array( 200, array( 'payment_link' => $link ) );
    }
    throw new RuntimeException( "Unexpected request $method $url" );
}

class FixtureOrder {
    public $meta = array();
    public $total = '31.25';
    public $completed = 0;
    public function get_total() { return $this->total; }
    public function get_id() { return 7; }
    public function get_currency() { return 'VES'; }
    public function get_order_number() { return '7'; }
    public function get_checkout_order_received_url() { return 'https://shop.invalid/received'; }
    public function get_meta( $key ) { return $this->meta[ $key ] ?? ''; }
    public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
    public function get_payment_method() { return 'pabilo_gateway'; }
    public function needs_payment() { return ! $this->is_paid(); }
    public function has_status() { return false; }
    public function is_paid() { return $this->completed > 0; }
    public function payment_complete( $id ) { check( LINK_ID === $id, 'Receipt ID' ); ++$this->completed; }
    public function add_order_note() {}
    public function save() {}
}

require $root . '/pabilo-payment-gateway-for-woocommerce.php';
pabilopg_gateway_init();
require $root . '/includes/class-pabilopg-blocks-integration.php';
$admin = true;
$outage = false;
$calls = $patches = 0;
$created = array();
$_GET['section'] = 'pabilo_gateway';
$options[ SETTINGS ] = array( 'api_key' => 'fixture', 'enabled' => 'yes', 'user_bank_id' => FIRST_BANK );
$banks = array(
    array( 'id' => FIRST_BANK, 'provider' => 'BINANCE_APP', 'payment_link' => false ),
    array( 'id' => SECOND_BANK, 'provider' => 'VE_BAN', 'payment_link' => true, 'metadata' => array(
        array( 'key_name' => 'NOTIFICATION_ACCOUNT_LINK_ID', 'key_value' => THIRD_BANK ),
    ) ),
    array( 'id' => THIRD_BANK, 'payment_link' => true ),
    array( 'id' => str_repeat( 'a', 24 ), 'is_disabled' => true ),
    array( 'id' => str_repeat( 'b', 24 ), 'is_block_by_bank' => true ),
    array( 'id' => str_repeat( 'c', 24 ), 'to_trash' => true ),
    array( 'id' => str_repeat( 'd', 24 ), 'user_id' => 'another-owner' ),
);
$gateway = new Pabilo_PG_Gateway();
$field = $gateway->form_fields['user_bank_ids'];
check( array_keys( $field['options'] ) === array( FIRST_BANK, SECOND_BANK ), 'Only usable accounts offered' );
check( $gateway->user_bank_ids === array( FIRST_BANK ) && $gateway->is_available(), 'Legacy setting migrated' );
$html = $gateway->generate_multiselect_html( 'user_bank_ids', $field );
check( false !== strpos( $html, 'multiple="multiple"' ) && false !== strpos( $html, 'user_bank_ids[]' ), 'WooCommerce multiselect' );
check( false !== strpos( $html, 'Binance' ) && 1 === substr_count( $html, 'selected="selected"' ), 'Binance shown and selected' );
check( 'CREATE_ROUTE_REACHED' === $gateway->check_api_access()['result'] && empty( $created ), 'Diagnostic creates no links' );
$_POST = array(
    'woocommerce_pabilo_gateway_enabled' => '1',
    'woocommerce_pabilo_gateway_api_key' => 'fixture',
    'woocommerce_pabilo_gateway_user_bank_ids' => array( FIRST_BANK, SECOND_BANK, FIRST_BANK ),
);
$gateway->process_admin_options();
$both = array( FIRST_BANK, SECOND_BANK );
check( $both === get_option( SETTINGS )['user_bank_ids'], 'Multiselect saved without duplicates' );
$_POST['woocommerce_pabilo_gateway_user_bank_ids'] = array( THIRD_BANK );
$gateway->process_admin_options();
check( $both === get_option( SETTINGS )['user_bank_ids'] && ! empty( $gateway->errors ), 'Reject forged selection' );
$outage = true;
$gateway = new Pabilo_PG_Gateway();
unset( $_POST['woocommerce_pabilo_gateway_user_bank_ids'] );
$gateway->process_admin_options();
check( $both === get_option( SETTINGS )['user_bank_ids'], 'Lookup failure preserves selection' );
$outage = false;
$admin = false;
$before = $calls;
$gateway = new Pabilo_PG_Gateway();
$blocks = new Pabilo_PG_Blocks_Integration();
$blocks->initialize();
check( $blocks->is_active() && $gateway->is_available() && $calls === $before, 'Blocks and classic need no storefront lookup' );
$order = new FixtureOrder();
check( LINK_URL === $gateway->process_payment( 7 )['redirect'], 'Redirect to Pabilo' );
$payload = $created[0];
check( array_column( $payload['methods'], 'user_bank_id' ) === $both && ! isset( $payload['user_bank_id'] ), 'Multi-account V2 wire format' );
check( 'VEF' === $payload['currency'] && 31.25 === $payload['amount'], 'Total and VES mapping' );
check( $both === $order->get_meta( '_pabilo_payment_link_bank_ids' ), 'Freeze destinations on order' );
$original = $link;
$link['methods'] = array_reverse( $link['methods'] );
check( LINK_URL === $gateway->process_payment( 7 )['redirect'] && 1 === count( $created ), 'Order-insensitive reuse' );
$order->total = '35.50';
$gateway->process_payment( 7 );
check( 1 === $patches && 35.50 === $link['amount'], 'Update amount once' );
$order->total = '31.25';
$outage = true;
check( 'failure' === $gateway->process_payment( 7 )['result'] && 1 === count( $created ), 'No duplicates on outage' );
$outage = false;
$options[ SETTINGS ]['user_bank_ids'] = array( FIRST_BANK );
$gateway = new Pabilo_PG_Gateway();
foreach ( array( 'verifying', 'manual_review' ) as $state ) {
    $link = array( 'id' => LINK_ID, 'status' => $state );
    check( LINK_URL === $gateway->process_payment( 7 )['redirect'] && 1 === count( $created ) && 1 === $patches, 'Reopen pending verification without another link' );
}
$hook = array( 'status' => 'paid', 'payment_link_id' => LINK_ID );
check( 503 === $gateway->process_webhook( 7, $hook ) && ! $order->is_paid(), 'Callback alone cannot confirm' );
$link = array_merge( $original, array( 'user_bank_id' => SECOND_BANK, 'status' => 'paid' ) );
foreach ( array( 'user_bank_id' => THIRD_BANK, 'user_id' => 'other', 'amount' => 1, 'currency' => 'USD' ) as $key => $wrong ) {
    $real = $link[ $key ];
    $link[ $key ] = $wrong;
    check( 503 === $gateway->process_webhook( 7, $hook ) && ! $order->is_paid(), "Reject mismatch $key" );
    $link[ $key ] = $real;
}
check( 200 === $gateway->process_webhook( 7, $hook ) && 1 === $order->completed, 'Second bank accepted after settings change' );
check( 200 === $gateway->process_webhook( 7, $hook ) && 1 === $order->completed, 'Duplicate callback ignored' );
$order = new FixtureOrder();
$order->meta = array( '_pabilo_payment_link_id' => LINK_ID, '_pabilo_payment_link_bank_id' => SECOND_BANK );
check( 200 === $gateway->process_webhook( 7, $hook ) && $order->is_paid(), 'Legacy order still confirmed' );
$order = new FixtureOrder();
$gateway->process_payment( 7 );
check( array( FIRST_BANK ) === array_column( $created[1]['methods'], 'user_bank_id' ), 'One account still uses V2' );
$admin = true;
$gateway = new Pabilo_PG_Gateway();
$_POST['woocommerce_pabilo_gateway_api_key'] = 'changed';
$_POST['woocommerce_pabilo_gateway_user_bank_ids'] = $both;
$gateway->process_admin_options();
check( empty( get_option( SETTINGS )['user_bank_ids'] ) && ! $gateway->is_available(), 'New key requires fresh selection' );
// Reproduce a new store with Binance as its only account and no DNI/phone flag.
$options[ SETTINGS ] = array( 'enabled' => 'yes' );
$banks = array( $banks[0] );
$gateway = new Pabilo_PG_Gateway();
check( ! $gateway->is_available(), 'Missing configuration hides the gateway' );
$_POST = array( 'woocommerce_pabilo_gateway_enabled' => '1', 'woocommerce_pabilo_gateway_api_key' => 'fixture' );
$gateway->process_admin_options();
check( array( FIRST_BANK ) === array_keys( $gateway->form_fields['user_bank_ids']['options'] ), 'Binance is visible after saving key' );
check( ! $gateway->is_available(), 'Wait for explicit choice' );
$_POST['woocommerce_pabilo_gateway_user_bank_ids'] = array( FIRST_BANK );
$gateway->process_admin_options();
check( $gateway->is_available() && array( FIRST_BANK ) === get_option( SETTINGS )['user_bank_ids'], 'Binance selected and persisted' );
unset( $_POST['woocommerce_pabilo_gateway_user_bank_ids'] );
$gateway->process_admin_options();
check( ! $gateway->is_available() && empty( get_option( SETTINGS )['user_bank_ids'] ), 'All options can be deselected' );
$admin = false;
$options[ SETTINGS ]['user_bank_ids'] = $both;
$gateway = new Pabilo_PG_Gateway();
$link['status'] = 'pending';
$before = count( $created );
$gateway->process_payment( 7 );
check( count( $created ) === $before + 1 && $both === $order->get_meta( '_pabilo_payment_link_bank_ids' ), 'Different selection replaces pending link' );
$link['status'] = 'failed';
$gateway->process_payment( 7 );
check( count( $created ) === $before + 1, 'Retryable reference failure retains link' );
$link['status'] = 'expired';
$gateway->process_payment( 7 );
check( count( $created ) === $before + 2, 'Expired link renewed' );
$link['status'] = 'paid';
$link['user_bank_id'] = SECOND_BANK;
check( 'success' === $gateway->process_payment( 7 )['result'] && 1 === $order->completed, 'Paid link recovered on retry' );
echo "OK ($checks checks)\n";
