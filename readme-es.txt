=== Pasarela de Pago Pabilo for WooCommerce ===
Contributors: Pabilo
Donate link: https://pabilo.app
Tags: woocommerce, payment gateway, venezuela, banco de venezuela, mercantil, banesco, provincial, bolivares, pago movil, transferencia
Requires at least: 5.0
Tested up to: 7.0
Stable tag: 1.0.8
Requires PHP: 7.4
Requires Plugins: woocommerce
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Acepta pagos vía Pago Móvil y Transferencia Bancaria desde bancos de Venezuela (Banco de Venezuela, Mercantil, Banesco, Provincial) de forma fácil y segura usando Pabilo.

== Description ==

La Pasarela de Pago Pabilo permite a las tiendas WooCommerce aceptar pagos de los principales bancos de Venezuela a través de un proceso simplificado y verificado.

Este plugin actúa como interfaz para el servicio de pagos [Pabilo](https://pabilo.app). Al configurar la API Key, consientes el envío de datos de orden (monto, descripción, ID de orden) al servicio Pabilo para generar enlaces de pago y verificar transacciones. Consulta los [Términos de Uso de Pabilo](https://pabilo.app/terms) para más información sobre el tratamiento de datos.

Simplemente configura tu API Key, selecciona tu cuenta bancaria receptora y comienza a aceptar pagos vía:

*   **Pago Móvil**
*   **Transferencia Bancaria**

Bancos soportados:
*   Banco de Venezuela
*   Mercantil
*   Banesco
*   Provincial
*   Y otros bancos locales soportados por Pabilo.

El plugin verifica los pagos automáticamente mediante webhooks y la API de Pabilo. Cuando el cliente reintenta pagar, se verifica y reutiliza un enlace pendiente compatible. Los cambios en el importe del pedido actualizan ese enlace mediante la API. Si el enlace ha expirado o cambia la cuenta receptora o la moneda del pedido, se genera uno nuevo; los errores temporales de conexión no crean duplicados.

== Installation ==

1.  Sube los archivos del plugin al directorio `/wp-content/plugins/pabilo-payment-gateway-for-woocommerce`, o instálalo directamente desde la pantalla de plugins de WordPress.
2.  Activa el plugin desde la pantalla de 'Plugins' en WordPress.
3.  Ve a WooCommerce > Ajustes > Pagos > Pasarela de Pago Pabilo para configurarlo.
4.  Ingresa tu **API Key** obtenida de tu panel de Pabilo.
5.  Selecciona la cuenta bancaria donde deseas recibir los fondos.

== Frequently Asked Questions ==

= ¿Necesito una cuenta en Pabilo? =

Sí, necesitas una cuenta registrada en [pabilo.app](https://pabilo.app) para obtener tus credenciales API.

= ¿Qué bancos son soportados? =

Soportamos transferencias y pago móvil de los principales bancos de Venezuela, incluyendo Banco de Venezuela, Mercantil, Banesco y Provincial.

= ¿Qué moneda utiliza el enlace de pago? =

Utiliza la moneda del pedido de WooCommerce: USD, EUR, USDT o bolívares. El código VES de WooCommerce se envía como VEF, el código equivalente que espera la API de Pabilo. El plugin envía el importe original del pedido y Pabilo gestiona la conversión a la moneda de liquidación de la cuenta receptora. El plugin no agrega un selector de moneda. Para usar USDT, el pedido debe estar denominado en USDT mediante la configuración de monedas existente.

= ¿Por qué carga la cuenta bancaria pero se rechaza la creación del enlace? =

Consultar cuentas y crear enlaces requieren accesos distintos. Usa la comprobación manual de Pabilo en los ajustes de la pasarela para identificar errores de autenticación y restricciones de ruta. La integración debe tener permiso para crear enlaces con la cuenta receptora seleccionada. La comprobación usa la clave guardada y una solicitud vacía que no puede crear enlaces; acceder a la ruta no valida la cuenta bancaria ni garantiza un pago real en el checkout.

== Screenshots ==

1.  Página de configuración del plugin en WooCommerce.
2.  Opción de pago en el checkout.

== Changelog ==

= 1.0.8 =
* Corrección: Registrar el estado HTTP y una causa segura de la API en las notas privadas del pedido cuando falla el enlace.
* Funcionalidad: Agregar una comprobación manual de acceso para administradores sin generar enlaces de pago.
* Privacidad: Excluir credenciales, datos personales y respuestas completas de la API de los diagnósticos.

= 1.0.7 =
* Corrección: Enviar la moneda del pedido y verificar importe, reintentos y todos los estados notificados.
* Corrección: Incluir el JavaScript del checkout en el ZIP de instalación.
* Corrección: Mostrar el método de pago sin errores en el checkout de bloques y su editor.
* Corrección: Aislar el script del checkout y registrar el recurso con su versión.
* Corrección: Validar la configuración bancaria e informar los errores de conexión.

= 1.0.6 =
* Corrección: Previene error fatal en filemtime cuando el archivo JS compilado no existe.
* Compatibilidad: Probado hasta WordPress 7.0.

= 1.0.5 =
*   Nueva funcionalidad: Reutilización del enlace de pago existente cuando el cliente vuelve atrás y vuelve a dar a Pagar (evita enlaces duplicados).
*   Nueva funcionalidad: Si el total de la orden cambia (p. ej. carrito editado), se actualiza el mismo enlace vía API PATCH de Pabilo en lugar de crear uno nuevo.

= 1.0.4 =
*   Nueva funcionalidad: Soporte nativo para WooCommerce Blocks Checkout.
*   Seguridad: Verificación mejorada de webhooks (comprobación de ID de Link de Pago).
*   Seguridad: Validación de propiedad del link de pago contra la cuenta de administrador.
*   Corrección: Prevenido error fatal en Blocks checkout durante el procesamiento del pago.

= 1.0.3 =
*   Verificación de webhook ante la API de Pabilo antes de marcar pago como completado (mitigación de seguridad).
*   Compatibilidad con WordPress.org: Requires Plugins, Requires PHP, Tested up to 6.9.
*   Documentación de privacidad y enlace a Términos de Uso de Pabilo.

= 1.0.2 =
*   Traducción completa al español.
*   Mención explícita de Pago Móvil y Transferencia.

= 1.0.1 =
*   Mejoras en descripciones e iconos.
*   Lógica de verificación de webhook actualizada.

= 1.0.0 =
*   Lanzamiento inicial.
