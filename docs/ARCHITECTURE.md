# Arquitectura y estándares

Estado: diseño que se pensó, sujeto a validación durante la implementación.

Se utilizará una aplicación monolítica modular, con frontend y API en el mismo origen, PHP 8.4, Composer, Apache, MySQL 8.4, Bootstrap 5 y jQuery. Un repositorio y dos servicios de despliegue: aplicación y MySQL. El acceso a MySQL será privado en Railway.

```mermaid
flowchart TD
    UI[Vista HTML Bootstrap jQuery] -->|HTTP JSON| HTTP[Front Controller y Middleware]
    HTTP --> C[Controller]
    C --> S[Service]
    S --> V[Validator]
    S --> R[Repository Interface]
    R -.-> P[PDO Repository]
    P --> DB[(MySQL)]
    HTTP --> L[LoggerInterface]
```

## Responsabilidades

| Componente  | Responsabilidad                                                               |
| ----------- | ----------------------------------------------------------------------------- |
| Vista       | Presentación y renderizado seguro con jQuery; actualización por AJAX.         |
| Controller  | Interpretación de solicitudes, invocación del servicio y respuestas HTTP.     |
| Service     | Reglas de negocio y coordinación de la operación.                             |
| Validator   | Validación y normalización de datos.                                          |
| Repository  | Contrato de persistencia e implementación mediante PDO parametrizado.         |
| Model y DTO | Representación tipada de contactos y datos de entrada cuando aporte claridad. |
| Middleware  | Identificación de solicitudes, logging, errores y seguridad.                  |

Dependencias mediante constructor y composición centralizada. Se aplicará SOLID de forma proporcional: una responsabilidad por componente, contratos pequeños y dependencias sobre interfaces cuando permitan sustitución o testing. Evitar interfaces y capas sin utilidad concreta.

Validación de contactos
-----------------------

`ContactValidator` valida todos los campos del alta y la edición y devuelve un DTO de solo lectura. Usa `intl` para normalizar el nombre a NFC y `mbstring` para medir su longitud en UTF-8. Si hay datos inválidos, `ContactValidationException` reúne los mensajes públicos en español por campo y conserva un diagnóstico fijo en inglés.

`ContactService` recibe el contrato `ContactRepository` por constructor y solicita el alta una vez validado el DTO. También delega la paginación en el repositorio. La composición HTTP entrega una fábrica de PDO a `PdoContactRepository`, que la invoca en la primera operación de persistencia.

El controlador valida primero `page` y entrega la query original a `ContactSearchValidator` para detectar repeticiones y codificaciones inválidas antes de que se pierdan al interpretar los parámetros. El validador devuelve el término normalizado o `null`. `ContactService` lo pasa al repositorio. Un rechazo de la entrada se resuelve antes de invocar la fábrica de PDO.

En el navegador, `contact-search.js` valida y normaliza el término, `contact-api.js` envía la consulta AJAX y `contacts.js` coordina el filtro, la página y el renderizado. La vista invalida la consulta anterior desde que cambia el término. `confirmation.js` controla el plazo, la pausa y el cierre de las confirmaciones en el formulario.

Base HTTP
---------

`public/index.php` conecta Monolog, la sonda MySQL, el repositorio de contactos y los orígenes admitidos con `HttpApplicationFactory`, que compone las factories, las rutas y la cola de middleware. La suite HTTP usa la misma composición con una sonda y un repositorio simulados. Diactoros construye la solicitud PSR-7 y las respuestas mediante factories PSR-17. Stratigility ejecuta la cola PSR-15 y `SapiEmitter` emite la respuesta final en Apache.

`HttpApplication` genera el Request ID antes de construir la solicitud y comparte el contexto con la cola. El middleware de registro envuelve al de cabeceras, que a su vez envuelve al manejador central de excepciones. Al regresar del router, la respuesta recibe primero las cabeceras y luego se registra su estado final. Los fallos al preparar la solicitud o fuera del manejador usan el mismo generador de errores, las mismas cabeceras y el mismo registro.

