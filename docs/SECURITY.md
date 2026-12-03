## Seguridad - modelo de amenazas acotado

| Riesgo                  | Control y verificación                                                                                                                                                                                                       |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SQL injection           | PDO preparado nativo, tipos y allowlists para identificadores; tests adversariales.                                                                                                                                          |
| XSS                     | .text()/textContent o escape contextual en PHP; CSP compatible con assets locales; tests de render.                                                                                                                          |
| Duplicados concurrentes | UNIQUE en MySQL; mapear error de integridad a campo sin filtrar mensaje SQL.                                                                                                                                                 |
| Abuso de demo pública   | Limitar body, validar Content-Type y método; rate limit razonable con 429/Retry-After si se implementa. No depender de memoria PHP por request, no confiar ciegamente en X-Forwarded-For; documentar almacenamiento y proxy. |
| Cross-origin writes     | API JSON same-origin, no CORS abierto, rechazar origen ajeno cuando presente; no reemplaza autenticación.                                                                                                                    |
| Exposición de secretos  | .env fuera de Git, document root public/, DB privada, permisos mínimos, revisar historial y logs.                                                                                                                            |
| PII                     | La aplicación registra un evento fijo, Request ID, método reconocido, ruta registrada, estado, duración y un código interno cuando corresponde. Excluye URLs crudas, queries, cuerpos, cabeceras entrantes, credenciales, datos personales y excepciones originales. |
| Fallos internos         | Los errores públicos genéricos se presentan en español con Request ID. Los diagnósticos usan valores controlados en inglés y las trazas quedan fuera de las respuestas. Mantener `APP_DEBUG=false` en producción. |
| Dependencias            | Lockfiles, composer audit/npm audit, revisar alertas; HTTPS y headers de seguridad.                                                                                                                                          |

Política de respuestas HTTP
---------------------------

Las respuestas que genera la aplicación PHP incluyen `X-Request-ID`, `X-Content-Type-Options`, `Referrer-Policy`, protección contra enmarcado y una CSP de mismo origen. Las respuestas que Apache o Railway generan directamente se rigen por la configuración de esa capa. La activación de HSTS queda pendiente de revisar el HTTPS de producción.

La política aplica `Cache-Control: no-store` a las respuestas PHP, incluidos los datos de contactos. La CSP limita los recursos al mismo origen y bloquea el código inline. La vista usa el CSS de Bootstrap, la tipografía y los iconos locales. El selector de tema guarda únicamente la preferencia visual. Los datos ficticios de interfaz se conservan en el directorio de pruebas, excluido de la imagen de producción.

`POST /api/contacts` admite cuerpos JSON en UTF-8 de hasta 8192 bytes. Cuando recibe `Origin`, compara el valor con la lista explícita `APP_ALLOWED_ORIGINS` y responde 403 si queda fuera de la lista. El control admite solicitudes sin `Origin` y es independiente de `Host`, de las cabeceras `X-Forwarded-*` y de la autenticación.

El servidor genera un ID nuevo por solicitud. Los errores genéricos devuelven `message` y `request_id`, con `errors` como objeto opcional de mensajes por campo. El cuerpo del 503 de `/health` conserva su formato de disponibilidad y se correlaciona por la cabecera. Monolog escribe JSON en stderr con una lista cerrada de campos. Un fallo del logger deja disponible la respuesta HTTP. El log de acceso de Apache registra el estado y la duración.

`GET /api/contacts` valida `search` antes de abrir la conexión a MySQL. El texto se pasa como parámetro PDO y sus caracteres especiales de `LIKE` se escapan como literales. Los mensajes y el código interno `invalid_search` excluyen el término recibido. La prueba de API verifica que el texto y su codificación URL queden fuera de la salida de Monolog y Apache para consultas exitosas, inválidas y sin conexión a MySQL. El navegador conserva el término en memoria y envía la query mediante AJAX al mismo origen. Los resultados se insertan como nodos de texto. Antes de desplegar este filtro, queda pendiente verificar con un valor ficticio qué conserva el log HTTP de Railway sobre la query.

Gestión individual
-------------------

La demo pública conserva el alta, el listado y la búsqueda. `APP_CONTACT_MANAGEMENT_ENABLED=true` solo habilita la lectura, edición y eliminación individuales si `APP_ENV` es exactamente `development` o `test`. Los valores ausentes o desconocidos y cualquier entorno de producción dejan la gestión deshabilitada antes del acceso a MySQL. `Origin` e `If-Match` controlan el origen declarado y la concurrencia. Habilitar escrituras sobre datos reales requiere autorización por contacto y operación.

La cuenta pública de MySQL requiere `SELECT` e `INSERT` en `contacts`. Un entorno aislado con gestión habilitada necesita además `UPDATE` limitado a `name`, `email` y `phone`, y `DELETE` sobre esa tabla. Monolog registra la plantilla `/api/contacts/{id}` y los códigos internos controlados. Los registros excluyen el identificador recibido, los cuerpos y las etiquetas de versión. Antes de habilitar la gestión en una instancia publicada, verificá qué conserva el proxy externo de la ruta individual.

No se contempla un mecanismo de autenticación en esta versión, dado que la aplicación tiene como finalidad demostrar las funcionalidades de registro y consulta de contactos.

En un entorno de producción, el acceso a los endpoints debería restringirse a usuarios autenticados y autorizados. También sería necesario establecer políticas de privacidad, retención de datos y controles de acceso acordes a las necesidades del sistema.

La arquitectura permite incorporar mecanismos de autenticación y autorización mediante middleware, sin modificar la lógica de negocio existente.
