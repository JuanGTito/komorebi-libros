# Mercado Pago · Komorebi Libros

Integración instalada en Drupal Commerce, en **modo prueba**, para Colombia y COP. El pago usa Checkout Pro con redirección a Mercado Pago. No se capturan tarjetas en la tienda.

La pasarela no aparece como medio utilizable en checkout hasta que existan un Access Token, una firma de webhook y un origen HTTPS público válidos. En el carrito se muestra su estado pendiente. No hay credenciales reales configuradas ni se ha efectuado un pago en Mercado Pago.

## Conectar las pruebas

1. En [Tus integraciones de Mercado Pago](https://www.mercadopago.com.co/developers/panel/app), prepara una aplicación de Checkout Pro para Colombia y sus usuarios/credenciales de prueba.
2. Abre `private/mercadopago.local.php`. Completa `test.access_token` con el Access Token del entorno de prueba. Este archivo está fuera de `web` y excluido de Git; no publiques las claves ni las pegues en el chat.
3. Prepara una URL HTTPS pública válida que llegue a la tienda. `localhost` no es accesible para los servidores de Mercado Pago. No se ha publicado ni expuesto el servidor local automáticamente.
4. Autoriza el host exacto en `trusted_host_patterns` de `web/sites/default/settings.php`, manteniendo también localhost para el desarrollo. Por ejemplo, agrega `'^libros\\.ejemplo\\.com$'` según tu dominio real. No uses un patrón abierto.
5. En [la pasarela Drupal](http://localhost:8000/admin/commerce/config/payment-gateways/manage/mercadopago), guarda el origen público, por ejemplo `https://libros.ejemplo.com`, sin rutas. Mantén el modo **Pruebas**.
6. Configura en Mercado Pago el webhook para eventos **payment**: `https://TU-DOMINIO/payment/notify/mercadopago`. Usa el entorno de prueba correspondiente a la aplicación. Copia su firma secreta a `test.webhook_secret` en el archivo privado. No es la Public Key ni el Client Secret.
7. Recarga la tienda. Si usas variables de entorno en vez del archivo privado, reinicia el proceso PHP después de cambiarlas. Comprueba que las claves pertenecen al mismo vendedor y entorno.
8. Añade un libro, continúa al checkout, completa el contacto y facturación, revisa el importe y continúa a Mercado Pago con el usuario comprador y los medios de pago de prueba que corresponden a tu aplicación.
9. Verifica aprobación, rechazo y pago pendiente desde el entorno de prueba; comprueba también que Mercado Pago alcanza el webhook y que el pedido y el recibo se actualizan en Drupal aunque no regreses al sitio.

El campo Public Key no se requiere para esta redirección de servidor: la creación de la preferencia utiliza el Access Token privado. El frontend no recibe estas credenciales.

### Alternativa por variables de entorno

El proceso PHP puede leer `MERCADOPAGO_TEST_ACCESS_TOKEN` y `MERCADOPAGO_TEST_WEBHOOK_SECRET`. Tienen prioridad sobre el archivo privado. Para producción se usan `MERCADOPAGO_LIVE_ACCESS_TOKEN` y `MERCADOPAGO_LIVE_WEBHOOK_SECRET`. `.env.example` documenta los nombres; el proyecto no carga automáticamente un archivo `.env`.

## Cómo verifica el pago

- El importe procede del total del pedido calculado por Commerce. Una línea agrupada representa el pedido completo, de modo que descuentos y ajustes del total se conservan.
- El checkout de prueba usa exclusivamente `sandbox_init_point`; producción usa `init_point`. Las URLs devueltas se restringen a dominios de checkout de Mercado Pago.
- Cada intento lleva un UUID de idempotencia y se reutiliza al recargar, con vencimiento de seis horas. Si cambia el total, se crea un nuevo intento y un pago de un intento anterior no se atribuye automáticamente al pedido modificado.
- El retorno del navegador no acredita el pedido por `status=approved`. Se consulta `/v1/payments/{id}` con el Access Token y se comprueban pedido, intento, vendedor, pasarela, entorno, moneda e importe exacto.
- Los webhooks requieren POST, ID concordante en consulta y cuerpo y firma HMAC SHA-256 válida, con comparación constante y tolerancia de 15 minutos para la marca de tiempo.
- Se procesa el estado actual recuperado desde la API. Los pagos pendientes o rechazados no se marcan como completados. Las notificaciones repetidas comparten el mismo recibo de Commerce; se bloquea el pedido durante la actualización.
- Una aprobación verificada actualiza el saldo y permite a Commerce colocar el pedido. Los pendientes abren una pantalla de estado protegida por el mismo control de propietario/sesión que el checkout.
- Las devoluciones totales y parciales recibidas desde Mercado Pago se concilian en el recibo. Las contracargos se reflejan como importe revertido con estado remoto `charged_back`. Los reembolsos se inician en el panel de Mercado Pago; no se ha añadido un botón para ejecutarlos desde Drupal.
- Los errores de API y las firmas inválidas no confirman pagos. No se registran tokens ni respuestas completas del proveedor. Si una notificación no se puede conciliar, se devuelve un error para que se reintente y se registra una incidencia sin datos personales.

## Pruebas locales

```powershell
php vendor/drush/drush/drush.php php:script scripts/test_mercadopago.php
python scripts/smoke_test.py
```

El script PHP usa entidades reales de Commerce y HTTP simulado; revierte sus datos al terminar y desactiva los correos de las pruebas. Verifica importes, credenciales de entorno, firma, rechazo de suplantación, retorno pendiente, aprobación, idempotencia y devoluciones. No sustituye una prueba integral con tu aplicación y sus credenciales de sandbox.

Para reinstalar el módulo y la pasarela: `php vendor/drush/drush/drush.php php:script scripts/setup_mercadopago.php` y después reconstruye caché. Este script no sobrescribe una pasarela existente.

## Producción

Antes de cambiar el modo, completa las pruebas reales de sandbox y configura dominio HTTPS, políticas y costes de entrega, impuestos, inventario y correo transaccional. El catálogo y la promoción de envío siguen siendo de demostración. Las credenciales LIVE son independientes y no se copian desde TEST; el formulario impide guardar producción si faltan esas claves o la URL pública. No se activó producción en esta implementación.

La implementación usa la Preferences API de Checkout Pro, que Mercado Pago mantiene compatible. Referencias oficiales: [Checkout Pro y sus endpoints](https://www.mercadopago.com.co/developers/en/reference/online-payments/checkout-pro-orders/overview), [consulta de pagos](https://www.mercadopago.com.co/developers/en/reference/online-payments/checkout-api-payments/get-payment/get) y [validación de webhooks](https://www.mercadopago.com.co/developers/en/docs/checkout-bricks/additional-content/your-integrations/notifications/webhooks).