El router resuelve rutas exactas por método y devuelve 404 para rutas desconocidas o 405 con `Allow` cuando la ruta existe. `GET /` sirve la vista de contactos desde `src/View/contacts.html`, sin abrir una conexión a MySQL. Apache entrega los estilos, scripts y demás recursos desde `public/assets/`. La sonda de `GET /health` abre la conexión al atender la solicitud y ejecuta `SELECT 1`. `ContactController` atiende `GET` y `POST /api/contacts`, verifica la entrada HTTP antes de invocar al servicio y serializa los contactos con fechas RFC 3339 en UTC. Usa `ErrorResponder` para los rechazos esperados.

La composición registra siempre el recurso individual. El router busca primero la ruta exacta, luego un prefijo registrado con un único segmento final variable. Envía el segmento como atributo PSR-7 al controlador y registra la plantilla de la ruta. `ContactWriteRequest` comparte la lectura acotada de JSON y el control de origen entre el alta y la gestión individual.

`GET /docs` entrega la vista de Swagger UI y `GET /docs/openapi.yaml` sirve el archivo versionado. Ambas rutas usan el mismo controlador de archivos que `GET /`, con rutas de archivo fijas, y no abren una conexión a MySQL. La imagen de producción incorpora el contrato y los recursos locales de Swagger UI. El servidor declarado en OpenAPI es relativo al origen.

Apache limita el cuerpo HTTP a 16 KiB. PHP mantiene el límite de 8 KiB para JSON y lee el cuerpo desde `php://input`, con el procesamiento automático de formularios y archivos desactivado. Las respuestas de Apache, incluidos los rechazos de infraestructura, pueden quedar fuera del contrato de errores de PHP.

En el navegador, `contact-menu.js` maneja el menú de fila y `contact-actions.js` el diálogo y su estado. `contact-fields.js` comparte la presentación de errores del registro y la edición. El módulo de API envía la etiqueta recibida del detalle, y el directorio reutiliza su mecanismo de cancelación y renovación de páginas después de una escritura.

Modelo de datos
---------------

