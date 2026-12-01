Contact Manager
===============

Prueba técnica de desarrollo web. Aplicación para registrar y consultar contactos, utilizando PHP, MySQL, HTML, CSS, Bootstrap y jQuery.

El proyecto está en desarrollo y ya dispone del esquema de contactos, su inicialización local, la base HTTP y la lógica de validación y servicio de contactos. Las funcionalidades y verificaciones previstas se encuentran en `docs/`.

Esquema local de contactos
--------------------------

Desde la raíz del repositorio, inicia el servicio MySQL de Docker Compose.

```sh
docker compose up -d --wait mysql
```

Con un volumen nuevo, MySQL ejecuta `database/schema.sql` durante el primer arranque. Para aplicar el esquema a un volumen ya inicializado, abre el cliente e introduce la contraseña del usuario local (`DB_PASSWORD` en Compose).

```sh
docker compose exec mysql sh -c \
    'exec mysql --user="$MYSQL_USER" --password --database="$MYSQL_DATABASE"'
```

En el cliente MySQL, aplica el archivo montado y consulta las restricciones, los tipos de datos y los índices.

```sql
SOURCE /docker-entrypoint-initdb.d/01-contacts.sql;
SHOW CREATE TABLE contacts\G
SHOW FULL COLUMNS FROM contacts;
SHOW INDEX FROM contacts;
```

`CREATE TABLE IF NOT EXISTS` permite reaplicar el archivo y conserva la definición y las filas de `contacts` si la tabla ya existe. Compara `SHOW CREATE TABLE` con `database/schema.sql` para verificar la definición instalada.

La verificación local con MySQL 8.4.13 cubrió el arranque con un directorio de datos vacío, la reaplicación del esquema con filas existentes, los índices, los conflictos de unicidad y el rechazo de teléfonos inválidos.

Comprobación manual de la base HTTP
----------------------------------

Desde la raíz, ejecuta el bloque con Docker Compose y Python 3. Usa un puerto local libre y el mismo script de smoke tests que ejecuta CI. El proyecto Compose separado permite comprobar la caída y recuperación de su servicio MySQL.

```sh
(
    set -e
    export PORT=18080 DB_HOST=mysql DB_PORT=3306 DB_DATABASE=contacts_http_check DB_USERNAME=http_check
    export DB_PASSWORD=local_http_check_password MYSQL_ROOT_PASSWORD=local_http_check_root_password
    trap 'docker compose -p contacts-http-check down' EXIT

    docker compose -p contacts-http-check up -d --build --wait
    python3 tests/Support/http_smoke.py ready --port 18080
    curl -si -H 'X-Request-ID: id-del-cliente' http://127.0.0.1:18080/health
    curl -si http://127.0.0.1:18080/no-route
    curl -si -X POST http://127.0.0.1:18080/health

    docker compose -p contacts-http-check stop mysql
    python3 tests/Support/http_smoke.py unavailable --port 18080
    curl -si http://127.0.0.1:18080/health
    docker compose -p contacts-http-check up -d --wait mysql
    python3 tests/Support/http_smoke.py ready --port 18080
    curl -si http://127.0.0.1:18080/health
    docker compose -p contacts-http-check logs --no-color app
)
```

La secuencia de `GET /health` es 200, 503 y 200. El 404 y el 405 devuelven JSON en español y el 405 incluye `Allow: GET`. Comprueba las cabeceras de seguridad y busca el valor de `X-Request-ID` en el registro JSON de cada solicitud.

Pruebas automatizadas
---------------------

Para ejecutar las pruebas unitarias del validador y el servicio de contactos desde la raíz del repositorio, usa la imagen PHP 8.4 con las extensiones `intl` y `mbstring`. La suite usa un repositorio simulado.

```sh
docker compose -f compose.test.yaml run --build --rm --no-deps -T tests composer test:unit
```

La suite unitaria completó 70 pruebas y 82 aserciones con PHP 8.4.28 y PHPUnit 13.4.8.

Desde la raíz del repositorio, ejecuta la suite PHPUnit de la base HTTP. Usa la composición de la aplicación y una sonda MySQL simulada.

```sh
docker compose -f compose.test.yaml run --build --rm --no-deps -T tests composer test:http
```

La suite HTTP completó 14 pruebas y 291 aserciones con PHP 8.4.28 y PHPUnit 13.4.8.

Para la suite de persistencia, el servicio `tests` invoca `composer test:integration` y su código de salida indica el resultado.

```sh
docker compose -f compose.test.yaml up --build --attach tests --exit-code-from tests
```

MySQL se inicia en memoria, en una red interna y sin publicar puertos. Aplica `database/schema.sql` al arrancar y cada prueba comienza con la tabla de contactos de ese entorno vacía. Para retirar los contenedores y la red de pruebas, ejecuta el siguiente comando.

```sh
docker compose -f compose.test.yaml down
```

La ejecución local con PHP 8.4.28, PHPUnit 13.4.8 y MySQL 8.4.13 completó 17 pruebas y 79 aserciones. El mismo resultado se obtuvo con dos órdenes aleatorios.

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
