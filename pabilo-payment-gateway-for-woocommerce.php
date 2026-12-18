<?php
/**
 * Plugin Name: Pabilo Payment Gateway for WooCommerce
 * Plugin URI: https://github.com/AndrusGerman/pabilo-payment-gateway-for-woocommerce
 * Description: Accept Pago Móvil and bank transfers from Venezuela (Banco de Venezuela, Mercantil, Banesco, Provincial) via Pabilo.
 * Version: 1.0.8
 * Author: Pabilo
 * Author URI: https://github.com/AndrusGerman
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pabilo-payment-gateway-for-woocommerce
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PABILOPG_VERSION', '1.0.8' );
define( 'PABILOPG_PLUGIN_FILE', __FILE__ );

add_action( 'plugins_loaded', 'pabilopg_gateway_init', 11 );


function pabilopg_gateway_init() {

	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	class Pabilo_PG_Gateway extends WC_Payment_Gateway {

        public $api_key = '';
        public $user_bank_id = '';
        private $bank_connection_error = '';


		public function __construct() {
			$this->id                 = 'pabilo_gateway';
			$this->icon               = 'https://pabilo.app/pabilo_favicon_light.png'; // URL of the icon that will be displayed on checkout page near your gateway name
			$this->has_fields         = false;
			$this->method_title       = __( 'Pasarela de Pago Pabilo', 'pabilo-payment-gateway-for-woocommerce' );
			$this->method_description = __( 'Acepta pagos vía Pago Móvil y Transferencia Bancaria (Banco de Venezuela, Mercantil, Banesco, Provincial) de forma segura con Pabilo.', 'pabilo-payment-gateway-for-woocommerce' );

			// Load the settings.
			$this->init_form_fields();
			$this->init_settings();

			// Define user set variables
			$this->title        = $this->get_option( 'title' );
			$this->description  = $this->get_option( 'description' );
			$this->enabled      = $this->get_option( 'enabled' ); // Explicitly load enabled status
			$this->api_key      = trim( (string) $this->get_option( 'api_key' ) );
			$this->user_bank_id = trim( (string) $this->get_option( 'user_bank_id' ) );

			// Actions
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
			add_action( 'woocommerce_api_pabilo_pg_gateway', array( $this, 'webhook_handler' ) );
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_pabilo_payment_link_in_admin' ), 10, 1 );
		}

		/**
		 * Check if the gateway is available for use.
		 *
		 * @return bool
		 */
        public function is_available() {
            return '' !== $this->api_key && '' !== $this->user_bank_id && parent::is_available();
        }

        public function validate_api_key_field( $key, $value ) {
            return trim( (string) $value );
        }

        public function validate_user_bank_id_field( $key, $value ) {
            return sanitize_text_field( trim( (string) $value ) );
        }

        public function admin_options() {
            $messages = array();
            if ( ! is_readable( plugin_dir_path( PABILOPG_PLUGIN_FILE ) . 'assets/js/pabilo-blocks.js' ) ) {
                $messages[] = __( 'Falta el JavaScript del checkout. Reinstala el ZIP completo del plugin, incluida la carpeta assets/js.', 'pabilo-payment-gateway-for-woocommerce' );
            }
            if ( 'yes' !== $this->enabled ) {
                $messages[] = __( 'El método está desactivado.', 'pabilo-payment-gateway-for-woocommerce' );
            } elseif ( '' === $this->api_key ) {
                $messages[] = __( 'Guarda primero tu API Key. Después selecciona la cuenta bancaria y vuelve a guardar para mostrar Pabilo en el checkout.', 'pabilo-payment-gateway-for-woocommerce' );
            } elseif ( '' === $this->user_bank_id ) {
                $messages[] = __( 'Selecciona una cuenta bancaria habilitada para enlaces de pago y guarda los cambios. Sin ella, Pabilo no aparece en el checkout.', 'pabilo-payment-gateway-for-woocommerce' );
            }
            if ( '' !== $this->bank_connection_error ) {
                $messages[] = $this->bank_connection_error;
            }
            foreach ( $messages as $message ) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html( $message ) . '</p></div>';
            }
            $this->render_access_diagnostic_result();
            parent::admin_options();
            if ( current_user_can( 'manage_woocommerce' ) ) {
                echo '<h3>' . esc_html( __( 'Diagnóstico de acceso', 'pabilo-payment-gateway-for-woocommerce' ) ) . '</h3>';
                echo '<p><button type="submit" class="button" form="pabilopg-access-check-form">' . esc_html( __( 'Comprobar acceso de Pabilo', 'pabilo-payment-gateway-for-woocommerce' ) ) . '</button></p>';
                echo '<p class="description">' . esc_html( __( 'Comprueba la clave guardada sin generar un enlace de pago ni modificar los ajustes.', 'pabilo-payment-gateway-for-woocommerce' ) ) . '</p>';
                add_action( 'admin_footer', array( $this, 'render_access_diagnostic_form' ) );
            }
        }

        /** A separate form avoids nesting forms or submitting an unsaved API key. */
        public function render_access_diagnostic_form() {
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                return;
            }
            echo '<form id="pabilopg-access-check-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="pabilopg_check_access" />';
            wp_nonce_field( 'pabilopg_check_access', '_pabilopg_access_nonce' );
            echo '</form>';
        }

        private function render_access_diagnostic_result() {
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                return;
            }
            $result = get_transient( 'pabilopg_access_check_' . get_current_user_id() );
            if ( ! is_array( $result ) || ! isset( $result['me_http'], $result['probe_http'], $result['message'] ) ) {
                return;
            }
            $client_label = isset( $result['is_client'] ) && is_bool( $result['is_client'] )
                ? ( $result['is_client'] ? 'Sí (CLIENTE)' : 'No' ) : 'No determinado';
            echo '<div class="notice notice-info inline"><p><strong>' . esc_html( __( 'Última comprobación manual de Pabilo', 'pabilo-payment-gateway-for-woocommerce' ) ) . '</strong></p>';
            echo '<p>' . esc_html( sprintf( 'Usuario: HTTP %d. Crear enlace: HTTP %d. Perfil CLIENTE: %s.', absint( $result['me_http'] ), absint( $result['probe_http'] ), $client_label ) ) . '</p>';
            echo '<p>' . esc_html( $result['message'] ) . '</p></div>';
        }

        /**
         * Explicit admin-only probe. The empty POST has no bank ID, so the create
         * handler must reject it before creating an invoice or a payment link.
         * Only status codes, a client flag and constant messages leave this method.
         */
        public function check_api_access() {
            $result = array( 'me_http' => 0, 'probe_http' => 0, 'is_client' => null, 'result' => 'MISSING_KEY', 'message' => 'Guarda una API Key antes de comprobar el acceso.' );
            if ( '' === $this->api_key ) {
                return $result;
            }
            $request = array( 'headers' => array( 'appkey' => $this->api_key, 'Accept' => 'application/json' ), 'timeout' => 10, 'redirection' => 0 );
            $me_response = wp_remote_get( 'https://api.pabilo.app/me', $request );
            if ( ! is_wp_error( $me_response ) ) {
                $result['me_http'] = absint( wp_remote_retrieve_response_code( $me_response ) );
                $me = json_decode( wp_remote_retrieve_body( $me_response ), true );
                if ( $result['me_http'] >= 200 && $result['me_http'] < 300 && is_array( $me ) ) {
                    if ( ! empty( $me['client'] ) && is_array( $me['client'] ) ) {
                        $result['is_client'] = true;
                    } elseif ( isset( $me['user']['id'] ) ) {
                        $result['is_client'] = false;
                    }
                }
            }
            if ( 401 === $result['me_http'] ) {
                $result['result'] = 'AUTHENTICATION_FAILED';
                $result['message'] = 'Pabilo rechazó la autenticación de la clave guardada. No se ejecutó la prueba de creación.';
                return $result;
            }
            $request['headers']['Content-Type'] = 'application/json';
            $request['body'] = '{}';
            $probe = wp_remote_post( 'https://api.pabilo.app/v1/paymentlink', $request );
            if ( is_wp_error( $probe ) ) {
                $result['result'] = 'CONNECTION_ERROR';
                $result['message'] = 'No se pudo completar la prueba de acceso a Pabilo. Revisa la conexión del servidor.';
                return $result;
            }
            $result['probe_http'] = absint( wp_remote_retrieve_response_code( $probe ) );
            $data = json_decode( wp_remote_retrieve_body( $probe ), true );
            $message = is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) ? wp_strip_all_tags( $data['message'] ) : '';
            if ( ! is_array( $data ) ) {
                $result['result'] = 'NON_JSON_RESPONSE';
                $result['message'] = 'La ruta devolvió una respuesta no JSON. No se pudo identificar el motivo del rechazo ni confirmar el acceso.';
            } elseif ( 400 === $result['probe_http'] && false !== stripos( $message, 'invalid user_bank_id' ) ) {
                $result['result'] = 'CREATE_ROUTE_REACHED';
                $result['message'] = 'La ruta recibió la prueba y rechazó la ausencia de cuenta bancaria, como se esperaba. No se creó ningún enlace. Esta prueba no valida la cuenta ni sus permisos y no garantiza que un cobro real pueda crearse.';
            } elseif ( 403 === $result['probe_http'] && false !== stripos( $message, 'Se requiere permiso de escritura de enlaces de pago para esta clave' ) ) {
                $result['result'] = 'PAYMENT_LINK_WRITE_REQUIRED';
                $result['message'] = 'Pabilo respondió: Se requiere permiso de escritura de enlaces de pago para esta clave. La integración no tiene autorización para crear enlaces.';
            } elseif ( 403 === $result['probe_http'] && false !== stripos( $message, 'Esta clave requiere una ruta limitada a sus cuentas bancarias' ) ) {
                $result['result'] = 'BANK_SCOPED_KEY';
                $result['message'] = 'Pabilo respondió: Esta clave requiere una ruta limitada a sus cuentas bancarias. La clave no puede crear enlaces en esta ruta.';
            } elseif ( 403 === $result['probe_http'] && false !== stripos( $message, 'resource unavailable to client' ) ) {
                $result['result'] = 'CLIENT_SCOPED_KEY';
                $result['message'] = 'Pabilo respondió: resource unavailable to client. El acceso de cliente no permite crear enlaces en esta ruta.';
            } elseif ( in_array( $result['probe_http'], array( 401, 403 ), true ) ) {
                $result['result'] = 'ACCESS_DENIED';
                $result['message'] = 'Pabilo rechazó el acceso de la clave a la creación de enlaces. Revisa el tipo de integración y sus restricciones.';
            } else {
                $result['result'] = 'UNEXPECTED_RESPONSE';
                $result['message'] = 'La respuesta de Pabilo no permitió confirmar el acceso. No se envió una cuenta bancaria ni se intentó generar un cobro.';
            }
            return $result;
        }

		/**
		 * Initialize Gateway Settings Form Fields
		 */
		public function init_form_fields() {
			$this->form_fields = array(
				'enabled' => array(
					'title'   => __( 'Activar/Desactivar', 'pabilo-payment-gateway-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Activar Pago con Pabilo', 'pabilo-payment-gateway-for-woocommerce' ),
					'default' => 'yes'
				),
				'title' => array(
					'title'       => __( 'Título', 'pabilo-payment-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Este título es el que el usuario ve durante el pago.', 'pabilo-payment-gateway-for-woocommerce' ),
					'default'     => __( 'Pago Móvil / Transferencia (Pabilo)', 'pabilo-payment-gateway-for-woocommerce' ),
					'desc_tip'    => true,
				),
				'description' => array(
					'title'       => __( 'Descripción', 'pabilo-payment-gateway-for-woocommerce' ),
					'type'        => 'textarea',
					'description' => __( 'Descripción del método de pago que el cliente verá en el checkout.', 'pabilo-payment-gateway-for-woocommerce' ),
					'default'     => __( 'Realiza tu pago de forma segura con Pago Móvil o Transferencia Bancaria.', 'pabilo-payment-gateway-for-woocommerce' ),
					'desc_tip'    => true,
				),
				'api_key' => array(
					'title'       => __( 'API Key', 'pabilo-payment-gateway-for-woocommerce' ),
					'type'        => 'password',
					'description' => __( 'Ingresa tu API Key de Pabilo. Se conectará automáticamente para obtener tu usuario.', 'pabilo-payment-gateway-for-woocommerce' ),
					'desc_tip'    => true,
				),
				'user_bank_id' => array(
					'title'       => __( 'Cuenta Bancaria', 'pabilo-payment-gateway-for-woocommerce' ),
					'type'        => 'select',
					'description' => __( 'Selecciona la cuenta bancaria para recibir los pagos.', 'pabilo-payment-gateway-for-woocommerce' ),
					'options'     => $this->get_bank_accounts_and_user_info(),
					'default'     => '',
					'desc_tip'    => true,
				),
			);
		}

		/**
		 * Fetch user info and bank accounts from Pabilo API
		 */
        private function get_bank_accounts_and_user_info() {
            $options = array( '' => __( 'Selecciona una cuenta bancaria', 'pabilo-payment-gateway-for-woocommerce' ) );
            $settings = get_option( 'woocommerce_pabilo_gateway_settings', array() );
            $api_key = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
            $saved_bank = isset( $settings['user_bank_id'] ) ? trim( (string) $settings['user_bank_id'] ) : '';
            if ( '' !== $saved_bank ) {
                $options[ $saved_bank ] = __( 'Cuenta bancaria guardada', 'pabilo-payment-gateway-for-woocommerce' );
            }
            if ( '' === $api_key ) {
                $options[''] = __( 'Guarda tu API Key primero', 'pabilo-payment-gateway-for-woocommerce' );
                return $options;
            }

            // Do not perform remote account lookups on storefront, AJAX or unrelated admin pages.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selecting which settings to display.
            $section = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';
            if ( ! is_admin() || 'pabilo_gateway' !== $section || ! current_user_can( 'manage_woocommerce' ) ) {
                return $options;
            }

            $request = array( 'headers' => array( 'appkey' => $api_key ), 'timeout' => 15 );
            $response_me = wp_remote_get( 'https://api.pabilo.app/me', $request );
            if ( is_wp_error( $response_me ) || 200 !== wp_remote_retrieve_response_code( $response_me ) ) {
                $this->bank_connection_error = __( 'No se pudo validar la API Key de Pabilo. Revisa la clave y la conexión del servidor. La cuenta guardada se conserva.', 'pabilo-payment-gateway-for-woocommerce' );
                return $options;
            }
            $me = json_decode( wp_remote_retrieve_body( $response_me ), true );
            if ( empty( $me['user']['id'] ) ) {
                $this->bank_connection_error = __( 'Pabilo devolvió una respuesta de usuario inválida. No se pudo verificar la conexión.', 'pabilo-payment-gateway-for-woocommerce' );
                return $options;
            }
            update_option( 'pabilopg_admin_user_id', sanitize_text_field( $me['user']['id'] ) );

            $response = wp_remote_get( 'https://api.pabilo.app/me/usersbank', $request );
            if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
                $this->bank_connection_error = __( 'No se pudieron obtener las cuentas de Pabilo. La cuenta guardada se conserva; revisa los permisos de la API Key y vuelve a intentar.', 'pabilo-payment-gateway-for-woocommerce' );
                return $options;
            }
            $data = json_decode( wp_remote_retrieve_body( $response ), true );
            $banks = isset( $data['user_banks'] ) && is_array( $data['user_banks'] ) ? $data['user_banks'] : ( isset( $data[0] ) ? $data : null );
            if ( null === $banks ) {
                $this->bank_connection_error = __( 'Pabilo devolvió una lista de cuentas inválida. La cuenta guardada se conserva.', 'pabilo-payment-gateway-for-woocommerce' );
                return $options;
            }
            $options = array( '' => __( 'Selecciona una cuenta bancaria', 'pabilo-payment-gateway-for-woocommerce' ) );
            foreach ( $banks as $account ) {
                if ( ! is_array( $account ) || empty( $account['id'] ) || empty( $account['payment_link'] ) || ! empty( $account['to_trash'] ) || ! empty( $account['is_disabled'] ) ) {
                    continue;
                }
                $label = ! empty( $account['description'] ) ? (string) $account['description'] : __( 'Cuenta bancaria', 'pabilo-payment-gateway-for-woocommerce' );
                if ( ! empty( $account['provider'] ) ) {
                    $providers = array( 'VE_BAN' => 'Banco de Venezuela', 'VE_MER' => 'Mercantil', 'MERCANTIL_EMP_TEST_V1' => 'Mercantil' );
                    $label .= ' - ' . ( isset( $providers[ $account['provider'] ] ) ? $providers[ $account['provider'] ] : $account['provider'] );
                }
                if ( ! empty( $account['default_bank_account']['account_number'] ) ) {
                    $label .= ' (... ' . substr( (string) $account['default_bank_account']['account_number'], -4 ) . ')';
                }
                $options[ sanitize_text_field( $account['id'] ) ] = $label;
            }
            if ( 1 === count( $options ) ) {
                $options[''] = __( 'No hay cuentas habilitadas para enlaces de pago', 'pabilo-payment-gateway-for-woocommerce' );
                $this->bank_connection_error = __( 'Habilita los enlaces de pago de tu cuenta bancaria en Pabilo y vuelve a cargar esta configuración.', 'pabilo-payment-gateway-for-woocommerce' );
            }
            return $options;
        }

        /**
         * Keep failed payment creation diagnosable without logging raw API bodies or credentials.
         * Notes are private; shoppers receive an actionable message without merchant details.
         */
        private function report_payment_link_failure( $order, $http_code, $data = null, $transport_error = null ) {
            $http_code = absint( $http_code );
            $api_code = 'INVALID_RESPONSE';
            $safe_message = 'Pabilo no devolvió una respuesta JSON válida.';
            if ( is_wp_error( $transport_error ) ) {
                $api_code = 'WP_HTTP_ERROR';
                $transport_message = $transport_error->get_error_message();
                $safe_message = false !== stripos( $transport_message, 'timed out' ) || false !== stripos( $transport_message, 'cURL error 28' )
                    ? 'Se agotó el tiempo de espera al conectar con Pabilo.'
                    : 'No se pudo establecer la conexión del servidor con Pabilo.';
            } elseif ( is_array( $data ) ) {
                $allowed_codes = array( 'BAD_REQUEST', 'UNAUTHORIZED', 'FORBIDDEN', 'NOT_FOUND', 'CONFLICT', 'UNPROCESSABLE_ENTITY', 'TOO_MANY_REQUESTS', 'INTERNAL_SERVER_ERROR', 'SERVICE_UNAVAILABLE', 'GATEWAY_TIMEOUT' );
                $reported_code = isset( $data['error'] ) && is_string( $data['error'] ) ? strtoupper( $data['error'] ) : '';
                $api_code = in_array( $reported_code, $allowed_codes, true ) ? $reported_code : 'API_ERROR';
                $safe_message = 'Pabilo rechazó la solicitud; revisa la configuración y el acceso de la integración.';
                // Only known domain messages are retained. Free-form responses may contain personal data.
                $known_messages = array(
                    'Se requiere permiso de escritura de enlaces de pago para esta clave',
                    'Esta clave requiere una ruta limitada a sus cuentas bancarias',
                    'resource unavailable to client',
                    'invalid api key',
                    'inactive api key',
                    'api key disabled',
                    'invalid user_bank_id',
                    'webhook or notification by whastapp is required',
                    'invalid payment link type',
                    'invalid payment link origin',
                    'invalid currency, supported: VEF, USD, EUR, USDT',
                    'error fetching user bank',
                    'error creating payment link',
                    'unauthorized',
                );
                $reported_message = isset( $data['message'] ) && is_string( $data['message'] ) ? wp_strip_all_tags( $data['message'] ) : '';
                foreach ( $known_messages as $known_message ) {
                    if ( false !== stripos( $reported_message, $known_message ) ) {
                        $safe_message = $known_message;
                        break;
                    }
                }
                if ( $http_code >= 200 && $http_code < 300 && empty( $data['error'] ) ) {
                    $api_code = 'INVALID_PAYMENT_LINK';
                    $safe_message = 'Pabilo devolvió JSON sin un enlace de pago válido.';
                }
            }
            $diagnostic = sprintf( 'Pabilo: no se pudo crear el enlace. HTTP %d. Código %s. %s', $http_code, $api_code, $safe_message );
            $order->add_order_note( $diagnostic, false );
            wc_get_logger()->error( $diagnostic, array( 'source' => 'pabilo-gateway', 'order_id' => $order->get_id(), 'http_code' => $http_code, 'api_error_code' => $api_code ) );
            if ( in_array( $http_code, array( 401, 403 ), true ) || in_array( $api_code, array( 'UNAUTHORIZED', 'FORBIDDEN' ), true ) ) {
                $customer_message = __( 'Pabilo no autorizó la creación del enlace de pago. Contacta con la tienda para que revise el acceso de su integración.', 'pabilo-payment-gateway-for-woocommerce' );
            } elseif ( is_wp_error( $transport_error ) || 429 === $http_code || $http_code >= 500 ) {
                $customer_message = __( 'El servicio de pago no está disponible temporalmente. Vuelve a intentar en unos minutos.', 'pabilo-payment-gateway-for-woocommerce' );
            } else {
                $customer_message = __( 'No se pudo preparar el pago. Contacta con la tienda para que revise la configuración de Pabilo.', 'pabilo-payment-gateway-for-woocommerce' );
            }
            wc_add_notice( $customer_message, 'error' );
        }

        private function get_api_currency( $currency ) {
            $currency = strtoupper( (string) $currency );
            if ( 'VES' === $currency ) {
                $currency = 'VEF';
            }
            return in_array( $currency, array( 'USD', 'VEF', 'EUR', 'USDT' ), true ) ? $currency : '';
        }

		/**
		 * Process the payment and return the result
		 */
		public function process_payment( $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order || ! $order->needs_payment() ) {
                wc_add_notice( __( 'Este pedido no está disponible para recibir un pago.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
                return array( 'result' => 'failure' );
            }
            $currency = $this->get_api_currency( $order->get_currency() );
            if ( '' === $currency ) {
                wc_add_notice( __( 'La moneda del pedido no está admitida por Pabilo.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
                return array( 'result' => 'failure' );
            }

            $api_key      = trim( (string) $this->get_option( 'api_key' ) );
			$user_bank_id = trim( (string) $this->get_option( 'user_bank_id' ) );

			if ( empty( $api_key ) || empty( $user_bank_id ) ) {
				wc_add_notice( __( 'Error de pago: Falta configuración.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
				return array(
					'result' => 'failure',
				);
			}

			// Reuse existing payment link if order already has one (e.g. user went back and clicked Pay again)
			$stored_url     = $order->get_meta( '_pabilo_payment_url' );
			$stored_id      = $order->get_meta( '_pabilo_payment_link_id' );
			$current_amount = floatval( $order->get_total() );
			$order_status   = $order->get_status();
			/* translators: %s: order number */
			$description    = sprintf( __( 'Orden #%s', 'pabilo-payment-gateway-for-woocommerce' ), $order->get_order_number() );

            if ( ! empty( $stored_url ) && ! empty( $stored_id ) && in_array( $order_status, array( 'pending', 'on-hold', 'failed' ), true ) ) {
                $existing = $this->get_payment_link_info( $stored_id, $api_key );
                if ( ! $existing || (string) $existing['id'] !== (string) $stored_id ) {
                    wc_add_notice( __( 'No se pudo consultar el enlace de pago existente. Vuelve a intentar.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
                    return array( 'result' => 'failure' );
                }
                if ( 'paid' === $existing['status'] ) {
                    if ( ! $this->payment_link_matches_order( $existing, $order ) ) {
                        wc_add_notice( __( 'El pago recibido no coincide con el pedido. Contacta con la tienda.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
                        return array( 'result' => 'failure' );
                    }
                    $order->payment_complete( $stored_id );
                    return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
                }
                // The API cannot change a link's bank or currency via PATCH.
                $same_destination = isset( $existing['user_bank_id'], $existing['currency'] )
                    && (string) $existing['user_bank_id'] === $user_bank_id
                    && $this->get_api_currency( $existing['currency'] ) === $currency;
                if ( $same_destination && in_array( $existing['status'], array( 'pending', 'active' ), true ) ) {
                    $amount_unchanged = isset( $existing['amount'] ) && is_numeric( $existing['amount'] )
                        && abs( (float) $existing['amount'] - $current_amount ) < 0.00001;
                    if ( ! $amount_unchanged && ! $this->patch_payment_link( $stored_id, $current_amount, $description, $api_key ) ) {
                        wc_add_notice( __( 'No se pudo actualizar el enlace de pago. Vuelve a intentar.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
                        return array( 'result' => 'failure' );
                    }
                    $order->update_meta_data( '_pabilo_payment_link_amount', $current_amount );
                    $order->update_meta_data( '_pabilo_payment_link_currency', $currency );
                    $order->update_meta_data( '_pabilo_payment_link_bank_id', $user_bank_id );
                    if ( ! empty( $existing['user_id'] ) ) {
                        $order->update_meta_data( '_pabilo_payment_link_user_id', (string) $existing['user_id'] );
                    }
                    $order->save();
                    return array( 'result' => 'success', 'redirect' => $stored_url );
                }
                // Expired links and links for another bank/currency cannot be reused.
            }

			// Prepare payload - format must match Pabilo API expectations
			$amount  = $current_amount;
			$payload = array(
				'name'                     => '',
				'amount'                   => $amount,
				'currency'                 => $currency,
                'is_usd'                   => 'USD' === $currency, // Compatibility with older Pabilo APIs.
                'payment_link_origin'      => 'api',
				'description'              => $description,
				'notification_by_whastapp' => false,
				'webhook_url'              => add_query_arg( 'order_id', $order_id, WC()->api_request_url( 'Pabilo_PG_Gateway' ) ),
				'user_bank_id'             => $user_bank_id,
				'redirect_url'             => $this->get_return_url( $order ),
			);

			$response = wp_remote_post( 'https://api.pabilo.app/v1/paymentlink', array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'appkey'       => $api_key,
				),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 45,
			) );

            if ( is_wp_error( $response ) ) {
                $this->report_payment_link_failure( $order, 0, null, $response );
                return array( 'result' => 'failure' );
            }

            $body = wp_remote_retrieve_body( $response );
            $data = json_decode( $body, true );
            $response_code = wp_remote_retrieve_response_code( $response );
            if ( $response_code < 200 || $response_code >= 300 || ! is_array( $data ) || ! empty( $data['error'] ) ) {
                $this->report_payment_link_failure( $order, $response_code, $data );
                return array( 'result' => 'failure' );
            }

			// Debug API Response (only when WC logging is enabled)
			$logger = wc_get_logger();
			$logger->debug( 'Pabilo payment link response HTTP ' . $response_code, array( 'source' => 'pabilo-gateway' ) );


			// API returns: { "message": "...", "paymentlink": { "url": "https://pabilo.app/pay/..." } }
			$payment_url = '';
			if ( isset( $data['paymentlink']['url'] ) ) {
				$payment_url = $data['paymentlink']['url'];
			} elseif ( isset( $data['url'] ) ) {
				$payment_url = $data['url'];
			} elseif ( isset( $data['payment_link']['url'] ) ) {
				$payment_url = $data['payment_link']['url'];
			} elseif ( isset( $data['payment_link'] ) && is_string( $data['payment_link'] ) ) {
				$payment_url = $data['payment_link'];
			} elseif ( isset( $data['link'] ) ) {
				$payment_url = $data['link'];
			}

			if ( ! empty( $payment_url ) && is_string( $payment_url ) && 'https' === wp_parse_url( $payment_url, PHP_URL_SCHEME ) && 'pabilo.app' === wp_parse_url( $payment_url, PHP_URL_HOST ) ) {
                // Security: Store Payment Link ID (if available) to verify webhook later
                $link_id = '';
                if ( isset( $data['paymentlink']['id'] ) ) {
                    $link_id = $data['paymentlink']['id'];
                } elseif ( isset( $data['id'] ) ) {
                    $link_id = $data['id'];
                } elseif ( isset( $data['payment_link']['id'] ) ) {
                    $link_id = $data['payment_link']['id'];
                } elseif ( isset( $data['uuid'] ) ) {
                     $link_id = $data['uuid'];
                }
                
                if ( empty( $link_id ) ) {
                    wc_add_notice( __( 'Pabilo no devolvió el identificador del enlace de pago.', 'pabilo-payment-gateway-for-woocommerce' ), 'error' );
                    return array( 'result' => 'failure' );
                }
                if ( ! empty( $link_id ) ) {
                    $order->update_meta_data( '_pabilo_payment_link_id', $link_id );
                    $order->update_meta_data( '_pabilo_payment_url', $payment_url );
                    $order->update_meta_data( '_pabilo_payment_link_amount', $amount );
                    $order->update_meta_data( '_pabilo_payment_link_currency', $currency );
                    $order->update_meta_data( '_pabilo_payment_link_bank_id', $user_bank_id );
                    $link_user_id = isset( $data['paymentlink']['user_id'] ) ? $data['paymentlink']['user_id'] : get_option( 'pabilopg_admin_user_id', '' );
                    if ( ! empty( $link_user_id ) ) {
                        $order->update_meta_data( '_pabilo_payment_link_user_id', (string) $link_user_id );
                    }
                    $order->save();
                }

				return array(
					'result'   => 'success',
					'redirect' => $payment_url,
				);
			}

            // Do not persist a raw response body: it may contain merchant or customer data.
            $this->report_payment_link_failure( $order, $response_code, $data );
			return array(
				'result' => 'failure',
			);
		}

		/**
		 * Update an existing payment link via PATCH (amount and/or description).
		 *
		 * @param string $payment_link_id The Pabilo payment link ID.
		 * @param float  $amount          New amount.
		 * @param string $description     New description (e.g. "Orden #123").
		 * @param string $api_key         The Pabilo API key.
		 * @return bool True if PATCH succeeded.
		 */
		private function patch_payment_link( $payment_link_id, $amount, $description, $api_key ) {
			if ( empty( $payment_link_id ) || empty( $api_key ) ) {
				return false;
			}
			$payload = array(
				'amount'      => floatval( $amount ),
				'description' => $description,
			);
			$response = wp_remote_request(
				'https://api.pabilo.app/paymentlink/' . rawurlencode( $payment_link_id ) . '/patch',
				array(
					'method'  => 'PATCH',
					'headers' => array(
						'Content-Type' => 'application/json',
						'appkey'      => $api_key,
					),
					'body'    => wp_json_encode( $payload ),
					'timeout' => 15,
				)
			);
			if ( is_wp_error( $response ) ) {
				return false;
			}
			$code = wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			$data = json_decode( $body, true );
			$link = isset( $data['payment_link'] ) ? $data['payment_link'] : ( isset( $data['paymentlink'] ) ? $data['paymentlink'] : null );
            if ( $code >= 200 && $code < 300 && is_array( $data ) && empty( $data['error'] )
                && is_array( $link ) && isset( $link['id'], $link['amount'] )
                && (string) $link['id'] === (string) $payment_link_id && is_numeric( $link['amount'] )
                && abs( (float) $link['amount'] - (float) $amount ) < 0.00001 ) {
				return true;
			}
			$logger = wc_get_logger();
			$logger->debug( 'Pabilo PATCH response could not confirm the amount. HTTP ' . $code, array( 'source' => 'pabilo-gateway' ) );
			return false;
		}

        /** Read authoritative status from Pabilo; never trust webhook fields alone. */
        private function get_payment_link_info( $payment_link_id, $api_key ) {
            if ( '' === (string) $payment_link_id || '' === (string) $api_key ) {
                return null;
            }
            $response = wp_remote_get(
                'https://api.pabilo.app/paymentlink/' . rawurlencode( $payment_link_id ) . '/info',
                array( 'headers' => array( 'appkey' => $api_key ), 'timeout' => 15 )
            );
            if ( is_wp_error( $response ) ) {
                return null;
            }
            $code = wp_remote_retrieve_response_code( $response );
            $data = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
                return null;
            }
            $link = isset( $data['data']['payment_link'] ) ? $data['data']['payment_link'] : null;
            if ( ! is_array( $link ) || ! isset( $link['id'], $link['status'] ) ) {
                return null;
            }
            return $link;
        }

        private function payment_link_matches_order( $link, $order ) {
            $bank = (string) $order->get_meta( '_pabilo_payment_link_bank_id' );
            if ( '' === $bank ) {
                $bank = $this->user_bank_id;
            }
            $owner = (string) $order->get_meta( '_pabilo_payment_link_user_id' );
            if ( '' === $owner ) {
                $owner = (string) get_option( 'pabilopg_admin_user_id', '' );
            }
            return isset( $link['id'], $link['user_bank_id'], $link['currency'], $link['amount'] )
                && (string) $link['id'] === (string) $order->get_meta( '_pabilo_payment_link_id' )
                && '' !== $bank && (string) $link['user_bank_id'] === $bank
                && ( '' === $owner || ( isset( $link['user_id'] ) && (string) $link['user_id'] === $owner ) )
                && $this->get_api_currency( $link['currency'] ) === $this->get_api_currency( $order->get_currency() )
                && '' !== $this->get_api_currency( $order->get_currency() )
                && is_numeric( $link['amount'] ) && abs( (float) $link['amount'] - (float) $order->get_total() ) < 0.00001;
        }

        public function webhook_handler() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External callback; authenticated through the Pabilo API.
            $order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
            $data = json_decode( file_get_contents( 'php://input' ), true );
            status_header( $this->process_webhook( $order_id, $data ) );
            exit;
        }

        /** Validate callbacks separately so they can be regression-tested without HTTP side effects. */
        public function process_webhook( $order_id, $data ) {
            if ( ! $order_id || ! is_array( $data ) ) {
                return 400;
            }
            $order = wc_get_order( $order_id );
            if ( ! $order || $order->get_payment_method() !== $this->id ) {
                return 404;
            }
            if ( ! isset( $data['status'], $data['payment_link_id'] ) || ! is_string( $data['status'] ) || ! is_string( $data['payment_link_id'] ) ) {
                return 400;
            }
            $status = strtolower( $data['status'] );
            $link_id = sanitize_text_field( $data['payment_link_id'] );
            $stored_id = (string) $order->get_meta( '_pabilo_payment_link_id' );
            if ( '' === $stored_id || '' === $link_id || ! hash_equals( $stored_id, $link_id ) ) {
                return 400;
            }
            if ( ! in_array( $status, array( 'paid', 'pending', 'failed', 'canceled', 'expired', 'stopped' ), true ) ) {
                return 200;
            }
            // Late or repeated callbacks must not downgrade paid, cancelled or refunded orders.
            if ( $order->is_paid() || $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
                return 200;
            }
            $link = $this->get_payment_link_info( $link_id, $this->api_key );
            if ( ! $link || $status !== $link['status'] || ! $this->payment_link_matches_order( $link, $order ) ) {
                return 503;
            }
            if ( 'paid' === $status ) {
                $order->payment_complete( $link_id );
                $order->add_order_note( __( 'Pago Pabilo verificado mediante la API.', 'pabilo-payment-gateway-for-woocommerce' ) );
            } elseif ( 'pending' === $status ) {
                if ( ! $order->has_status( 'pending' ) ) {
                    $order->update_status( 'pending', __( 'Pago Pabilo pendiente de confirmación.', 'pabilo-payment-gateway-for-woocommerce' ) );
                }
            } elseif ( ! $order->has_status( 'failed' ) ) {
                /* translators: %s: payment status. */
                $order->update_status( 'failed', sprintf( __( 'Pago Pabilo no exitoso. Estado: %s', 'pabilo-payment-gateway-for-woocommerce' ), $status ) );
            }
            return 200;
        }

		/**
		 * Display Pabilo payment link ID and URL in admin order view (after billing address).
		 *
		 * @param WC_Order $order Order object.
		 */
		public function display_pabilo_payment_link_in_admin( $order ) {
			if ( ! $order || ! ( $order instanceof WC_Order ) ) {
				return;
			}
			if ( $order->get_payment_method() !== $this->id ) {
				return;
			}
			$link_id = $order->get_meta( '_pabilo_payment_link_id' );
			$url     = $order->get_meta( '_pabilo_payment_url' );
			if ( empty( $link_id ) && empty( $url ) ) {
				return;
			}
			?>
			<div class="pabilo-payment-link-admin" style="margin-top: 12px;">
				<?php if ( ! empty( $link_id ) ) : ?>
				<p class="form-field form-field-wide">
					<strong><?php esc_html_e( 'Id de enlace de pago de Pabilo', 'pabilo-payment-gateway-for-woocommerce' ); ?></strong><br>
					<?php echo esc_html( $link_id ); ?>
				</p>
				<?php endif; ?>
				<?php if ( ! empty( $url ) ) : ?>
				<p class="form-field form-field-wide">
					<strong><?php esc_html_e( 'Enlace de pago Pabilo', 'pabilo-payment-gateway-for-woocommerce' ); ?></strong><br>
					<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $url ); ?></a>
				</p>
				<?php endif; ?>
			</div>
			<?php
		}
	}
}

/** Run access diagnostics only after WordPress validates the administrator's POST. */
add_action( 'admin_post_pabilopg_check_access', 'pabilopg_handle_access_diagnostic' );

function pabilopg_handle_access_diagnostic() {
    if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
        wp_die( 'La comprobación de acceso requiere POST.', 'Pabilo', array( 'response' => 405 ) );
    }
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( 'No tienes permiso para comprobar esta integración.', 'Pabilo', array( 'response' => 403 ) );
    }
    check_admin_referer( 'pabilopg_check_access', '_pabilopg_access_nonce' );
    if ( ! class_exists( 'Pabilo_PG_Gateway' ) ) {
        wp_die( 'La pasarela de Pabilo no está disponible.', 'Pabilo', array( 'response' => 503 ) );
    }
    $gateway = new Pabilo_PG_Gateway();
    $result = $gateway->check_api_access();
    set_transient( 'pabilopg_access_check_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
    wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=pabilo_gateway' ) );
    exit;
}

add_filter( 'woocommerce_payment_gateways', 'pabilopg_add_gateway' );

function pabilopg_add_gateway( $methods ) {
	$methods[] = 'Pabilo_PG_Gateway';
	return $methods;
}

/**
 * Add support for WooCommerce Blocks Checkout
 */
add_action( 'woocommerce_blocks_loaded', 'pabilopg_gateway_block_support' );

function pabilopg_gateway_block_support() {
	if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	// Include the Blocks integration class
	$blocks_file = plugin_dir_path( __FILE__ ) . 'includes/class-pabilopg-blocks-integration.php';
	
	if ( ! file_exists( $blocks_file ) ) {
		return;
	}
	
	require_once $blocks_file;

	// Register the payment method with Blocks
	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
			$payment_method_registry->register( new Pabilo_PG_Blocks_Integration() );
		}
	);
}
