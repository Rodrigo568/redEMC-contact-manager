Arquitectura y estándares
=========================

Contact Manager es un monolito modular con la interfaz y la API en el mismo origen. Apache sirve los recursos estáticos. PHP atiende las rutas y accede a MySQL por una conexión privada. La interfaz usa Bootstrap y jQuery.

```mermaid
flowchart TD
    UI[Vista HTML, Bootstrap y jQuery] -->|HTTP JSON| HTTP[Front controller y middleware]
    HTTP --> C[Controller]
    C --> S[Service]
    S --> V[Validator]
    S --> R[Contrato del repositorio]
    R -.-> P[Repositorio PDO]
    P --> DB[(MySQL)]
    HTTP --> L[LoggerInterface]
```

Responsabilidades e inyección de dependencias
---------------------------------------------

| Componente | Responsabilidad |
|---|---|
| Vista | Renderiza el formulario y el directorio. Actualiza la interfaz mediante AJAX. |
| Controlador | Interpreta la solicitud HTTP, llama al servicio y construye la respuesta. |
| Servicio | Coordina la validación y las operaciones de contactos. |
| Validador | Aplica las reglas de entrada y normalización. |
| Repositorio | Persiste y consulta contactos mediante el contrato `ContactRepository`. |
| Modelo y DTO | Representan el contacto persistido y los datos de entrada normalizados. |
| Middleware | Aplica cabeceras, maneja errores y registra la solicitud. |

MVC separa la interfaz, la entrega HTTP y el acceso a datos. El contrato del repositorio permite probar el servicio con un repositorio simulado y verificar PDO y MySQL en una suite de integración. Las dependencias se reciben por constructor y `HttpApplicationFactory` centraliza la composición de rutas, servicios y middleware. El router y las implementaciones PSR cubren las necesidades HTTP del monolito con una composición explícita.

El repositorio recibe una fábrica de PDO que se invoca al necesitar la conexión. Esto permite rechazar solicitudes inválidas antes de abrir MySQL. `ContactValidator` utiliza `intl` para NFC y `mbstring` para medir nombres en UTF-8. El controlador valida `page` antes de pasar la query original a `ContactSearchValidator`, que detecta parámetros repetidos y codificación inválida.

HTTP e interfaz
---------------

`public/index.php` conecta Monolog, la sonda de MySQL, el repositorio y los orígenes permitidos con `HttpApplicationFactory`. Diactoros implementa los mensajes PSR-7 y las factories PSR-17. Stratigility ejecuta el middleware PSR-15 y `SapiEmitter` emite la respuesta en Apache.

