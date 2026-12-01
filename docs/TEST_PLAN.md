Plan de pruebas
---------------
T04 cuenta con una suite PHPUnit que usa un MySQL aislado y descartable. Los demás casos describen verificaciones previstas.

| ID | Nivel | Casos |
|---|---|---|
| T01 | Unit | Requerimiento funcional 02: vacío, espacios, tildes, ñ, dígitos, signos, tabs/newline, límite. |
| T02 | Unit | Requerimiento funcional 03: válido, +tag, mayúsculas, puntos consecutivos, dominio mal formado, longitudes, tipos. |
| T03 | Unit | Requerimiento funcional 04: vacío/null, 09 + 7 dígitos, prefijo +598, espacios, guiones, newline, duplicado como regla de persistencia. |
| T04 | Integration MySQL | Alta, fecha UTC, unicidad de email y teléfono, varios `NULL`, orden, paginación, páginas inválidas y fuera de rango, consistencia de la instantánea, conflictos concurrentes y rollback. |
| T05 | Integration HTTP | 201/409/422/400/405, campos preservados en contrato, orden y límite de 8, búsqueda y escape de comodines, health 200/503. |
| T06 | E2E | Alta sin recarga, nuevo primero, errores específicos y valores intactos, paginación AJAX, búsqueda activa tras alta, doble submit, fallo de red. |
| T07 | E2E/manual | Chromium, Firefox, WebKit; Safari real si disponible; tamaños móviles, teclado, accesibilidad. |
| T08 | Security | SQLi/XSS, rutas de secretos inaccesibles, body excesivo, no PII en logs, errores sin SQL ni trazas. |
| T09 | Performance opcional | Dataset ficticio 10k local; medir p50/p95, errores y EXPLAIN; no inventar metas alcanzadas. |

Quality gates
-------------
PHP syntax, PHPCS PSR-12, PHPStan nivel acordado, PHPUnit unit + integración real MySQL, Playwright flujos críticos, build Docker. El workflow de CI incluye los smoke tests de infraestructura y la suite de persistencia. Adjuntar cobertura si se mide. La prueba final en la URL pública consiste en insertar datos ficticios, recargar y verificar la persistencia. Registrar resultados reales en PR o README.
