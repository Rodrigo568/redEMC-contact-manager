Contact Manager
===============

Gestor de contactos desarrollado como prueba técnica para RedEMC. Permite registrar y consultar contactos persistidos en MySQL desde una interfaz web que actualiza el directorio sin recargar la página.

Entrega
-------

- [Aplicación desplegada en Railway](https://redemc-contact-manager-production.up.railway.app/)
- [Swagger UI](https://redemc-contact-manager-production.up.railway.app/docs)
- [Esquema SQL versionado](database/schema.sql)
- [Repositorio en GitHub](https://github.com/Rodrigo568/redEMC-contact-manager)

Despliegue en Railway
--------------------

El entorno `production` contiene el servicio `redEMC-contact-manager`, vinculado a `main` en GitHub, y un servicio MySQL con volumen persistente. Railway construye la aplicación con el [Dockerfile](Dockerfile) de la raíz. El dominio público apunta al puerto interno 8080 y la aplicación se conecta a MySQL por la red privada del proyecto.

**Reproducción**

- Creá un proyecto en Railway y agregá un servicio desde el repositorio GitHub con `main` como rama de despliegue. Railway detecta el Dockerfile de la raíz y ejecuta el arranque de Apache incluido en la imagen.
- Agregá MySQL en el mismo proyecto y entorno. Conservá su volumen persistente y usá el DNS interno del servicio. Reservá la exposición pública para el servicio web. [MySQL en Railway](https://docs.railway.com/databases/mysql) · [Red privada](https://docs.railway.com/networking/private-networking/how-it-works)
- Ejecutá el contenido de `database/schema.sql` en la base de MySQL. Podés hacerlo desde una interfaz web de administración de MySQL o conectarte con la CLI de Railway. Configurá la cuenta de ejecución con permisos mínimos. [Inicialización y permisos de MySQL](docs/SECURITY.md#mysql-en-railway)

En **Variables** del servicio web, configurá estos valores.

| Variable | Valor |
|---|---|
| `DB_HOST`, `DB_PORT` | DNS privado de MySQL y puerto interno del servicio, normalmente 3306. |
| `DB_DATABASE` | Base donde aplicaste el esquema. |
| `DB_USERNAME`, `DB_PASSWORD` | Cuenta dedicada con `SELECT` y `DELETE` sobre `contacts` e `INSERT` y `UPDATE` sobre `name`, `email` y `phone`. Guardá la contraseña en Railway. |
| `APP_ALLOWED_ORIGINS` | Origen HTTPS efectivo, sin la barra final. Si hay varios, separalos por comas. |
| `PORT` | El arranque lee esta variable. El despliegue actual usa el 8080 de la imagen. |

En **Settings → Networking → Public Networking**, generá un dominio con **Generate Domain** y apuntalo al puerto interno del servicio web. Si configurás un dominio distinto, actualizá `APP_ALLOWED_ORIGINS`. [Dominios en Railway](https://docs.railway.com/networking/public-networking)

Comprobá conectividad con `/health`. Para verificar la entrega completa, registrá un contacto ficticio desde la interfaz, comprobá que aparezca sin recargar y recargá la página para verificar la persistencia. [Verificación de cabeceras y logs](docs/SECURITY.md#verificación-del-dominio)

```sh
curl -fsS https://redemc-contact-manager-production.up.railway.app/health
```

Instalación local
-----------------

Las dependencias locales son Git y Docker. Recordá configurar `.env` según [`.env.example`](.env.example).

```sh
docker compose up -d --build --wait
```

- [Aplicación local](http://127.0.0.1:8080/)
- [Swagger UI local](http://127.0.0.1:8080/docs)
- [Disponibilidad de MySQL](http://127.0.0.1:8080/health)

MySQL aplica el esquema y crea la cuenta de ejecución al inicializar un volumen nuevo. Para detener los servicios y conservar los contactos, ejecutá `docker compose down`. [Administración de un volumen existente](docs/SECURITY.md#mysql-local)

Funcionalidades
---------------

- **Consigna.** Registro persistente en MySQL, validaciones con expresiones regulares, email y celular informado únicos, directorio actualizado mediante AJAX y paginación de ocho contactos. La interfaz es responsive y se prueba en Chromium, Firefox y WebKit.
- **Mejoras.** Búsqueda dinámica con debounce, edición y eliminación con `ETag` e `If-Match`, temas claro, oscuro y de sistema, confirmaciones y recuperación ante errores, y documentación interactiva con Swagger UI.

Stack
-----

PHP 8.4, Apache, MySQL y Composer. HTML, CSS, Bootstrap 5.3, JavaScript y jQuery. Docker Compose con MySQL 8.4 para desarrollo y pruebas, y GitHub Actions para CI.

Arquitectura
------------

Aplicación monolítica modular con MVC. Los controladores interpretan las solicitudes HTTP, los servicios coordinan la validación y las operaciones, y el repositorio implementa la persistencia con PDO. La composición central inyecta las dependencias. Se usan interfaces PSR para HTTP y logging. [Decisiones de arquitectura](docs/ARCHITECTURE.md)

Testing y calidad
-----------------

El proyecto de pruebas usa MySQL descartable y los pasos de integración y API se ejecutan en ese entorno. Ejecutá desde la raíz del repositorio.

```sh
test_compose() { docker compose --env-file /dev/null -f compose.test.yaml --profile api "$@"; }
test_compose run --build --rm --no-deps -T tests composer test:unit
test_compose run --rm --no-deps -T tests composer test:http
test_compose run --rm -T tests composer test:integration
test_compose run --build --rm -T api-tests composer test:api
test_compose run --rm --no-deps -T tests composer analyse
test_compose run --rm --no-deps -T tests composer lint:style
test_compose run --rm --no-deps -T tests composer dump-autoload --optimize --strict-psr
test_compose down --volumes
```

Con Node.js 24 y Docker iniciado, instalá las dependencias y los navegadores. En Linux, agregá `--with-deps` al comando de instalación de Playwright si faltan bibliotecas del sistema.

```sh
npm --prefix tests/Frontend ci
npm --prefix tests/Frontend exec -- playwright install chromium firefox webkit
npm --prefix tests/Frontend run test:unit
npm --prefix tests/Frontend run test:parity
npm --prefix tests/Frontend run test:e2e
```

La última verificación local completó 217 pruebas PHPUnit con 3.765 aserciones, 8 pruebas unitarias JavaScript, 70 casos de paridad y 78 pruebas E2E en escritorio y móvil. PHPStan pasó a nivel 10, y las verificaciones de PSR-4 y PSR-12 pasaron. GitHub Actions concentra las reglas de negocio en unidad, integración y API, y reserva E2E para los flujos de navegador. El benchmark local midió consultas secuenciales hasta 100.000 contactos ficticios. [Pruebas, CI y resultados de rendimiento](docs/TEST_PLAN.md)

Seguridad y limitaciones
------------------------

Las validaciones se aplican en el cliente y en el servidor. PDO usa consultas preparadas y la interfaz renderiza los datos como texto. La aplicación aplica CSP y cabeceras HTTP, usa una cuenta MySQL de permisos mínimos y controla las escrituras concurrentes con precondiciones HTTP. El CI audita dependencias y la imagen incorpora hardening de Apache, PHP y Docker.

La demo carece de autenticación y autorización. Cualquier visitante puede acceder al directorio y modificarlo. [Protecciones y riesgos residuales](docs/SECURITY.md)

Documentación técnica
---------------------

- [Especificación](docs/SPECIFICATION.md) con la consigna y las reglas de negocio.
- [Arquitectura](docs/ARCHITECTURE.md) con las responsabilidades, los patrones y las decisiones técnicas.
- [Casos de uso](docs/USE_CASES.md) con los recorridos y el diagrama de alta.
- [Diseño y accesibilidad](docs/UX_DESIGN.md) con las heurísticas y las verificaciones de interfaz.
- [Seguridad](docs/SECURITY.md) con hardening, permisos, auditorías y riesgos residuales.
- [Plan de pruebas](docs/TEST_PLAN.md) con comprobaciones manuales, calidad y rendimiento.
- [Contrato OpenAPI](docs/openapi.yaml) con las operaciones, los parámetros y las respuestas.
- [Esquema SQL](database/schema.sql) con la tabla, las restricciones y los índices.
