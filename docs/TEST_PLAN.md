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
| T09 | Rendimiento local | Conjuntos ficticios de 1.000 y 20.000 filas, ampliables a 100.000. Medir p50 y p95 de SQL y HTTP y revisar los planes. |

Búsqueda de contactos
---------------------

- Unidad: parámetro ausente o vacío, valores repetidos y arrays, UTF-8, NFC, espacios, límite en puntos de código, controles y signos literales.
- Integración MySQL: coincidencias por cada campo, insensibilidad a mayúsculas, acentos y ñ en el nombre, `NULL`, escape de comodines, recuento sin duplicados e inserción entre el conteo y la lectura de la página.
- API: orden, páginas de ocho resultados filtrados, página fuera de rango, cero coincidencias, compatibilidad sin filtro, validación antes de conectar, Request IDs, cabeceras, y exclusión de términos de los logs.
- Interfaz: las pruebas unitarias de JavaScript cubren la normalización, el límite Unicode y el temporizador de confirmaciones. El debounce, la limpieza, la paginación filtrada, la recuperación y el cierre de la confirmación se verifican en el navegador contra el entorno aislado.

Gestión individual
-------------------

- Unidad y HTTP: prioridad de rutas exactas, ID estricto, validación compartida y rechazo temprano cuando faltan precondiciones.
- Integración MySQL: edición sin cambios, conservación de ID y fecha, duplicados de terceros, borrado definitivo, reversión ante fallos y dos escrituras que compiten por la misma fila.
- API: CRUD completo desde la imagen de producción con la cuenta de ejecución. Verificar etiqueta de los bytes JSON, `If-Match` ausente, inválido u obsoleto, cabeceras, cuerpo vacío en `204` y privacidad de logs. Comprobar que MySQL deniega cambios de esquema, creación de usuarios y escrituras sobre las columnas de sistema.
- Tamaño de cuerpo: POST y PUT aceptan JSON de 8192 bytes y rechazan 8193 bytes con JSON y Request ID, tanto con `Content-Length` como por bloques. Los smoke tests distinguen el `413` de la aplicación a los 16.384 bytes del rechazo de Apache al superarlos.
- Inyección: comprobar búsquedas literales con comillas y comodines, errores de validación que excluyan el marcado recibido y respuestas JSON con marcado ficticio sembrado directamente en MySQL. En navegador, verificar que los datos y los mensajes se inserten como texto.
- Navegador: revisar menú, Escape, foco, cancelación, duplicados, `412`, resultado incierto, última página y edición que deja de coincidir. Comprobar ambos temas a 320, 390, 768 y 1440 px.
- Regresión: mantener alta, listado y paginación con Playwright. Las reglas de búsqueda se verifican en PHPUnit.

Cadena de suministro y despliegue
---------------------------------

- CI: ejecutar `composer audit --locked` una vez en `http-tests` y `npm audit --package-lock-only` una vez en `validation-parity`.
- Recursos locales: revisar las versiones efectivas de CSS, JavaScript, SVG y tipografía contra sus paquetes oficiales y consultar los avisos por versión. npm audit cubre el lockfile de testing.
- Imagen: generar localmente un informe de Trivy para la imagen de producción. Registrar la arquitectura, la fecha de la base de avisos, la duración y la relevancia de los hallazgos.
- Railway: verificar permisos de la cuenta de ejecución, redirección HTTPS, cabeceras, HSTS y registros del proxy. Los comandos están en el [README](../README.md) y en [SECURITY.md](SECURITY.md). Usar únicamente datos ficticios.

Controles de calidad
--------------------

El trabajo `http-tests` verifica PSR-4 con Composer, PSR-12 con PHP_CodeSniffer y ejecuta PHPStan a nivel 10 sobre `src/`, `public/` y `tests/`, incluidas las utilidades PHP de las pruebas. La configuración se aplica sin supresiones y se puede ejecutar localmente con los comandos del [README](../README.md).

El mismo trabajo valida `docs/openapi.yaml` con `openapi-spec-validator`. PHPUnit verifica que ambas rutas de documentación funcionen sin MySQL, que el YAML coincida con el archivo versionado y que la CSP de imágenes se limite a la vista de Swagger UI. La verificación en navegador cubre los recursos locales y Try it out con Apache y MySQL aislados, incluido el uso de `ETag` e `If-Match`.

El workflow conserva las suites de unidad, HTTP, persistencia, API y los smoke tests. La unidad, persistencia, API y paridad JS/PHP concentran los casos de validación, unicidad, búsqueda y concurrencia. Playwright verifica los recorridos que dependen de una interfaz real, como teclado, reflujo, gestión del foco, estados de red y persistencia tras recargar.

Selección de pruebas de navegador
--------------------------------

