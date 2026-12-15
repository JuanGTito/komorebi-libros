# Verificación local · 14 de diciembre de 2026

- Drupal 11.5.0, Drupal Commerce 3.4.0, PHP 8.4.27 y SQLite.
- Cuatro pruebas de integración aprobadas: páginas y catálogo; precio, cantidades y aislamiento de carritos; protección CSRF y acceso administrativo; búsqueda del asistente.
- Inicio de sesión y cierre de sesión nativos probados en el navegador. Área del lector y catálogo administrativo Claro revisados.
- Búsqueda por «Murakami», favoritos y actualización de cantidad de 1 a 2 comprobadas desde la interfaz.
- Diseño revisado en escritorio y viewport móvil de 390 × 844, sin desbordamiento horizontal ni imágenes rotas.
- Sintaxis PHP y JavaScript válida; `composer.json` validado.
- Adaptador de búsqueda de n8n probado con un catálogo de muestra; devuelve Tokio blues para «Murakami». JSON del flujo comprobado: tres nodos, inactivo y con Header Auth.
- Servidor limitado a loopback. La base real está en `private`, fuera de `web`. El router local rechaza rutas privadas y archivos de configuración.

La conexión a una instancia real de n8n, su importación, el proveedor de IA, WhatsApp, pagos, transporte y correo no forman parte de estas pruebas porque aún no están configurados. Los datos del catálogo son de demostración.

## Mercado Pago añadido

- Pasarela Checkout Pro registrada en Commerce en modo prueba; su formulario administrativo y el estado pendiente del carrito se revisaron en el navegador.
- 39 comprobaciones aprobadas con entidades reales y HTTP simulado: firma, entorno, importe, moneda, vendedor, referencia del pedido, creación/reutilización de preferencia, retorno pendiente, aprobación, idempotencia y devolución parcial/total.
- Cinco pruebas HTTP de la tienda aprobadas después del cambio. Sin credenciales, el webhook responde 503, GET responde 405 y el archivo de claves privado responde 403.
- Las claves reales están vacías y se mantienen fuera de la configuración exportable y del frontend. No se ha realizado un pago ni se ha conectado la API real de Mercado Pago.
- Pendiente: prueba integral con credenciales y usuarios de sandbox, webhook alcanzable por HTTPS y posterior configuración de producción.
