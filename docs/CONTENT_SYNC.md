# Recuperación puntual de contenido entre backends

Herramienta Laravel independiente: `https://BACKEND/content-sync`. No modifica Next.js ni crea tablas, permisos, variables de entorno o tareas de cola nuevas. Utiliza las cuentas, sesiones, almacenamiento y esquema existentes. Sólo el rol `root` con guard `api` puede operarla; se inicia una sesión web propia con correo y contraseña.

## Preparación

1. Desplegar esta misma revisión del backend en **ambos** servidores mediante el mecanismo de despliegue ya existente o el administrador del hosting. Hacer push no instala código en servidores sin autodespliegue. Si el hosting mantiene rutas/configuración cacheadas, su proceso de despliegue debe actualizarlas normalmente.
2. Mantener el servidor antiguo accesible por un dominio HTTPS propio que todavía apunte a su IP. No usar como origen un dominio cuyo DNS ya apunta al servidor nuevo. El certificado debe ser válido; no se desactiva su validación.
3. Suspender la edición de contenido en ambos servidores hasta terminar. Verificar espacio y permisos de escritura habituales de Laravel en `storage` y `public/images/uploads`. La cuenta root debe existir en ambos servidores.
4. Usar HTTPS para abrir la herramienta. El destino debe poder conectarse por HTTPS a una IPv4 pública del origen. No se admiten orígenes privados, IP de loopback, redirecciones HTTP ni puertos distintos de 443. La resolución se fija en cada conexión para impedir cambios de DNS durante la petición.

## Operación sin consola

1. Abrir `https://BACKEND-ANTIGUO/content-sync`, ingresar como root y pulsar **Generar clave temporal de exportación**. Copiar la clave. Tiene dos horas de vigencia y no se incluye en URLs.
2. Abrir `https://BACKEND-NUEVO/content-sync`, ingresar como root y, en el segundo bloque, indicar la URL base del backend antiguo y la clave. No añadir `/api` ni `/content-sync` al origen.
3. Pulsar **Obtener JSON y mostrar vista previa**. El destino solicita automáticamente `GET /content-sync/export/manifest` al origen con `Authorization: Bearer <clave>`.
4. Revisar conteos por tabla y advertencias. **El origen prevalece en todos los registros coincidentes**, aunque el destino tenga una edición posterior; esas coincidencias se cuentan por separado. «Reemplazar» también cuenta coincidencias sin cambios.
5. Descargar el respaldo privado del contenido de destino, marcar la confirmación y pulsar **Iniciar / continuar sincronización**. Guardar la URL de esta ejecución. Cada petición copia una imagen, comprueba tamaño/MIME/SHA-256 y persiste el progreso. Mantener la pestaña abierta hasta la confirmación final.
6. Ante una interrupción, volver a la misma URL y continuar antes de que venzan las dos horas. Si la sesión vence, ingresar de nuevo y regresar a esa URL. Una operación completada no vuelve a aplicar datos al repetir el último POST.
7. Revisar catálogo, orden de galerías, páginas, artículos, carruseles e imágenes desde el sitio público. La herramienta no invalida cachés externas de CDN, navegador o Vercel.
8. Revocar la exportación en el origen. Después de descargar el respaldo, pulsar **Cerrar herramienta permanentemente** en **ambos servidores**. El cierre devuelve 410 en todas las rutas del módulo, elimina las exportaciones y las claves almacenadas por importaciones; conserva los respaldos privados.

## Alcance y correspondencia

| Tabla | Identidad primaria de sincronización |
| --- | --- |
| `catalog_categories`, `post_categories`, `cms_service_topics` | `slug` |
| `catalog_items`, `posts` | `slug` |
| `hero_slides` | `seed_key`; se genera una clave estable por origen/ID cuando falta |
| `hero_preferences` | `section_key` |
| `page_blocks` | `page_key` + `block_key` |
| `seo_redirects` | `source_path` |

También se reconoce una entidad renombrada cuando conserva exactamente el ID y `created_at` de la copia común de la base de datos. Si ese criterio y la clave natural identifican registros diferentes, se detiene la importación por ambigüedad. Se recalculan IDs para registros nuevos, claves foráneas de categorías/temas y rutas de imágenes. No se usa el ID del origen para sobrescribir ciegamente otro registro. El orden de galerías, `display_order`, estados de publicación y contenido JSON/HTML se conservan.