Cada motor mantiene un proyecto de escritorio y otro móvil. Antes, los PR hacia `main` y los pushes a `main` ejecutaban 78 casos E2E. Ahora ejecutan 50, con los nombres de los tres checks por navegador conservados. Chromium ejecuta sus 26 casos, incluidos los escenarios de recuperación menos frecuentes y los análisis con axe. Firefox y WebKit ejecutan 12 casos cada uno, con alta y recarga, validación y conservación del formulario, paginación, reintento y foco, teclado y tema, y reflujo. Una ejecución manual desde Actions corre los 78 casos, incluido axe en todos los proyectos.

Un push a una rama de trabajo ejecuta PHPUnit de unidad y HTTP, análisis y estilo, OpenAPI, JavaScript, paridad, auditorías y los 26 E2E de Chromium. Si ya hay un PR abierto hacia `main` desde esa rama del mismo repositorio, los jobs del PR sustituyen esa ejecución rápida. Si falla la consulta del PR, el push ejecuta sus checks. Los pushes de trabajo y los PR nuevos cancelan ejecuciones activas obsoletas del mismo grupo.

CI fija `ubuntu-24.04`, mantiene la caché de npm y comprueba con Playwright si faltan dependencias del sistema antes de invocar APT. Chromium descarga solo el headless shell y su dependencia ffmpeg. Se usa la misma imagen de producción para Apache y los fixtures E2E, lo que elimina la construcción de una imagen de desarrollo para esos fixtures. Una caché de capas entre runners requeriría importar y exportar capas. Su costo queda por medir en GitHub Actions. [Recomendaciones de Playwright](https://playwright.dev/docs/ci#caching-browsers) · [Caché de Docker en GitHub Actions](https://docs.docker.com/build/cache/backends/gha/)

La imagen oficial `mcr.microsoft.com/playwright:v1.64.1-noble` incluye los tres navegadores y sus bibliotecas. Se comprobó que los tres arrancan. La descarga fría local ARM64 tardó 4 min 56 s y el manifiesto AMD64 suma 990 MB comprimidos. La imagen no trae la CLI de Docker que usa el runner de fixtures, por lo que ejecutarlo allí requeriría adaptar el acceso a Compose. Se mantiene el runner en el host. La medición local de la descarga no equivale a un tiempo de GitHub Actions. [Imagen oficial de Playwright](https://playwright.dev/docs/docker)

La matriz completa de 78 casos tardó 169 s con el entorno anterior y 125 s con el actual, contando arranque y limpieza de Compose. La primera ejecución incluyó 38,1 s de instalación de dependencias de desarrollo de los fixtures y la segunda reutilizó capas de producción. Son tiempos locales con estados de caché distintos. Falta medir los jobs remotos y cuánto APT puede omitirse en sus runners.

Rendimiento de consultas
------------------------

Ejecutá `python3 tests/Support/benchmark_contacts.py` desde la raíz con Docker iniciado. El script crea y retira un proyecto Compose aislado. Para sumar el conjunto mayor, pasá `--size 1000 --size 20000 --size 100000`. Imprime resultados y planes sin escribir datos en el repositorio.

La ejecución local usó MySQL 8.4.13 en Docker Desktop ARM64 sobre Apple M3. Por tamaño y operación hubo 10 recorridos de calentamiento y 50 muestras secuenciales. SQL mide cada sentencia en MySQL con Performance Schema. HTTP mide la solicitud completa a Apache local, con la conexión a MySQL, la transacción y la respuesta. El p95 se toma por rango más próximo. Los resultados no incluyen concurrencia ni latencia de producción.

| Operación HTTP | 1.000 p50 / p95 (ms) | 20.000 p50 / p95 (ms) | 100.000 p50 / p95 (ms) |
|---|---:|---:|---:|
| Primera página | 1,50 / 2,50 | 2,04 / 3,52 | 5,09 / 6,11 |
| Última página | 1,52 / 2,96 | 7,54 / 9,25 | 34,82 / 46,18 |
| Buscar por nombre | 1,83 / 2,87 | 6,23 / 7,88 | 25,46 / 29,04 |
| Buscar por email | 1,81 / 3,17 | 6,13 / 8,28 | 25,24 / 27,63 |
| Buscar por celular | 1,94 / 3,37 | 6,59 / 9,59 | 27,65 / 32,01 |
| Detalle por ID | 1,11 / 2,15 | 1,10 / 2,42 | 1,26 / 1,88 |

Con 20.000 filas, los conteos filtrados tardaron 4,62 a 5,17 ms de mediana y 5,03 a 5,55 ms de p95. Leyeron toda la tabla debido a `LIKE '%término%'`. Las páginas filtradas usaron `idx_contacts_created_at_id` y examinaron entre 71 y 80 filas antes de devolver ocho coincidencias. Con 1.000 filas, el optimizador prefirió recorrer y ordenar la tabla para las páginas filtradas. El conteo sin filtro de 20.000 filas usó el operador `Count rows in contacts` y su p95 fue 0,78 ms. La última página con `OFFSET 19992` ordenó las 20.000 filas y tuvo 4,85 ms de mediana y 6,40 ms de p95 SQL. El detalle usó `PRIMARY` y su p95 SQL fue de 0,036 ms. Estos resultados justifican conservar el esquema y la semántica de paginación de la demo.
