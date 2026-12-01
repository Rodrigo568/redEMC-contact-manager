Plan de pruebas
---------------
La suite unitaria cubre T01 a T03 y verifica con un repositorio simulado que el servicio solo solicita el alta después de validar todos los campos. T04 cuenta con una suite PHPUnit que usa un MySQL aislado y descartable. La suite de la base HTTP cubre la infraestructura de T05 y la exclusión de datos sensibles de T08. Los smoke tests comprueban la respuesta de Apache y la recuperación tras una caída de MySQL.

| ID | Nivel | Casos |
|---|---|---|
| T01 | Unit | Nombre obligatorio, NFC, tildes, ñ, espacios ASCII, UTF-8 inválido, signos, saltos de línea y límites después de normalizar. |
| T02 | Unit | Email ASCII, normalización a minúsculas, conservación de puntos y +tag, límites de longitud, etiquetas, espacios y tipos incorrectos. |
| T03 | Unit | Teléfono ausente, nulo o vacío, nueve dígitos ASCII con prefijo 09, tipos incorrectos, prefijo internacional, espacios, guiones y saltos de línea. |
| T04 | Integration MySQL | Alta, fecha UTC, unicidad de email y teléfono, varios `NULL`, orden, paginación, páginas inválidas y fuera de rango, consistencia de la instantánea, conflictos concurrentes y rollback. |
| T05 | HTTP | La base HTTP cubre routing, `/health`, cabeceras, Request IDs y tolerancia a fallos del logger. La suite de la API contra Apache y MySQL cubre altas y datos confirmados, validación, unicidad, orígenes, tipos y tamaño de cuerpo, paginación, respuestas sin conectividad a MySQL y correlación de logs. |
| T06 | E2E | Alta sin recarga, nuevo primero, errores específicos y valores intactos, paginación AJAX, búsqueda activa tras alta, doble submit, fallo de red. |
| T07 | E2E/manual | Chromium, Firefox, WebKit; Safari real si disponible; tamaños móviles, teclado, accesibilidad. |
| T08 | Security | SQLi/XSS, rutas de secretos inaccesibles, body excesivo, no PII en logs, errores sin SQL ni trazas. |
| T09 | Performance opcional | Dataset ficticio 10k local; medir p50/p95, errores y EXPLAIN; no inventar metas alcanzadas. |

Quality gates
-------------
PHP syntax, PHPCS PSR-12, PHPStan nivel acordado, PHPUnit, Playwright para flujos críticos y build Docker. El workflow de CI incluye las suites unitaria y HTTP sin MySQL, la integración de persistencia, la suite de la API y los smoke tests de disponibilidad y recuperación. Adjuntar cobertura si se mide. La prueba final en la URL pública consiste en insertar datos ficticios, recargar y verificar la persistencia. Registrar resultados reales en PR o README.
