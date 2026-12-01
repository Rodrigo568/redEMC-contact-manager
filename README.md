Contact Manager
===============

Prueba técnica de desarrollo web. Aplicación para registrar y consultar contactos, utilizando PHP, MySQL, HTML, CSS, Bootstrap y jQuery.

**Estado:** proyecto en desarrollo. El esquema de contactos y su inicialización local están disponibles. Las funcionalidades y verificaciones previstas se encuentran en `docs/`.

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