| Columna      | Tipo           | Restricciones                                                         |
| ------------ | -------------- | --------------------------------------------------------------------- |
| `id`         | `INT UNSIGNED` | Clave primaria autoincremental                                        |
| `name`       | `VARCHAR(150)` | `NOT NULL`                                                            |
| `email`      | `VARCHAR(254)` | `NOT NULL`, `UNIQUE uq_contacts_email`                                |
| `phone`      | `VARCHAR(10)`  | `NULL`, `UNIQUE uq_contacts_phone`, `CHECK chk_contacts_phone_format` |
| `created_at` | `TIMESTAMP`    | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP`                              |

`database/schema.sql` define la tabla `contacts` con InnoDB, `utf8mb4` y la collation `utf8mb4_0900_as_ci`, insensible a mayúsculas y sensible a acentos. Los índices únicos garantizan la unicidad incluso con inserciones concurrentes. El repositorio usa el nombre del índice informado por MySQL para distinguir `DuplicateEmailException` de `DuplicatePhoneException`.

El teléfono se guarda como texto para conservar el cero inicial y el índice único admite varios `NULL`. El `CHECK` exige exactamente nueve dígitos ASCII con prefijo `09` para cualquier teléfono informado. El ancho de diez caracteres permite que la restricción detecte un espacio sobrante.

El índice `idx_contacts_created_at_id` cubre el orden `created_at DESC, id DESC`. El repositorio lee el total y las filas de cada página en una transacción de solo lectura con aislamiento `REPEATABLE READ` de InnoDB para compartir una instantánea.

Cuando se informa `search`, el conteo y la consulta paginada comparten el predicado y los parámetros. `PdoContactRepository` enlaza el patrón con marcadores distintos para nombre, email y celular. Usa `ESCAPE '!'` y escapa `!`, `%` y `_` en el término antes de agregar los comodines exteriores. Solo el predicado de `name` usa `COLLATE utf8mb4_0900_ai_ci`. La definición de columnas, las collations de email y celular y las restricciones de unicidad se mantienen.

El modelo `Contact` es `readonly` y el repositorio usa `DateTimeImmutable` en UTC para hidratar la fecha de creación.

`ContactRepresentation` codifica el JSON individual y genera su huella SHA-256. El `ETag` del `GET` es esa huella entre comillas dobles. En cada escritura el repositorio lee por clave primaria con `SELECT ... FOR UPDATE`, comprueba la huella de la fila bloqueada y aplica y confirma el cambio dentro de la misma transacción. El `PUT` conserva el ID y la fecha original. El índice único de MySQL resuelve los conflictos entre registros diferentes.

La huella representa contenido, no historial. Si un contacto cambia y vuelve exactamente a la representación que leyó el cliente, recupera la misma etiqueta. Cambiar la serialización también puede invalidar etiquetas aunque la fila conserve los mismos datos. Una columna de versión monotónica permitiría distinguir revisiones con contenido idéntico y requeriría migrar el esquema.

Compose crea la cuenta de ejecución al inicializar el volumen, después de aplicar el esquema con la cuenta administrativa. La cuenta de ejecución tiene `SELECT` y `DELETE` sobre `contacts`, e `INSERT` y `UPDATE` sobre `name`, `email` y `phone`. Los perfiles de API y navegador usan la misma inicialización de permisos. Las credenciales administrativas quedan fuera del servicio PHP.

## Estándares y calidad

- PSR-1 y PSR-12 para estilo; PSR-4 para autoloading; PSR-3 para logging mediante Monolog.
- PSR-7, PSR-15 y PSR-17 para mensajes HTTP, handlers, middleware y factories.
- Tipado estricto, nombres en inglés, PHPDoc para contratos, excepciones y tipos no expresables directamente. Evitar comentarios redundantes.
- PHPStan a nivel 10, PHP_CodeSniffer y PHPUnit son dependencias de desarrollo. Playwright cubre los flujos de usuario. Las dependencias se fijan en los lockfiles y se auditan en CI.
- OpenAPI como contrato de API; Swagger UI como visualización del mismo documento, sin duplicar la especificación en atributos PHP.

## Decisiones y límites

MVC con Service y Repository en lugar de un framework completo: facilita probar reglas de negocio y persistencia de manera independiente, a cambio de más componentes. No implementar un framework HTTP propio completo.

La búsqueda parcial con comodín inicial no permite un recorrido por rango en los índices de los campos de búsqueda. Con 20.000 contactos de prueba, MySQL recorrió la tabla para el conteo filtrado y usó el índice de orden para obtener las primeras ocho coincidencias. En la última página sin filtro eligió recorrer y ordenar la tabla. El p95 HTTP fue de hasta 9,59 ms en ese conjunto local. Las mediciones respaldan conservar las consultas y los índices actuales para la demo. [Metodología y resultados](TEST_PLAN.md#rendimiento-de-consultas)

La demo pública permite realizar todas las operaciones de contactos sin autenticación ni autorización. Se reserva a datos ficticios. Para trabajar con datos reales hace falta incorporar autenticación y aplicar autorización por contacto y operación antes de acceder al repositorio.

Docker Compose para desarrollo y pruebas; Dockerfile para Railway. CI con GitHub Actions y despliegue desde main tras verificaciones. No se necesitan varios repositorios ni servicios de frontend independientes.

La etapa de construcción instala dependencias con Composer. La imagen de producción copia las dependencias de ejecución, el código y los recursos públicos. Conserva Apache, PHP y las extensiones necesarias. Las herramientas de desarrollo se quedan en las etapas de construcción y pruebas, o se retiran del sistema de archivos de ejecución cuando vienen de la imagen base.
