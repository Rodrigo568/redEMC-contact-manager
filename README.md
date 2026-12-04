Contact Manager
===============

Demo pública de una prueba técnica de desarrollo web con PHP, MySQL, HTML, CSS, Bootstrap y jQuery. Usá exclusivamente datos ficticios. Cualquier visitante puede consultar, buscar, registrar, editar y eliminar contactos sin autenticación ni autorización.

La interfaz usa jQuery y AJAX. El directorio muestra hasta ocho contactos por página, del más reciente al más antiguo.

Interfaz de contactos en local
------------------------------

Desde la raíz del repositorio, iniciá Apache y MySQL con Docker Compose. En un volumen nuevo se crean el esquema y la cuenta de ejecución con permisos mínimos.

```sh
docker compose up -d --build --wait
```

Registrá un contacto ficticio, buscalo y usá el menú de su fila para editarlo o eliminarlo. El menú **Tema** recuerda la elección en el navegador. Si configuraste `PORT` o `APP_ALLOWED_ORIGINS`, abrí la aplicación desde un origen permitido. [Interfaz local en el puerto 8080](http://127.0.0.1:8080/)

Para revisar la recuperación, usá la pestaña Network del navegador y bloqueá temporalmente `*/api/contacts?page=*` mientras registrás un contacto. Después del `201`, quitá el bloqueo y usá **Reintentar** en el directorio. En Network se puede comprobar que se repite el GET de la primera página. Para ejecutar esta comprobación con una base descartable, usá el entorno descrito en **Comprobación manual de la API de contactos**.

Los recursos de terceros se sirven desde el mismo origen. Las versiones, distribuciones y licencias figuran en `public/assets/third-party/README.md`.

Documentación interactiva de la API
-----------------------------------

Entrá en [Swagger UI local](http://127.0.0.1:8080/docs). En Railway, usá `/docs` en el dominio de la aplicación. La interfaz consulta la API en el mismo origen y carga el contrato versionado `docs/openapi.yaml` desde [`/docs/openapi.yaml`](http://127.0.0.1:8080/docs/openapi.yaml).

Try it out ejecuta solicitudes reales. Usá exclusivamente datos ficticios. Para editar o eliminar, ejecutá primero `GET /api/contacts/{id}` y pegá el valor de `ETag`, incluidas las comillas dobles, en el campo `If-Match` de `PUT` o `DELETE`. Después de editar, volvé a consultar el contacto antes de usar la etiqueta de nuevo.

Para probar contra una base aislada y descartable, levantá el perfil de navegador y abrí [la documentación en el puerto 18087](http://127.0.0.1:18087/docs).

```sh
export CONTACT_E2E_PORT=18087
docker compose --env-file /dev/null -p contacts-docs-check -f compose.test.yaml --profile e2e up -d --build --wait ui-app
```

Al terminar, retirá el entorno aislado. CI valida el contrato OpenAPI en el trabajo `http-tests`.

```sh
docker compose --env-file /dev/null -p contacts-docs-check -f compose.test.yaml --profile e2e down --volumes
```

Esquema local de contactos
--------------------------

Desde la raíz del repositorio, iniciá el servicio MySQL de Docker Compose.

```sh
docker compose up -d mysql
```

En el primer arranque, MySQL aplica `database/schema.sql` y la inicialización crea la cuenta indicada en `DB_USERNAME` y `DB_PASSWORD`. Cuando MySQL acepte conexiones, podés administrar un volumen existente abriendo una sesión local como `root` con la contraseña administrativa de ese volumen.

```sh
docker compose exec mysql sh -c \
    'exec mysql --protocol=SOCKET --user=root --password --database="$MYSQL_DATABASE"'
```

En el cliente MySQL, aplicá el archivo montado si hace falta y consultá las restricciones, los tipos y los índices.

```sql
SOURCE /docker-entrypoint-initdb.d/01-contacts.sql;
SHOW CREATE TABLE contacts\G
SHOW FULL COLUMNS FROM contacts;
SHOW INDEX FROM contacts;
```

`CREATE TABLE IF NOT EXISTS` permite reaplicar el archivo y conserva la definición y las filas de `contacts` si la tabla ya existe. Compara `SHOW CREATE TABLE` con `database/schema.sql` para verificar la definición instalada.

Permisos en un volumen local existente
-------------------------------------

La inicialización de MySQL se ejecuta únicamente al crear el volumen. Para acotar los permisos de la cuenta de ejecución anterior, usá la sesión administrativa del apartado anterior.

El ejemplo usa la cuenta `'app'@'%'` y la base `contacts`. Confirmá primero la cuenta y el alcance de su concesión anterior con `SHOW GRANTS`. Aplicá el `REVOKE` del ejemplo únicamente si aparece la concesión general sobre ese esquema. Si la aplicación usaba una cuenta administrativa o compartida, creá una cuenta dedicada siguiendo el procedimiento de Railway.

```sql
SHOW GRANTS FOR 'app'@'%';
GRANT SELECT, DELETE, INSERT (name, email, phone), UPDATE (name, email, phone)
    ON `contacts`.contacts TO 'app'@'%';
REVOKE ALL PRIVILEGES ON `contacts`.* FROM 'app'@'%';
SHOW GRANTS FOR 'app'@'%';
```

Si cambiaste el nombre del esquema, usá el objeto de tabla real en el `GRANT` y el alcance exacto que muestra `SHOW GRANTS` en el `REVOKE`. Estos cambios afectan solo los permisos. Conservá el volumen y arrancá la aplicación con `docker compose up -d --build --wait`.

Comprobación manual de la base HTTP
----------------------------------

Desde la raíz, ejecutá el bloque con Docker Compose y Python 3. Usa un puerto local libre, un proyecto aislado con MySQL en memoria y el mismo script de smoke tests que ejecuta CI.

```sh
(
    set -e
    export CONTACT_E2E_PORT=18080
    http_check() {
        docker compose --env-file /dev/null -p "contacts-http-check-$$" \
            -f compose.test.yaml --profile e2e "$@"
    }
    trap 'http_check down' EXIT

    http_check up -d --build --wait ui-app
    http_check exec -T ui-app apache2ctl -t
    python3 tests/Support/http_smoke.py ready --port "$CONTACT_E2E_PORT"

    http_check stop mysql-test
    python3 tests/Support/http_smoke.py unavailable --port "$CONTACT_E2E_PORT"
    http_check up -d --wait mysql-test
    python3 tests/Support/http_smoke.py ready --port "$CONTACT_E2E_PORT"
)
```

La secuencia de `GET /health` es 200, 503 y 200. El smoke test también verifica que Apache rechace `TRACE`, que las rutas internas no entreguen archivos y que el CSS tenga `nosniff`. Prueba POST y PUT con 16.384 y 16.385 bytes mediante `Content-Length` y transferencia por bloques. El primer tamaño recibe el `413` JSON de la API porque supera sus 8 KiB. Al superar el límite de 16 KiB, Apache puede responder directamente en HTML y sin Request ID.

Orígenes permitidos
-------------------

`APP_ALLOWED_ORIGINS` contiene orígenes HTTP completos separados por comas. Escribe el esquema y el host en minúsculas, incluye el puerto cuando difiera del predeterminado para el esquema y omite la barra final. Docker Compose admite por defecto `localhost` y `127.0.0.1` con el puerto publicado por `PORT`. Puedes reemplazar la lista en `.env`.

En Railway, definí `APP_ALLOWED_ORIGINS` con el origen HTTPS público efectivo, por ejemplo `https://contactos.example.com`. Si hay varios orígenes permitidos, enumeralos explícitamente. Una lista vacía rechaza las escrituras que incluyan `Origin`. Las solicitudes sin esa cabecera, como las de curl, siguen admitidas. La comparación usa la lista configurada e ignora `Host` y `X-Forwarded-*`. Este control se aplica al origen de la solicitud y la demo sigue siendo pública. [Variables de Railway](https://docs.railway.com/variables)

Inicialización del esquema en Railway
-------------------------------------

Antes de desplegar, confirmá que el entorno de destino usa MySQL 8.4 y contiene exclusivamente contactos ficticios. Conservá el volumen y mantené MySQL en la red privada, sin TCP Proxy público. Desde la raíz del repositorio, con el proyecto enlazado a la CLI de Railway y el cliente `mysql` instalado, abrí una sesión administrativa por túnel SSH. Sustituí `MySQL` y `production` según el servicio y el entorno. [MySQL en Railway](https://docs.railway.com/databases/mysql) · [CLI de Railway](https://docs.railway.com/cli/connect)

```sh
railway connect MySQL --environment production --ssh
```

En el cliente, confirmá la base activa y la versión antes de aplicar el esquema. Revisá luego la definición, los índices y el cotejamiento.

```sql
SELECT DATABASE(), VERSION();
SOURCE database/schema.sql;
SHOW CREATE TABLE contacts\G
SHOW INDEX FROM contacts;
SHOW FULL COLUMNS FROM contacts;
```

`CREATE TABLE IF NOT EXISTS` conserva los datos y la definición de una tabla existente. Si la definición difiere del archivo, prepara una migración revisada antes de habilitar la API. [Manual de MySQL](https://dev.mysql.com/doc/refman/8.4/en/create-table.html)

Prepará la cuenta de ejecución antes de publicar el CRUD completo. Desde la sesión administrativa, elegí un nombre de cuenta nuevo y reemplazá `contact_db` por el resultado de `SELECT DATABASE()`. MySQL muestra la contraseña generada en la respuesta de `CREATE USER`. Guardala directamente en `DB_PASSWORD` del servicio de aplicación.

```sql
CREATE USER 'contact_runtime'@'%' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, DELETE, INSERT (name, email, phone), UPDATE (name, email, phone)
    ON `contact_db`.contacts TO 'contact_runtime'@'%';
SHOW GRANTS FOR 'contact_runtime'@'%';
```

En el servicio PHP, configurá `DB_HOST` con el DNS privado de MySQL, `DB_PORT` con su puerto interno, `DB_DATABASE` con el esquema y `DB_USERNAME` con la cuenta nueva. Configurá también `APP_ALLOWED_ORIGINS` para el origen HTTPS. Las credenciales administrativas quedan en el servicio de MySQL y en el canal de administración autorizado. [Red privada de Railway](https://docs.railway.com/networking/private-networking/how-it-works) · [Permisos MySQL](https://dev.mysql.com/doc/refman/8.4/en/grant.html)

Para comprobar la cuenta de ejecución, abrí una consola en el servicio de MySQL y usá el cliente con su contraseña. Ajustá el puerto y el esquema si difieren del ejemplo.

```sh
railway ssh --service MySQL --environment production
```

```sh
mysql --protocol=TCP --host=127.0.0.1 --port=3306 \
    --user=contact_runtime --password --database=contact_db \
    --execute='SELECT CURRENT_USER(); SHOW GRANTS; SELECT 1 FROM contacts LIMIT 0;'
```

`SHOW GRANTS` debe limitarse a los permisos de tabla y columnas del ejemplo, además de `USAGE`. Después del despliegue, comprobá además el CRUD con la aplicación. `/health` ejecuta `SELECT 1`, que solo confirma conectividad. [Railway SSH](https://docs.railway.com/cli/ssh)

Lista de cierre y despliegue
---------------------------

- [ ] Verificar las suites y las auditorías de las dependencias del PR. Revisar el escaneo de la imagen que se publicará, incluida su arquitectura y las correcciones disponibles.
- [ ] Confirmar que la base contiene exclusivamente datos ficticios. Mantener el volumen y preparar la cuenta de ejecución de mínimo privilegio antes del despliegue. Si Railway despliega al integrar a `main`, completar estos pasos antes del merge.
- [ ] Tras el merge, retirar del servicio PHP `APP_CONTACT_MANAGEMENT_ENABLED`, `APP_ENV` y `APP_DEBUG` si todavía están configuradas. El código actual ya no las lee. Conservar `APP_ALLOWED_ORIGINS`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` y el `PORT` que usa Railway.
- [ ] Verificar `/health`, búsqueda y CRUD con un contacto ficticio. Revisar redirección HTTPS, cabeceras, HSTS y privacidad de los logs HTTP con los [comandos de verificación](docs/SECURITY.md).

Gestión individual de contactos
-------------------------------

La edición y eliminación están disponibles al iniciar el Compose habitual. El siguiente bloque comprueba también la API con datos ficticios, MySQL en memoria y un proyecto Compose aislado. Requiere Docker Compose, curl y Python 3. El entorno se retira al terminar.

```sh
(
    set -eu
    export CONTACT_E2E_PORT=18089
    stack() {
        docker compose --env-file /dev/null -p "contacts-item-check-$$" \
            -f compose.test.yaml --profile e2e "$@"
    }
    trap 'stack down' EXIT
    stack up -d --build --wait ui-app
    api="http://127.0.0.1:$CONTACT_E2E_PORT/api/contacts"
    json='Content-Type: application/json'

    id=$(curl -fsS -H "$json" \
        -d '{"name":"José Peña","email":"jose@example.invalid","phone":"091234567"}' "$api" | \
        python3 -c 'import json, sys; print(json.load(sys.stdin)["id"])')
    curl -fsS -w '\n' -H "$json" \
        -d '{"name":"Ana Pérez","email":"ana@example.invalid","phone":"099876543"}' "$api"
    item="$api/$id"

    tag() {
        curl -fsS -D - -o /dev/null "$item" | awk 'tolower($1) == "etag:" { sub(/\r$/, "", $2); print $2 }'
    }
    show() { curl -si -w '\n' "$@"; }
    show "$item"                                                      # 200 con ETag
    initial=$(tag)
    show -X DELETE "$item"                                            # 428 sin If-Match
    show -X DELETE -H 'If-Match: *' "$item"                            # 400 formato inválido
    show -X PUT -H "$json" -H "If-Match: $initial" \
        -d '{"name":"José Peña","email":"ana@example.invalid"}' "$item"  # 409 email
    show -X PUT -H "$json" -H "If-Match: $initial" \
        -d '{"name":"José Peña","email":"jose@example.invalid","phone":"099876543"}' "$item" # 409 celular
    show -X PUT -H "$json" -H "If-Match: $initial" \
        -d '{"name":"José Peña Vidal","email":"jose@example.invalid"}' "$item" # 200
    show -X DELETE -H "If-Match: $initial" "$item"                      # 412 etiqueta obsoleta
    latest=$(tag)
    show -X DELETE -H "If-Match: $latest" "$item"                       # 204 sin cuerpo
    show "$item"                                                      # 404
)
```

Comprobación manual de la API de contactos
-----------------------------------------

Desde la raíz del repositorio, ejecuta el bloque con Docker Compose, Python 3 y curl. Usa un proyecto con MySQL en memoria y el puerto local 18082. Cada respuesta muestra el estado HTTP, `X-Request-ID`, las cabeceras de seguridad y `Cache-Control: no-store`.

```sh
(
    set -e
    export PORT=18082 DB_HOST=mysql DB_PORT=3306 DB_DATABASE=contacts_api_check DB_USERNAME=contacts_api_check
    export DB_PASSWORD=local_api_check_password MYSQL_ROOT_PASSWORD=local_api_check_root_password
    origin="http://127.0.0.1:$PORT"
    export APP_ALLOWED_ORIGINS="$origin"
    contacts="$origin/api/contacts"

    api_compose() {
        docker compose --env-file /dev/null -p "contacts-api-check-$$" -f compose.yaml -f - "$@" <<'YAML'
services:
  mysql:
    volumes:
      - type: tmpfs
        target: /var/lib/mysql
volumes: !reset {}
YAML
    }

    trap 'api_compose down' EXIT
    api_compose up -d --build --wait

    post_json() {
        curl -si -H 'Content-Type: application/json; charset=UTF-8' --data-binary "$1" "$contacts"
    }

    # Alta 201, listado 200 y página vacía 200.
    curl -si -H "Origin: $origin" -H 'Content-Type: application/json' \
        --data-binary '{"name":"Contacto de prueba","email":"DEMO@example.invalid","phone":"091234567"}' "$contacts"
    curl -si "$contacts?page=1"
    curl -si "$contacts?page=2"

    # Coincidencia por nombre sin tilde, caracteres de LIKE literales y filtro inválido.
    post_json '{"name":"José Peña","email":"demo%_+tag@example.invalid"}'
    curl -siG --data-urlencode 'search=JOSE PENA' "$contacts"
    curl -siG --data-urlencode 'search=%_+' "$contacts"
    curl -si "$contacts?search=Jose&search=Pena"

    # Duplicados 409 por email y teléfono.
    post_json '{"name":"Otro contacto","email":"demo@example.invalid"}'
    post_json '{"name":"Otro contacto","email":"otro@example.invalid","phone":"091234567"}'

    # Validación 422, JSON inválido 400, página inválida 400 y tipo no admitido 415.
    post_json '{"name":"123","email":false,"phone":"09"}'
    post_json '{'
    curl -si "$contacts?page=01"
    curl -si -H 'Content-Type: text/plain' --data-binary '{}' "$contacts"

    # Origen ajeno 403 y cuerpo demasiado grande 413.
    curl -si -H 'Origin: https://ajeno.example' -H 'Content-Type: application/json' --data-binary '{}' "$contacts"
    python3 -c 'print(" " * 8193, end="")' | \
        curl -si --http1.1 -H 'Content-Type: application/json' -H 'Transfer-Encoding: chunked' \
            --data-binary @- "$contacts"

    # Con MySQL detenido, una entrada inválida conserva su 422 y un listado válido recibe 500.
    api_compose stop mysql
    post_json '{}'
    curl -si "$contacts"
)
```

Pruebas automatizadas
---------------------

Las auditorías de dependencias también se pueden ejecutar desde la raíz con Docker Compose y Node.js 24.

```sh
docker compose --profile tools run --build --rm --no-deps -T tools composer audit --locked
npm --prefix tests/Frontend audit --package-lock-only
```

La [revisión de seguridad](docs/SECURITY.md) describe los avisos de la imagen, la verificación de los recursos frontend locales y el escaneo manual con Trivy.

Para revisar el código PHP de la aplicación y de las pruebas, ejecutá estos comandos desde la raíz. PHPStan usa el nivel 10 definido en `phpstan.neon.dist`, PHP_CodeSniffer comprueba PSR-12 y Composer verifica la correspondencia entre clases y rutas según PSR-4. Los tres controles se ejecutan en el entorno de testing con PHP 8.4 y sin arrancar MySQL.

```sh
docker compose -f compose.test.yaml run --build --rm --no-deps -T tests composer analyse
docker compose -f compose.test.yaml run --rm --no-deps -T tests composer lint:style
docker compose -f compose.test.yaml run --rm --no-deps -T tests composer dump-autoload --optimize --strict-psr
```

Para ejecutar las pruebas unitarias del validador y el servicio de contactos desde la raíz del repositorio, usa la imagen PHP 8.4 con las extensiones `intl` y `mbstring`. La suite usa un repositorio simulado.

```sh
docker compose -f compose.test.yaml run --build --rm --no-deps -T tests composer test:unit
```

La suite unitaria completó 97 pruebas y 134 aserciones con PHP 8.4.28 y PHPUnit 13.4.8.

Desde la raíz del repositorio, ejecuta la suite PHPUnit de la base HTTP. Usa la composición de la aplicación y una sonda MySQL simulada.

```sh
docker compose -f compose.test.yaml run --build --rm --no-deps -T tests composer test:http
```

La suite HTTP completó 18 pruebas y 403 aserciones con PHP 8.4.28 y PHPUnit 13.4.8.

Para la suite de persistencia, el servicio `tests` invoca `composer test:integration` y su código de salida indica el resultado.

```sh
docker compose -f compose.test.yaml up --build --attach tests --exit-code-from tests
```

MySQL se inicia en memoria, en una red interna y sin publicar puertos. Aplica `database/schema.sql` al arrancar y cada prueba comienza con la tabla de contactos de ese entorno vacía. Para retirar los contenedores y la red de pruebas, ejecuta el siguiente comando.

```sh
docker compose -f compose.test.yaml down
```

La ejecución local con PHP 8.4.28, PHPUnit 13.4.8 y MySQL 8.4.13 completó 26 pruebas y 147 aserciones.

La suite de la API pasa por Apache y PHP reales, y comprueba las filas en MySQL. El perfil `api` usa el esquema de producción en una base en memoria sin puertos publicados. Un segundo Apache apunta a un MySQL inaccesible para probar los rechazos tempranos y el error 500. El proyecto de pruebas tiene un volumen propio para capturar y verificar los logs.

```sh
(
    api_suite() { docker compose -p redemc-contact-api-test -f compose.test.yaml --profile api "$@"; }
    trap 'api_suite down --volumes' EXIT
    api_suite up --build --attach api-tests --exit-code-from api-tests api-tests
)
```

Con PHP 8.4.28, PHPUnit 13.4.8 y MySQL 8.4.13, la suite de la API completó 76 pruebas y 3081 aserciones. Las cuatro suites completaron 217 pruebas y 3765 aserciones.

Pruebas del frontend en macOS
-----------------------------

Con Node.js 24 LTS y Docker Desktop iniciado, ejecutá estos comandos desde la raíz del repositorio.

```sh
npm --prefix tests/Frontend ci
npm --prefix tests/Frontend exec -- playwright install chromium firefox webkit
npm --prefix tests/Frontend run test:unit
npm --prefix tests/Frontend run test:parity
npm --prefix tests/Frontend run test:e2e
```

Las pruebas de paridad comparan los validadores reales de JavaScript y PHP en 70 casos. Playwright corre en el host. El comando E2E levanta un proyecto Compose propio con Apache en `127.0.0.1:18084` y MySQL en memoria, aplica el esquema al iniciar y retira el entorno al terminar. Si el puerto está ocupado, elegí otro con `CONTACT_E2E_PORT`. Para ejecutar un solo navegador con ambos tamaños, pasá sus dos proyectos.

```sh
CONTACT_E2E_PORT=18086 npm --prefix tests/Frontend run test:e2e -- --project=webkit --project=webkit-mobile
```

Ante un fallo, revisá las trazas y capturas en `tests/Frontend/test-results/` y los logs del entorno en `compose.log` dentro del mismo directorio. Playwright genera el informe HTML en `tests/Frontend/playwright-report/`. En GitHub Actions se adjuntan esos archivos cuando falla el trabajo del navegador.

Playwright se fija en `1.64.1` por un cierre del proceso de Firefox al ejecutar axe con el navegador incluido en `1.65.x`. El comando usa un directorio temporal para los datos del navegador en macOS. [Incidencia de Playwright](https://github.com/microsoft/playwright/issues/44135)

Para revisar el buscador en un navegador sin usar la base de desarrollo, levantá la aplicación con el perfil `e2e`. El esquema se aplica al iniciar MySQL en memoria. Abrí `http://127.0.0.1:18087`, registrá un contacto ficticio como José Peña y buscá `pena`.

```sh
export CONTACT_E2E_PORT=18087
docker compose --env-file /dev/null -f compose.test.yaml -p contacts-search-check --profile e2e up -d --build --wait ui-app
```

Cuando termines, retirás el entorno con este comando.

```sh
docker compose --env-file /dev/null -f compose.test.yaml -p contacts-search-check --profile e2e down
```

Verificación local del repositorio
----------------------------------

Ejecuta el bloque desde la raíz del repositorio. Compose usa un proyecto separado, credenciales de ejemplo y un directorio MySQL en memoria. PHP invoca el repositorio desde la imagen de la aplicación y los contenedores de la comprobación se detienen al terminar.

```sh
(
    set -e
    export DB_HOST=mysql DB_PORT=3306 DB_DATABASE=contacts_check DB_USERNAME=contacts_check
    export DB_PASSWORD=local_check_password MYSQL_ROOT_PASSWORD=local_check_root_password
    check_override=$(mktemp)

    check_compose() {
        docker compose -p "contacts-check-$$" -f compose.yaml -f "$check_override" "$@"
    }

    cleanup_check() {
        check_compose down --rmi local
        rm -f "$check_override"
    }

    cat > "$check_override" <<'YAML'
services:
  mysql:
    volumes:
      - type: tmpfs
        target: /var/lib/mysql
volumes: !reset {}
YAML

    trap cleanup_check EXIT
    check_compose up -d --wait mysql
    check_compose run --build --rm --no-deps -T app php <<'PHP'
<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Repository\PdoContactRepository;

require '/app/vendor/autoload.php';

$repository = new PdoContactRepository(Connection::fromEnvironment());
$contact = $repository->create('María Núñez', 'prueba1@example.invalid', '091234567');
printf("Alta %d en %s con teléfono %s\n", $contact->id, $contact->createdAt->format(DATE_ATOM), $contact->phone);

for ($number = 2; $number <= 9; $number++) {
    $repository->create('Contacto de prueba', "prueba{$number}@example.invalid");
}

foreach ([1, 2, 3] as $page) {
    $result = $repository->paginate($page);
    printf("Página %d con %d de %d contactos\n", $page, count($result['contacts']), $result['total']);
}

foreach ([['PRUEBA1@example.invalid', null], ['otro@example.invalid', '091234567']] as [$email, $phone]) {
    try {
        $repository->create('Contacto de prueba', $email, $phone);
        throw new RuntimeException('Se esperaba un conflicto de unicidad.');
    } catch (DuplicateEmailException | DuplicatePhoneException $exception) {
        echo $exception::class, PHP_EOL;
    }
}
PHP
)
```

La salida debe mostrar una fecha con zona `+00:00`, ocho filas en la primera página, una en la segunda y cero en la tercera, siempre con un total de nueve contactos. Los dos últimos intentos deben mostrar `DuplicateEmailException` y `DuplicatePhoneException`, respectivamente.

Con PHP 8.4.28 y MySQL 8.4.13 también se comprobaron páginas inválidas y `PHP_INT_MAX`, la reversión del alta si falla la relectura y la consistencia de la página durante un alta concurrente.