`HttpApplication` genera el Request ID antes de construir la solicitud. El middleware de logging envuelve al de cabeceras, que a su vez envuelve al manejador central de excepciones. Así se registran el estado final y la ruta reconocida, incluso cuando falla la solicitud. Los errores que ocurren fuera del manejador usan el mismo generador de respuestas, cabeceras y registro. [Política de respuestas HTTP](SECURITY.md#política-de-respuestas-http)

El router resuelve primero las rutas exactas y luego el patrón de un único segmento variable para `/api/contacts/{id}`. Devuelve `404` para rutas desconocidas y `405` con `Allow` si el método no está registrado. `/health` ejecuta `SELECT 1`. El controlador de archivos sirve `/`, `/docs` y `/docs/openapi.yaml` desde rutas fijas, sin conectar a MySQL. Swagger UI usa el YAML versionado con un servidor relativo al origen.

`ContactWriteRequest` comparte el control de origen y la lectura de JSON de POST y PUT. Apache corta cuerpos de más de 16 KiB y PHP mantiene el límite de 8 KiB para JSON. `DELETE` exige un cuerpo vacío. La API devuelve las fechas en RFC 3339 UTC.

jQuery realiza las solicitudes AJAX al mismo origen para registrar contactos, paginar y buscar sin recargar. Los módulos del directorio coordinan el filtro, la cancelación de consultas obsoletas y el renderizado. Los módulos de acciones de fila y campos comparten el tratamiento de los errores de alta y edición. El navegador presenta las fechas en la zona horaria de Uruguay. [Diseño de interacción](UX_DESIGN.md)

Persistencia e índices
----------------------

| Columna | Tipo | Restricciones |
|---|---|---|
| `id` | `INT UNSIGNED` | Clave primaria autoincremental |
| `name` | `VARCHAR(150)` | `NOT NULL` |
| `email` | `VARCHAR(254)` | `NOT NULL`, `UNIQUE uq_contacts_email` |
| `phone` | `VARCHAR(10)` | `NULL`, `UNIQUE uq_contacts_phone`, `CHECK chk_contacts_phone_format` |
| `created_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` |

El [esquema](../database/schema.sql) usa InnoDB y `utf8mb4_0900_as_ci`, insensible a mayúsculas y sensible a acentos. Los índices únicos hacen cumplir la unicidad ante escrituras concurrentes. El repositorio distingue el conflicto de email del de celular a partir del índice que identifica MySQL.

El celular se guarda como texto para conservar el cero inicial. El ancho permite que el `CHECK` detecte caracteres sobrantes. El índice único admite varios `NULL`. El modelo `Contact` es `readonly` y su fecha se hidrata como `DateTimeImmutable` en UTC.

PDO usa consultas preparadas nativas y enlaza los valores recibidos. El índice `idx_contacts_created_at_id` cubre el orden `created_at DESC, id DESC`. La paginación ejecuta el conteo y la lectura de filas en una transacción de solo lectura con aislamiento `REPEATABLE READ`, para compartir la misma instantánea de InnoDB.

La búsqueda comparte el predicado entre conteo y página. El repositorio enlaza el término por separado para nombre, email y celular y escapa `!`, `%` y `_` con `ESCAPE '!'`. Solo el nombre usa `COLLATE utf8mb4_0900_ai_ci` para buscar sin distinguir acentos.

El comodín inicial impide utilizar los índices de los campos como rangos de búsqueda. MySQL puede recorrer el índice de orden para encontrar las primeras coincidencias. El conteo exacto y el `OFFSET` profundo tienen un costo que aumenta con el volumen. En el benchmark local de 20.000 contactos, el p95 HTTP fue de hasta 9,59 ms. Para esta demo se conservaron las consultas y los índices existentes. [Mediciones y planes](TEST_PLAN.md#rendimiento-de-consultas)

Concurrencia en ediciones y bajas
---------------------------------

`ContactRepresentation` genera el `ETag` con SHA-256 sobre los bytes JSON del detalle. Al editar o eliminar, el repositorio busca por clave primaria con `SELECT ... FOR UPDATE`, compara la etiqueta de `If-Match` con la representación de la fila bloqueada y confirma el cambio en la misma transacción. La edición conserva el ID y la fecha original. Los índices únicos resuelven los conflictos entre contactos diferentes.

La huella identifica una representación. Si un contacto cambia y luego recupera el mismo contenido, recupera también su etiqueta. Cambiar la serialización puede invalidarla aunque se conserve la fila. Una columna de versión monotónica distinguiría revisiones de contenido idéntico a costa de una migración.

Entornos y estándares
---------------------

Docker Compose reúne Apache y MySQL para desarrollo y crea una base descartable en las pruebas de integración. El Dockerfile construye la imagen de Railway con la configuración de arranque, los recursos públicos, el contrato OpenAPI y las dependencias de ejecución. Las herramientas de desarrollo se instalan en la etapa de pruebas. La demo usa un servicio web y un servicio MySQL, con una cuenta de ejecución separada de la cuenta de esquema. [Procedimiento de despliegue](../README.md#despliegue-en-railway) · [Permisos MySQL](SECURITY.md#acceso-público-y-permisos)

Se usa tipado estricto y PHPDoc para contratos, excepciones y tipos que requieren precisión. Composer verifica el autoload PSR-4, PHP_CodeSniffer aplica PSR-12 y Monolog implementa PSR-3. PHPStan, PHP_CodeSniffer, PHPUnit y Playwright son herramientas de desarrollo. [Pruebas y controles de calidad](TEST_PLAN.md#controles-de-calidad)
