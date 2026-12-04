Plan de pruebas
---------------
La suite unitaria cubre T01 a T03 y verifica con un repositorio simulado que el servicio solo solicita el alta después de validar todos los campos. T04 cuenta con una suite PHPUnit que usa un MySQL aislado y descartable. La suite de la base HTTP cubre la infraestructura de T05 y la exclusión de datos sensibles de T08. Los smoke tests comprueban Apache y la recuperación tras una caída de MySQL, el bloqueo de rutas internas y de TRACE, las cabeceras de estáticos y los rechazos por exceso de cuerpo.

| ID | Nivel | Casos |
|---|---|---|
| T01 | Unit | Nombre obligatorio, NFC, tildes, ñ, espacios ASCII, UTF-8 inválido, signos, saltos de línea y límites después de normalizar. |
| T02 | Unit | Email ASCII, normalización a minúsculas, conservación de puntos y +tag, límites de longitud, etiquetas, espacios y tipos incorrectos. |
| T03 | Unit | Teléfono ausente, nulo o vacío, nueve dígitos ASCII con prefijo 09, tipos incorrectos, prefijo internacional, espacios, guiones y saltos de línea. |
| T04 | Integration MySQL | Alta, fecha UTC, unicidad de email y teléfono, varios `NULL`, orden, paginación, páginas inválidas y fuera de rango, consistencia de la instantánea, conflictos concurrentes y rollback. |
| T05 | HTTP | La base HTTP cubre routing, `/health`, cabeceras, Request IDs y tolerancia a fallos del logger. La suite de la API contra Apache y MySQL cubre altas y datos confirmados, validación, unicidad, orígenes, tipos y tamaño de cuerpo, paginación, respuestas sin conectividad a MySQL y correlación de logs. |
| T06 | E2E | Alta sin recarga, persistencia al recargar, nuevo primero, validación y duplicados con valores intactos, paginación AJAX, doble envío, respuestas obsoletas y recuperación ante fallos. |
| T07 | E2E/manual | Chromium, Firefox y WebKit en escritorio y móvil. Teclado, tema, movimiento reducido, reflujo y análisis con axe. Complementar con revisión manual de zoom y anuncios. |
| T08 | Security | SQLi/XSS, rutas de secretos inaccesibles, body excesivo, no PII en logs, errores sin SQL ni trazas. |
| T09 | Performance opcional | Dataset ficticio 10k local; medir p50/p95, errores y EXPLAIN; no inventar metas alcanzadas. |

Búsqueda de contactos
---------------------

- Unidad: parámetro ausente o vacío, valores repetidos y arrays, UTF-8, NFC, espacios, límite en puntos de código, controles y signos literales.
- Integración MySQL: coincidencias por cada campo, insensibilidad a mayúsculas, acentos y ñ en el nombre, `NULL`, escape de comodines, recuento sin duplicados e inserción entre el conteo y la lectura de la página.
- API: orden, páginas de ocho resultados filtrados, página fuera de rango, cero coincidencias, compatibilidad sin filtro, validación antes de conectar, Request IDs, cabeceras, y exclusión de términos de los logs.
- Revisión de consultas: `EXPLAIN ANALYZE` para el conteo y la página con datos ficticios. La evaluación exhaustiva de rendimiento queda para una etapa posterior.
- Interfaz: las pruebas unitarias de JavaScript cubren la normalización, el límite Unicode y el temporizador de confirmaciones. La matriz Playwright existente se ejecuta como regresión. El debounce, la limpieza, la paginación filtrada, la recuperación y el cierre de la confirmación se verifican en el navegador contra el entorno aislado.

En la revisión local con MySQL 8.4.13 y 10.000 contactos ficticios, el conteo y el listado filtrado recorrieron la tabla completa. En una consulta amplia con `OFFSET 8000`, el ordenamiento entregó 8.008 filas a `LIMIT/OFFSET`, que devolvió ocho. La aplicación omite el `SELECT` paginado cuando el conteo es cero o la página queda fuera de rango.

Gestión individual
-------------------

- Unidad y HTTP: prioridad de rutas exactas, ID estricto, validación compartida y rechazo temprano cuando faltan precondiciones.
- Integración MySQL: edición sin cambios, conservación de ID y fecha, duplicados de terceros, borrado definitivo, reversión ante fallos y dos escrituras que compiten por la misma fila.
- API: CRUD completo desde la imagen de producción con la cuenta de ejecución. Verificar etiqueta de los bytes JSON, `If-Match` ausente, inválido u obsoleto, cabeceras, cuerpo vacío en `204` y privacidad de logs. Comprobar que MySQL deniega cambios de esquema, creación de usuarios y escrituras sobre las columnas de sistema.
- Tamaño de cuerpo: POST y PUT aceptan JSON de 8192 bytes y rechazan 8193 bytes con JSON y Request ID, tanto con `Content-Length` como por bloques. Los smoke tests distinguen el `413` de la aplicación a los 16.384 bytes del rechazo de Apache al superarlos.
- Inyección: comprobar búsquedas literales con comillas y comodines, errores de validación que excluyan el marcado recibido y respuestas JSON con marcado ficticio sembrado directamente en MySQL. En navegador, verificar que los datos y los mensajes se inserten como texto.
- Navegador: revisar menú, Escape, foco, cancelación, duplicados, `412`, resultado incierto, última página y edición que deja de coincidir. Comprobar ambos temas a 320, 390, 768 y 1440 px.
- Regresión: mantener alta, listado, búsqueda y paginación con la matriz existente de Playwright.

Cadena de suministro y despliegue
---------------------------------

- CI: ejecutar `composer audit --locked` una vez en `http-tests` y `npm audit --package-lock-only` una vez en `validation-parity`. La matriz Playwright conserva sus casos y proyectos.
- Recursos locales: revisar las versiones efectivas de CSS, JavaScript, SVG y tipografía contra sus paquetes oficiales y consultar los avisos por versión. npm audit cubre el lockfile de testing.
- Imagen: generar localmente un informe de Trivy para la imagen de producción. Registrar la arquitectura, la fecha de la base de avisos, la duración y la relevancia de los hallazgos.
- Railway: verificar permisos de la cuenta de ejecución, redirección HTTPS, cabeceras, HSTS y registros del proxy. Los comandos están en el [README](../README.md) y en [SECURITY.md](SECURITY.md). Usar únicamente datos ficticios.

Controles de calidad
--------------------

El trabajo `http-tests` verifica PSR-4 con Composer, PSR-12 con PHP_CodeSniffer y ejecuta PHPStan a nivel 10 sobre `src/`, `public/` y `tests/`, incluidas las utilidades PHP de las pruebas. La configuración se aplica sin supresiones y se puede ejecutar localmente con los comandos del [README](../README.md).

El mismo trabajo valida `docs/openapi.yaml` con `openapi-spec-validator`. PHPUnit verifica que ambas rutas de documentación funcionen sin MySQL, que el YAML coincida con el archivo versionado y que la CSP de imágenes se limite a la vista de Swagger UI. La verificación en navegador cubre los recursos locales y Try it out con Apache y MySQL aislados, incluido el uso de `ETag` e `If-Match`.

El workflow de CI incluye las suites unitaria y HTTP sin MySQL, la integración de persistencia, la suite de la API y los smoke tests de sintaxis, disponibilidad y recuperación. El frontend agrega la paridad en 70 casos con los validadores de JavaScript y PHP y una matriz E2E que ejecuta dos tamaños por navegador contra Apache y MySQL aislados. Los análisis con axe cubren estados representativos y complementan la evaluación manual. Los artefactos de fallos usan exclusivamente los datos ficticios de las pruebas.