No se eliminan registros exclusivos del destino. No se sincronizan eliminaciones efectuadas en el origen. No se importan usuarios, roles, credenciales, parámetros del servidor, integraciones, WhatsApp, conversaciones, leads, cotizaciones, mensajes de contacto ni órdenes de servicio. No es una réplica completa de la base de datos.

## Archivos y límites

- Se descubren imágenes locales referenciadas por las tablas admitidas, incluidos JSON anidados y HTML. Soporta los formatos JPG/JPEG, PNG, WebP, GIF y AVIF; rutas existentes de catálogo, posts, categorías y heroes, `/images/…` y `/storage/…`.
- Incluye imágenes referenciadas alojadas en el host actual, `APP_URL`, `PUBLIC_BACKEND_URL` y `FRONTEND_URL` del origen. URLs externas se conservan sin descargar. Los assets estáticos que sólo existen en Next.js se conservan con advertencia; deben existir también en el frontend nuevo.
- Un upload referenciado inexistente impide preparar la exportación, evitando declarar como recuperada una imagen perdida. No se copia la biblioteca de archivos no utilizados, documentos ni archivos privados.
- Los archivos importados tienen nombres derivados del SHA-256 y no reemplazan archivos existentes. Las rutas conocidas usan sus controladores habituales; archivos genéricos se copian a `public/images/uploads/content-sync/`, compatible con el proxy `/images/…` existente en Next.js. No se vuelve a aplicar la marca de agua.
- Máximo 32 MB de JSON, 20.000 registros por tabla, 10.000 imágenes y 16 MB por imagen. Cada descarga tiene timeout de 20 segundos, sin seguir redirecciones.
- No requiere `storage:link` para las nuevas imágenes genéricas. El hosting debe conservar los volúmenes habituales y `public/images/uploads` entre despliegues, como para los uploads del CMS existentes.

## Consistencia, respaldo y fallos

La vista previa no modifica tablas. Guarda una copia JSON de las tablas de destino en `storage/app/private/content-sync/imports/{uuid}/backup.json`; sólo la cuenta root propietaria puede descargarla desde la ejecución. Es un respaldo de contenido, no un dump completo de MariaDB ni un mecanismo automático de restauración. Los archivos antiguos se conservan.

Al terminar las descargas, se bloquean las filas de contenido dentro de una transacción, se compara su estado con la vista previa y se aplican los cambios conjuntamente. Si hubo ediciones en destino, responde 409 y exige otra vista previa. Si falla una escritura, la transacción se revierte. Los archivos nuevos ya copiados pueden permanecer sin referencia ante una cancelación o un fallo; no afectan las imágenes anteriores.

Las imágenes del origen se vuelven a verificar contra el manifiesto al servirlas. Si cambian o desaparecen, debe generarse otra exportación y otra importación. Las claves caducadas dejan de autorizar descargas; cerrar la herramienta elimina las copias temporales de credenciales. Los respaldos privados se conservan para revisión y no deben publicarse ni versionarse.

El cierre deja `storage/app/private/content-sync/disabled`. Reabrir requiere intervención del responsable del hosting para retirar ese marcador; no existe URL pública para reactivarlo.

## Validación local

`php vendor/bin/phpunit tests/Feature/ContentSyncTest.php` ejecuta una base SQLite aislada sólo con las migraciones del área afectada. Las migraciones históricas generales requieren MariaDB. Las pruebas cubren acceso root, autenticación, expiración/revocación de exportación, exclusión de datos sensibles, IDs y galerías, repetición, rollback y cambios concurrentes. La transferencia entre servidores reales debe verificarse después de desplegar.

Validación ejecutada en esta implementación: 11 pruebas y 69 verificaciones con PHP 8.4 y SQLite, Pint de las clases nuevas y renderizado Blade. Pendientes: prueba real entre los dos servidores, comportamiento de MariaDB en el hosting y revisión visual en navegador (motor no disponible en el entorno).
