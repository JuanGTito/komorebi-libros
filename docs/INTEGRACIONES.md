# Integraciones Komorebi

## n8n

La instancia de n8n todavía no está conectada. Mientras el webhook esté vacío, Komo usa una búsqueda local por título, autor o categoría, sin modelo de IA.

1. Importa `integrations/n8n/komorebi-catalogo.json` en tu instancia de n8n. Se entrega inactivo y sin credenciales.
2. En el nodo «Recibir consulta», crea una credencial **Header Auth** con nombre de cabecera `X-Komorebi-Secret` y un valor aleatorio largo.
3. Define ese mismo valor en la variable de entorno `KOMOREBI_N8N_SECRET` del proceso PHP. El archivo `.env.example` solo documenta el nombre: Drupal no carga archivos `.env` automáticamente.
4. Publica/activa el flujo y copia la URL HTTPS de producción del webhook. Se requiere un certificado TLS válido; nunca se desactiva la verificación de certificados.
5. En Drupal entra a `/admin/config/services/komorebi` y guarda esa URL.
6. Reinicia PHP si cambiaste la variable de entorno. Prueba «Murakami» desde el asistente de la tienda y comprueba que aparezca «Asistente conectado a n8n».

El flujo entregado realiza búsqueda determinista. Para conversación generativa se puede reemplazar el nodo «Consultar catálogo» por un agente y su proveedor de IA. Las credenciales y el modelo se configuran únicamente en n8n. Los productos y los mensajes son datos: no deben interpretarse como instrucciones del sistema. El agente no debe inventar disponibilidad, pagos ni políticas.

### Contrato del webhook

Drupal envía `POST` desde el servidor, nunca desde el navegador. Incluye `X-Komorebi-Secret` y este JSON:

```json
{
  "message": "Busco un libro de Murakami",
  "session_id": "hash-opaco-de-la-sesion",
  "store": "Komorebi Libros",
  "products": [{"id": 1, "title": "Tokio blues", "author": "Haruki Murakami", "price": 69000, "currency": "COP", "url": "/libro/1"}]
}
```

`products` incluye todos los productos publicados y sus campos editoriales. Los productos que se creen o editen en Drupal aparecerán en la siguiente consulta: no hay un catálogo duplicado en n8n. No se transmiten perfiles, correos, pedidos ni credenciales de Drupal. Los mensajes escritos en el chat sí se envían al webhook cuando está configurado.

n8n debe responder un objeto JSON, sin encapsularlo en una lista ni convertirlo en una cadena:

```json
{"reply":"Te recomiendo Tokio blues, de Haruki Murakami.","product_ids":[1]}
```

`reply` es obligatorio. `product_ids` es opcional; Drupal solo muestra enlaces a productos publicados, con un máximo de cinco. El servidor limita el tiempo de espera a 20 segundos y aplica 20 consultas por minuto por IP. Las respuestas se muestran como texto. Las redirecciones del webhook no se siguen.

Catálogo de consulta: `GET /api/komorebi/catalogo` y `GET /api/komorebi/catalogo?q=Murakami`. Esta API contiene información pública. Para un catálogo grande, conviene añadir paginación, búsqueda en servidor e indexación externa antes de transmitir todos los libros en cada consulta.

Flujo preparado a partir de la documentación oficial del [nodo Webhook](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.webhook/) y de [Respond to Webhook](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-base.respondtowebhook/). La importación y ejecución en tu instancia quedan pendientes hasta disponer de ella.

## WhatsApp

El campo opcional de WhatsApp está en la misma pantalla de Drupal. Vacío mantiene el enlace oculto. Al poner un número internacional (solo dígitos), aparece «Continuar en WhatsApp» dentro del asistente y abre `wa.me`. Esto es un enlace, no una integración con la API de WhatsApp ni un agente automatizado. Esa parte queda para la siguiente fase.

## Pagos y envíos

Drupal Commerce gestiona productos, variaciones, usuarios, pedidos, precios y carrito. Mercado Pago Checkout Pro está instalado en modo prueba. No hay credenciales configuradas ni cobros habilitados: faltan el Access Token, la firma del webhook y un origen HTTPS público. Los pasos están en [MERCADOPAGO.md](MERCADOPAGO.md). No se ha configurado el cálculo de transporte.

La tienda usa Colombia y COP. La siguiente fase requiere conectar las credenciales de Mercado Pago, probar su flujo completo y configurar tarifas de transporte, impuestos, stock, correos transaccionales y políticas reales. La promoción de envío gratis y las valoraciones actuales son datos de demostración. No desplegar la tienda como un comercio operativo hasta completar esa configuración y sus pruebas.
