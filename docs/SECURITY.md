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
| Fallos internos         | Los errores públicos genéricos se presentan en español con Request ID. Los diagnósticos usan valores controlados en inglés y las trazas quedan fuera de las respuestas. |
| Dependencias            | Lockfiles, composer audit/npm audit, revisar alertas; HTTPS y headers de seguridad.                                                                                                                                          |

Política de respuestas HTTP
---------------------------

Las respuestas que genera la aplicación PHP incluyen `X-Request-ID`, `X-Content-Type-Options`, `Referrer-Policy`, protección contra enmarcado y una CSP de mismo origen. Apache aplica `X-Content-Type-Options: nosniff` también a recursos estáticos y a errores propios. Las respuestas que genera directamente no reciben el Request ID ni las demás cabeceras de PHP. HSTS queda pendiente de comprobar el dominio HTTPS efectivo en Railway.

La política aplica `Cache-Control: no-store` a las respuestas PHP, incluidos los datos de contactos. La CSP limita los recursos al mismo origen y bloquea el código inline. La vista usa el CSS de Bootstrap, la tipografía y los iconos locales. El selector de tema guarda únicamente la preferencia visual. Los datos ficticios de interfaz se conservan en el directorio de pruebas, excluido de la imagen de producción.

`POST /api/contacts` y `PUT /api/contacts/{id}` admiten JSON en UTF-8 de hasta 8192 bytes. `DELETE` requiere un cuerpo vacío. Si una escritura incluye `Origin`, la aplicación lo compara con `APP_ALLOWED_ORIGINS` y responde `403` ante un origen ajeno. Las solicitudes sin esa cabecera se admiten. El control ignora `Host` y `X-Forwarded-*` y se limita a verificar el origen declarado.

Apache fija `LimitRequestBody 16384`. `mod_reqtimeout` da 10 segundos iniciales para recibir encabezados y otros 10 para el cuerpo. Cada plazo se amplía según los bytes recibidos, a 500 bytes por segundo, con un máximo de 20 segundos por tramo. El límite de la API sigue siendo de 8192 bytes. Un `413` generado por PHP conserva el JSON y el Request ID. Si Apache rechaza la solicitud, puede devolver HTML sin correlación de PHP.

El servidor genera un ID nuevo por solicitud. Los errores genéricos devuelven `message` y `request_id`, con `errors` como objeto opcional de mensajes por campo. El cuerpo del 503 de `/health` conserva su formato de disponibilidad y se correlaciona por la cabecera. Monolog escribe JSON en stderr con una lista cerrada de campos. Un fallo del logger deja disponible la respuesta HTTP. El log de acceso de Apache registra el estado y la duración.

Apache sirve desde `public/`, desactiva `TRACE` y el módulo de estado, y muestra solo `Server: Apache` en su cabecera. PHP mantiene desactivadas la exposición de la versión, la salida pública de errores y la inclusión de argumentos en trazas. Los errores se registran en stderr. Las cargas de archivos y el procesamiento automático de formularios están desactivados.

El script de arranque ajusta la configuración del puerto dinámico con permisos de `root`. El proceso padre de Apache conserva el arranque estándar y los procesos que atienden solicitudes se ejecutan como `www-data`. El arranque íntegramente sin root queda para una revisión posterior.

`GET /api/contacts` valida `search` antes de abrir la conexión a MySQL. PDO usa consultas preparadas nativas y enlaza el término como parámetro. Los caracteres especiales de `LIKE` se escapan como literales. Los mensajes y el código interno `invalid_search` excluyen el término recibido. La prueba de API verifica que el texto y su codificación URL queden fuera de la salida de Monolog y Apache para consultas exitosas, inválidas y sin conexión a MySQL. El navegador conserva el término en memoria y envía la query mediante AJAX al mismo origen. Los contactos y los mensajes de la API se insertan como texto.

Acceso público y permisos
-------------------------

La aplicación es una demo pública para datos ficticios. Cualquier visitante puede consultar, buscar, registrar, editar y eliminar contactos. La demo carece de autenticación, autorización y cuotas por visitante. El contenido puede copiarse, alterarse o borrarse, y el uso intensivo puede afectar la disponibilidad. Los identificadores son secuenciales y `If-Match` protege la concurrencia. Si una fila recupera exactamente su contenido anterior, también recupera la misma etiqueta.

La cuenta de MySQL de la aplicación tiene `SELECT` y `DELETE` sobre `contacts`, e `INSERT` y `UPDATE` limitados a `name`, `email` y `phone`. Las operaciones de esquema y administración de usuarios se reservan a una cuenta separada. El README indica cómo revisar los permisos efectivos en un volumen existente y preparar la cuenta de Railway.

Un sistema con datos reales requiere autenticar al usuario, autorizar el acceso por contacto y operación y definir políticas de privacidad, retención y protección contra abuso.

Privacidad en el borde de Railway
---------------------------------

Monolog registra la plantilla `/api/contacts/{id}`. Excluye el identificador recibido, los cuerpos y las etiquetas de versión. Queda pendiente comprobar qué datos conserva el proxy de Railway. En la demo, realizá una búsqueda con un valor ficticio como `auditoria@example.invalid` y anotá `X-Railway-Request-Id` en la respuesta. Buscá la entrada con `railway logs --http --json --lines 1 --request-id ID_DE_RAILWAY` desde el servicio y entorno correspondientes. Revisá si `path` u otros campos contienen el término literal o codificado. Repetí con una consulta individual sobre un contacto ficticio para comprobar si figura su identificador. [Logs HTTP de Railway](https://docs.railway.com/cli/logs#http-logs)
