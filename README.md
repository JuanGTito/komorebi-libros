# Komorebi Libros

Librería virtual en español con Drupal 11 y Drupal Commerce 3. Identidad propia inspirada en la compra por catálogo de grandes tiendas: buscador central, colecciones, categorías, fichas, favoritos, carrito y acceso nativo de Drupal. Diseño adaptable a móviles y escritorio.

## Abrir esta instalación

- Tienda: <http://localhost:8000>
- Acceso Drupal: <http://localhost:8000/user/login>
- Productos: <http://localhost:8000/admin/commerce/products>
- Integraciones: <http://localhost:8000/admin/config/services/komorebi>
- Credenciales de desarrollo: `private/ACCESO.md` (excluidas de Git).

Desde PowerShell, en esta carpeta:

```powershell
.\start.ps1
```

El servidor escucha únicamente en `127.0.0.1:8000`. Si ya está iniciado, abre el enlace sin iniciar una segunda instancia. Para detenerlo usa Ctrl+C en su terminal. El servidor integrado de PHP es exclusivamente para desarrollo.

## Qué funciona

- 12 productos de ejemplo, con autor, categoría, sinopsis, editorial, formato y precio en COP.
- Búsqueda por título, autor y categoría; filtros de colecciones y orden por precio/título.
- Ficha individual, favoritos guardados en el navegador y carrito persistente de Commerce.
- Añadir/eliminar libros y cambiar cantidades, con totales calculados en el servidor.
- Inicio de sesión y registro nativos de Drupal; administración con Claro.
- Komo: búsqueda local de libros y puente de servidor a n8n listo para configurar.
- Flujo n8n importable e inactivo, sin secretos, y enlace opcional de WhatsApp.
- Mercado Pago Checkout Pro instalado en modo prueba, con verificación por API y webhooks firmados. Conexión pendiente de credenciales y origen HTTPS público: ver `docs/MERCADOPAGO.md`.
- Portadas SVG ilustradas para la demostración, generadas localmente. No son portadas oficiales de las editoriales.

Precios, descuentos, valoraciones y promoción de envío son ejemplos. El sitio no cobra ni confirma compras reales mientras Mercado Pago esté pendiente de credenciales. Aún faltan conectar la instancia n8n, completar la conexión y prueba integral de Mercado Pago, envíos, inventario y correo SMTP; la recuperación de contraseña y los avisos de pedido requieren un transporte de correo real. El buscador y los favoritos de la interfaz requieren JavaScript.

## Estructura

- `web/modules/custom/komorebi_store`: rutas, controladores, vistas y configuración de integraciones.
- `web/themes/custom/komorebi`: diseño, SVG, estilos adaptables y comportamiento de la tienda.
- `scripts/catalog.json`: datos iniciales; los productos vivos se editan en Drupal.
- `scripts/seed.php`: carga inicial idempotente del catálogo (no sobrescribe libros existentes).
- `integrations/n8n/komorebi-catalogo.json`: flujo para importar cuando se facilite la instancia.
- `private`: SQLite y credenciales locales, fuera de la raíz pública y excluidos de Git.
- `docs/INTEGRACIONES.md`: contrato del chatbot, pasos de conexión y siguiente fase de pagos.

Los datos editoriales son campos de producto de Drupal: se pueden editar desde el administrador sin tocar código. El precio se guarda en la variación del producto, como requiere Commerce. El catálogo y el carrito consultan esos mismos productos.

## Comprobar

Con el servidor iniciado:

```powershell
python scripts/smoke_test.py
php vendor/drush/drush/drush.php php:script scripts/test_mercadopago.php
composer audit
```

Las pruebas verifican catálogo, páginas, precios, cantidades, aislamiento entre visitantes, protección CSRF, acceso administrativo y búsqueda local del asistente. Crean carritos anónimos y dejan sus artículos vacíos al terminar.

## Reinstalar en otra máquina

Requiere PHP 8.3 o superior compatible con la versión bloqueada de Drupal, Composer 2, las extensiones indicadas por Composer y SQLite (o un servidor de base de datos compatible para producción). Se ha verificado aquí con PHP 8.4, Drupal 11.5 y Commerce 3.4.

```powershell
composer install
New-Item -ItemType Directory -Force private | Out-Null
python scripts/generate_catalog.py
php vendor/drush/drush/drush.php site:install minimal --db-url="sqlite://F:/ruta/komorebi/private/komorebi.sqlite" --site-name="Komorebi Libros" --account-name=administrador -y
php vendor/drush/drush/drush.php en komorebi_store language locale -y
php vendor/drush/drush/drush.php php:script scripts/enable_local.php
php vendor/drush/drush/drush.php php:script scripts/seed.php
php vendor/drush/drush/drush.php php:script scripts/setup_mercadopago.php
php vendor/drush/drush/drush.php php:script scripts/import_spanish.php
php vendor/drush/drush/drush.php cache:rebuild
```

Sustituye las rutas por las de tu máquina. Drush genera una contraseña inicial: guárdala fuera de Git. Configura `trusted_host_patterns`, el directorio privado y el secreto de n8n en `web/sites/default/settings.php`. Mantén SQLite fuera de `web`. No ejecutes `site:install` sobre una base de datos con información que quieras conservar.

Para publicar la tienda, usar un servidor web de producción con raíz en `web`, HTTPS, base de datos gestionada, tareas cron, copias de seguridad y secretos del entorno. El repositorio contiene el código y los ejemplos; las credenciales, bases de datos y archivos subidos se mantienen exclusivamente en la instalación local.
