/**
 * Pabilo payment method for WooCommerce Blocks.
 */
( function () {
    'use strict';

    const settings = window.wc.wcSettings.getSetting( 'pabilo_gateway_data', {} );
    const createElement = window.wp.element.createElement;
    const label = settings.title || 'Pago Móvil / Transferencia (Pabilo)';

    const Content = () => createElement(
        'div',
        { className: 'wc-block-components-payment-method-content' },
        settings.description || ''
    );

    // Labels may be rendered without the payment interface props, including in the editor.
    const Label = () => createElement(
        'span',
        { style: { display: 'flex', alignItems: 'center', width: '100%' } },
        settings.icon ? createElement( 'img', {
            src: settings.icon,
            alt: '',
            style: { marginRight: '10px', verticalAlign: 'middle', maxHeight: '24px' }
        } ) : null,
        label
    );

    window.wc.wcBlocksRegistry.registerPaymentMethod( {
        name: 'pabilo_gateway',
        label: createElement( Label ),
        content: createElement( Content ),
        edit: createElement( Content ),
        canMakePayment: () => true,
        ariaLabel: label,
        supports: {
            features: Array.isArray( settings.supports ) ? settings.supports : [ 'products' ]
        }
    } );
} )();
