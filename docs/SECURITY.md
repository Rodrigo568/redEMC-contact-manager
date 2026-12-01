## Seguridad - modelo de amenazas acotado

| Riesgo                  | Control y verificación                                                                                                                                                                                                       |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SQL injection           | PDO preparado nativo, tipos y allowlists para identificadores; tests adversariales.                                                                                                                                          |
| XSS                     | .text()/textContent o escape contextual en PHP; CSP compatible con assets locales; tests de render.                                                                                                                          |
| Duplicados concurrentes | UNIQUE en MySQL; mapear error de integridad a campo sin filtrar mensaje SQL.                                                                                                                                                 |
| Abuso de demo pública   | Limitar body, validar Content-Type y método; rate limit razonable con 429/Retry-After si se implementa. No depender de memoria PHP por request, no confiar ciegamente en X-Forwarded-For; documentar almacenamiento y proxy. |
| Cross-origin writes     | API JSON same-origin, no CORS abierto, rechazar origen ajeno cuando presente; no reemplaza autenticación.                                                                                                                    |
| Exposición de secretos  | .env fuera de Git, document root public/, DB privada, permisos mínimos, revisar historial y logs.                                                                                                                            |
| PII                     | Aviso visible de datos ficticios; no registrar email/teléfono/nombre/body/query string. Logs solo evento, request ID, status y duración; sanitizar excepciones SQL.                                                          |
| Fallos internos         | APP_DEBUG=false en producción; errores genéricos con Request ID; no stack trace al navegador.                                                                                                                                |
| Dependencias            | Lockfiles, composer audit/npm audit, revisar alertas; HTTPS y headers de seguridad.                                                                                                                                          |

No se contempla un mecanismo de autenticación en esta versión, dado que la aplicación tiene como finalidad demostrar las funcionalidades de registro y consulta de contactos.

En un entorno de producción, el acceso a los endpoints debería restringirse a usuarios autenticados y autorizados. También sería necesario establecer políticas de privacidad, retención de datos y controles de acceso acordes a las necesidades del sistema.

La arquitectura permite incorporar mecanismos de autenticación y autorización mediante middleware, sin modificar la lógica de negocio existente.
