Seguridad y modelo de amenazas
==============================

| Riesgo                  | Control y verificación                                                                                                                                                                                                       |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SQL injection           | PDO preparado nativo, tipos y allowlists para identificadores; tests adversariales.                                                                                                                                          |
| XSS                     | .text()/textContent o escape contextual en PHP; CSP compatible con assets locales; tests de render.                                                                                                                          |
| Duplicados concurrentes | UNIQUE en MySQL; mapear error de integridad a campo sin filtrar mensaje SQL.                                                                                                                                                 |
| Abuso de demo pública   | Se limita el cuerpo y se validan el método y el tipo de contenido. El acceso público carece de cuotas por visitante. |
| Escrituras desde otro origen | La UI consulta la API en el mismo origen. La API rechaza orígenes ajenos cuando se envía `Origin` y carece de CORS abierto. |
| Exposición de secretos  | .env fuera de Git, document root public/, DB privada, permisos mínimos, revisar historial y logs.                                                                                                                            |
| PII                     | La aplicación registra un evento fijo, Request ID, método reconocido, ruta registrada, estado, duración y un código interno cuando corresponde. Excluye URLs crudas, queries, cuerpos, cabeceras entrantes, credenciales, datos personales y excepciones originales. |
| Fallos internos         | Los errores públicos genéricos se presentan en español con Request ID. Los diagnósticos usan valores controlados en inglés y las trazas quedan fuera de las respuestas. |
| Cadena de suministro    | Lockfiles, auditorías de Composer y npm en CI, revisión de recursos frontend versionados, actions fijadas por SHA y escaneo de imagen antes del despliegue. |

Política de respuestas HTTP
---------------------------

Las respuestas que genera la aplicación PHP incluyen `X-Request-ID`, `X-Content-Type-Options`, `Referrer-Policy`, protección contra enmarcado y una CSP de mismo origen. Apache aplica `X-Content-Type-Options: nosniff` también a recursos estáticos y a errores propios. Las respuestas que genera directamente no reciben el Request ID ni las demás cabeceras de PHP. El estado de HSTS se registra en la [verificación del dominio](#verificación-del-dominio).

La política aplica `Cache-Control: no-store` a las respuestas PHP, incluidos los datos de contactos. La CSP limita los recursos al mismo origen y bloquea el código inline. La vista usa el CSS de Bootstrap, la tipografía y los iconos locales. El selector de tema guarda únicamente la preferencia visual. Los datos ficticios de interfaz se conservan en el directorio de pruebas, excluido de la imagen de producción.

La respuesta HTML de `/docs` añade `img-src 'self' data:` para los iconos incorporados en el CSS de Swagger UI. El navegador carga el bundle, el CSS y el contrato desde el mismo origen y no recibe permiso para scripts o estilos inline. La inicialización fija la URL del contrato, desactiva el validador remoto e ignora la configuración por query. De `docs/` se publica únicamente `openapi.yaml` mediante una ruta exacta.

`POST /api/contacts` y `PUT /api/contacts/{id}` admiten JSON en UTF-8 de hasta 8192 bytes. `DELETE` requiere un cuerpo vacío. Si una escritura incluye `Origin`, la aplicación lo compara con `APP_ALLOWED_ORIGINS` y responde `403` ante un origen ajeno. Las solicitudes sin esa cabecera se admiten. El control ignora `Host` y `X-Forwarded-*` y se limita a verificar el origen declarado.

Apache fija `LimitRequestBody 16384`. `mod_reqtimeout` da 10 segundos iniciales para recibir encabezados y otros 10 para el cuerpo. Cada plazo se amplía según los bytes recibidos, a 500 bytes por segundo, con un máximo de 20 segundos por tramo. El límite de la API sigue siendo de 8192 bytes. Un `413` generado por PHP conserva el JSON y el Request ID. Si Apache rechaza la solicitud, puede devolver HTML sin correlación de PHP.

El servidor genera un ID nuevo por solicitud. Los errores genéricos devuelven `message` y `request_id`, con `errors` como objeto opcional de mensajes por campo. El cuerpo del 503 de `/health` conserva su formato de disponibilidad y se correlaciona por la cabecera. Monolog escribe JSON en stderr con una lista cerrada de campos. Un fallo del logger deja disponible la respuesta HTTP. El log de acceso de Apache registra el estado y la duración.

Apache sirve desde `public/`, desactiva `TRACE` y el módulo de estado, y muestra solo `Server: Apache` en su cabecera. PHP mantiene desactivadas la exposición de la versión, la salida pública de errores y la inclusión de argumentos en trazas. Los errores se registran en stderr. Las cargas de archivos y el procesamiento automático de formularios están desactivados.

El script de arranque ajusta la configuración del puerto dinámico con permisos de `root`. El proceso padre de Apache conserva el arranque estándar y los procesos que atienden solicitudes se ejecutan como `www-data`. El arranque íntegramente sin root queda para una revisión posterior.

`GET /api/contacts` valida `search` antes de abrir la conexión a MySQL. PDO usa consultas preparadas nativas y enlaza el término como parámetro. Los caracteres especiales de `LIKE` se escapan como literales. Los mensajes y el código interno `invalid_search` excluyen el término recibido. La prueba de API verifica que el texto y su codificación URL queden fuera de la salida de Monolog y Apache para consultas exitosas, inválidas y sin conexión a MySQL. El navegador conserva el término en memoria y envía la query mediante AJAX al mismo origen. Los contactos y los mensajes de la API se insertan como texto.

Acceso público y permisos
-------------------------

La aplicación es una demo pública para datos ficticios. Cualquier visitante puede consultar, buscar, registrar, editar y eliminar contactos. La demo carece de autenticación, autorización y cuotas por visitante. El contenido puede copiarse, alterarse o borrarse, y el uso intensivo puede afectar la disponibilidad. Los identificadores son secuenciales y `If-Match` protege la concurrencia. Si una fila recupera exactamente su contenido anterior, también recupera la misma etiqueta.

La cuenta de ejecución requiere `SELECT` y `DELETE` sobre `contacts`, e `INSERT` y `UPDATE` limitados a `name`, `email` y `phone`. Las operaciones de esquema y administración de usuarios se reservan a una cuenta separada.

Un sistema con datos reales requiere autenticar al usuario, autorizar el acceso por contacto y operación y definir políticas de privacidad, retención y protección contra abuso.

MySQL en Railway
----------------

Usá el túnel SSH para entrar con la cuenta administrativa. El servicio MySQL y el servicio web deben estar en el mismo entorno, con MySQL en la red privada. Conservá el volumen y tomá un respaldo si corresponde. Desde la raíz del repositorio, con Railway CLI vinculada al proyecto y el cliente `mysql` instalado, ejecutá el siguiente comando. Ajustá el nombre del servicio y el entorno si difieren. [Conexión por SSH](https://docs.railway.com/cli/connect)

```sh
railway connect MySQL --environment production --ssh
```

Confirmá la base activa y la versión antes de inicializarla. `SOURCE` lee el archivo local. `CREATE TABLE IF NOT EXISTS` conserva las filas y la definición existentes, por lo que una diferencia con el esquema versionado requiere una migración revisada.

```sql
SELECT DATABASE(), VERSION();
SOURCE database/schema.sql;
SHOW CREATE TABLE contacts\G
SHOW INDEX FROM contacts;
SHOW FULL COLUMNS FROM contacts;
```

Para una cuenta nueva, reemplazá `contact_db` por el esquema efectivo. Conservá la contraseña que genera MySQL directamente en `DB_PASSWORD` del servicio web. Las demás variables figuran en el [README](../README.md#despliegue-en-railway).

```sql
CREATE USER 'contact_runtime'@'%' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, DELETE, INSERT (name, email, phone), UPDATE (name, email, phone)
    ON `contact_db`.contacts TO 'contact_runtime'@'%';
SHOW GRANTS FOR 'contact_runtime'@'%';
```

Si ya existe una cuenta dedicada, revisá sus concesiones y ajustá únicamente los permisos que excedan ese alcance. Para verificar la cuenta efectiva, abrí una consola en el servicio MySQL y conectate con su usuario y contraseña. Usá el puerto interno y el nombre de base correctos.

```sh
railway ssh --service MySQL --environment production
```

```sh
mysql --protocol=TCP --host=127.0.0.1 --port=3306 \
    --user=contact_runtime --password --database=contact_db \
    --execute='SELECT CURRENT_USER(); SHOW GRANTS; SELECT 1 FROM contacts LIMIT 0;'
```

En `SHOW GRANTS` deben figurar `USAGE` y los permisos de tabla y columnas del ejemplo. `/health` ejecuta `SELECT 1` y confirma la conexión. La prueba de API verifica en MySQL aislado que la cuenta de ejecución pueda operar sobre contactos y que se le denieguen cambios de esquema, columnas protegidas y administración de usuarios.

MySQL local
-----------

En un volumen nuevo, Docker Compose aplica el esquema y crea la cuenta de ejecución. Para revisar o inicializar un volumen existente, abrí el cliente como administrador. El esquema aparece montado dentro del contenedor.

```sh
docker compose up -d mysql
docker compose exec mysql sh -c \
    'exec mysql --protocol=SOCKET --user=root --password --database="$MYSQL_DATABASE"'
```

```sql
SOURCE /docker-entrypoint-initdb.d/01-contacts.sql;
SHOW CREATE TABLE contacts\G
SHOW FULL COLUMNS FROM contacts;
SHOW INDEX FROM contacts;
```

Si una cuenta dedicada anterior conserva permisos generales sobre la base, revisá las concesiones y acotalas desde la sesión administrativa. El ejemplo usa la base `contacts` y la cuenta `'app'@'%'`. Ejecutá el `REVOKE` solo si `SHOW GRANTS` confirma ese alcance. Luego volvé a iniciar la aplicación con Docker Compose.

```sql
SHOW GRANTS FOR 'app'@'%';
GRANT SELECT, DELETE, INSERT (name, email, phone), UPDATE (name, email, phone)
    ON `contacts`.contacts TO 'app'@'%';
REVOKE ALL PRIVILEGES ON `contacts`.* FROM 'app'@'%';
SHOW GRANTS FOR 'app'@'%';
```

Cadena de suministro
--------------------

CI ejecuta `composer audit --locked` sobre las dependencias PHP y `npm audit --package-lock-only` sobre el entorno de testing. Las actions están fijadas por SHA completo y el checkout usa `persist-credentials: false`. El permiso por defecto es `contents: read`. El job que busca un PR abierto se limita a `pull-requests: read`. [Fijación de actions por SHA](https://docs.github.com/en/actions/reference/security/secure-use#pin-actions-to-a-full-length-commit-sha)

Swagger UI 5.36.0 se distribuye desde el paquete oficial `swagger-ui-dist`. Se verificó la integridad SHA-512 del archivo npm y se conservaron la licencia Apache 2.0, el aviso original y las licencias del bundle. El 4 de diciembre de 2026, OSV y GitHub Advisory Database no devolvieron avisos para la versión distribuida. Esa consulta cubre los registros publicados para el paquete y su versión. [Recursos locales](../public/assets/third-party/README.md)

En la revisión local de diciembre de 2026, Composer reportó cero avisos para 37 paquetes fijados y npm reportó cero para las cinco dependencias de testing. La consulta por versión a OSV tampoco devolvió avisos para Bootstrap 5.3.9, jQuery 4.1.0, Lucide 1.81.0 e Instrument Sans 5.3.0. Se compararon el CSS, el módulo jQuery y el WOFF2 con los paquetes publicados y los 20 símbolos del sprite con los SVG oficiales. La [lista de recursos locales](../public/assets/third-party/README.md) identifica las versiones y licencias. Los catálogos pueden incorporar nuevos avisos después de la revisión. [OSV](https://osv.dev/) · [Bootstrap](https://github.com/twbs/bootstrap/security/advisories) · [jQuery](https://github.com/jquery/jquery/security/advisories) · [Lucide](https://github.com/lucide-icons/lucide/security/advisories) · [Fontsource](https://github.com/fontsource/fontsource/security/advisories)

Escaneo manual de la imagen
---------------------------

Trivy 0.77.0 escaneó la imagen de producción local `linux/arm64`, basada en Debian 13.8. La ejecución en frío tardó **127,67 s**, incluida la descarga de la base de avisos del 4 de diciembre de 2026 UTC. La medición excluye el build, la exportación de la imagen y la descarga del contenedor de Trivy.

El informe inicial contiene **1.744 pares de paquete y aviso**, correspondientes a 1.531 CVE únicos. Trivy clasificó 3 como críticos, 150 como altos, 829 como medios, 377 como bajos y 385 sin severidad determinada. Los paquetes Composer instalados en la imagen tuvieron cero avisos. Tres pares tienen una versión corregida informada, uno alto y dos bajos. Se incluyeron todas las severidades y los avisos sin corrección.

El reescaneo manual de la candidata corregida usó la misma base de avisos. CVE-2026-124851 fue el único par retirado y no aparecieron avisos nuevos. Quedaron **1.743 pares y 1.530 CVE únicos**, con 3 críticos, 149 altos, 829 medios, 377 bajos y 385 sin severidad determinada.

| Componente | Evaluación y seguimiento |
|---|---|
| `linux-libc-dev` | Aporta 1.324 pares del informe, incluidos dos críticos y 80 altos. Contiene cabeceras heredadas de la imagen base. Los dos avisos críticos corresponden a código del núcleo que ejecuta el host. El escaneo de la imagen no determina el estado del núcleo de Railway. Evaluar retirar las cabeceras sobrantes en el próximo ajuste de imagen. [CVE-2026-139120](https://security-tracker.debian.org/tracker/CVE-2026-139120) · [CVE-2026-139281](https://security-tracker.debian.org/tracker/CVE-2026-139281) |
| `libxml2` | Trivy marca CVE-2026-6653 como crítico. Debian trixie registra la versión instalada como afectada y no ofrece corrección en su rama estable en esta revisión. La API recibe JSON y no se encontró un recorrido que procese XML recibido del visitante. Mantener el seguimiento de Debian para evitar mezclar ramas de paquetes. [CVE-2026-6653](https://security-tracker.debian.org/tracker/CVE-2026-6653) |
| `libzstd1` | El informe inicial clasificó CVE-2026-124851 como alto. La imagen oficial `php:8.4-apache-trixie` recién descargada conservaba `1.5.7+dfsg-1`. El Dockerfile aplica la actualización puntual y exige como mínimo `1.5.7+dfsg-1+deb13u1`. La candidata reconstruida contiene esa versión y fue el único cambio en el inventario Debian. [CVE-2026-124851](https://security-tracker.debian.org/tracker/CVE-2026-124851) |
| `login.defs` y `passwd` | Los dos avisos bajos con corrección pertenecen al mismo CVE en las herramientas de usuarios del sistema. Requieren acceso local y no corresponden a un recorrido HTTP de la demo. Debian ofrece `1:4.17.4-2+deb13u1`. [CVE-2026-135901](https://security-tracker.debian.org/tracker/CVE-2026-135901) |
| Otras bibliotecas y Apache | El informe conserva los avisos restantes. Entre los altos figuran casos de QUIC de OpenSSL y de SFTP/SCP de curl, protocolos que la aplicación no usa en sus recorridos HTTP. Los avisos bajo Apache se informaron como bajos. La ausencia de un recorrido identificado no equivale a una prueba de inaccesibilidad para todo el sistema. [OpenSSL en Debian](https://security-tracker.debian.org/tracker/source-package/openssl) · [CVE de curl](https://curl.se/docs/CVE-2026-12064.html) · [Apache en Debian](https://security-tracker.debian.org/tracker/source-package/apache2) |

Para esta entrega, ejecutar Trivy manualmente sobre la imagen candidata antes de publicar. La descarga inicial agrega unos dos minutos en el entorno medido y los resultados requieren revisión por componente. Antes de automatizar un bloqueo, definir qué hallazgos deben detener un despliegue y cómo se revisarán. Este análisis cubre la imagen de la aplicación local. La imagen separada de MySQL, el núcleo del host y el digest que vaya a ejecutar Railway requieren sus propias comprobaciones.

Desde la raíz del repositorio, el siguiente comando escanea una imagen local exportada. Trivy recibe el archivo en modo de solo lectura y usa un directorio temporal para el informe y su caché.

```sh
(
    set -eu
    scan_dir=$(mktemp -d /tmp/contact-manager-trivy.XXXXXX)
    mkdir "$scan_dir/cache"
    trivy_image='ghcr.io/aquasecurity/trivy:0.77.0@sha256:6c905f47039ccead7e05e9c452b9a880e02d5a410d7eb6b70fa71fd9f7f54a36'

    docker build --target production --tag contact-manager:scan .
    docker image inspect --format '{{.Id}} {{.Os}}/{{.Architecture}}' contact-manager:scan
    docker run --rm --network none --entrypoint dpkg-query contact-manager:scan -W libzstd1
    docker save --output "$scan_dir/production.tar" contact-manager:scan
    docker pull "$trivy_image"
    /usr/bin/time -p docker run --rm --pull never --read-only --cap-drop=ALL \
        --security-opt=no-new-privileges --tmpfs /tmp \
        --mount "type=bind,src=$scan_dir/production.tar,dst=/image.tar,readonly" \
        --mount "type=bind,src=$scan_dir/cache,dst=/trivy-cache" \
        "$trivy_image" image --input /image.tar --cache-dir /trivy-cache \
        --db-repository ghcr.io/aquasecurity/trivy-db:2 \
        --scanners vuln --format json --timeout 8m -q > "$scan_dir/trivy.json"
    printf 'Informe %s\n' "$scan_dir/trivy.json"
)
```

[Trivy 0.77.0](https://github.com/aquasecurity/trivy/releases/tag/v0.77.0) · [Escaneo de imágenes](https://trivy.dev/docs/latest/target/container_image/)

Privacidad en el borde de Railway
---------------------------------

La suite de API comprueba que Monolog registra la plantilla `/api/contacts/{id}` y excluye el identificador recibido, el cuerpo y la etiqueta de versión. También comprueba que los logs de la aplicación y Apache excluyan las búsquedas en texto y en forma codificada, las credenciales y los datos ficticios de las solicitudes. El proxy de Railway genera su propio log HTTP, con un identificador distinto del de PHP.

Después del despliegue, reemplazá el dominio, el nombre del servicio y el identificador del ejemplo por los de la demo. Usá el ID de un contacto que hayas registrado con datos ficticios para esta verificación. El comando consulta dos solicitudes GET y descarta sus cuerpos.

```sh
(
    set -eu
    domain='TU-DEMO.up.railway.app'
    service='TU-SERVICIO-APP'
    environment='production'
    contact_id='123'

    edge_log() {
        headers=$(curl --fail --silent --show-error --max-time 15 --output /dev/null --dump-header - "$@")
        edge_id=$(printf '%s\n' "$headers" |
            awk 'tolower($1) == "x-railway-request-id:" { sub(/\r$/, "", $2); print $2 }')
        if [ -z "$edge_id" ]; then
            printf '%s\n' 'No se recibió X-Railway-Request-Id.' >&2
            return 1
        fi
        printf 'Request ID del borde %s\n' "$edge_id" >&2
        railway logs --service "$service" --environment "$environment" \
            --http --json --lines 1 --request-id "$edge_id"
    }

    edge_log --get --data-urlencode 'search=auditoria+railway@example.invalid' "https://$domain/api/contacts"
    edge_log "https://$domain/api/contacts/$contact_id"
)
```

Revisá `path` y los demás campos de ambos registros. En la búsqueda, buscá el término literal o codificado. En el detalle, comprobá si la ruta conserva el ID. Si el log todavía no aparece, volvé a consultar por el mismo Request ID del borde. Un resultado vacío es inconcluso. Si se registra el término, revisá el acceso y la retención del log. Antes de admitir datos reales sería necesario resolver esa exposición. [Logs HTTP de Railway](https://docs.railway.com/cli/logs#http-logs)

Verificación del dominio
------------------------

La comprobación de lectura del 4 de diciembre de 2026 confirmó la redirección de HTTP a HTTPS y la respuesta de `/health` en el dominio de la entrega. Las respuestas HTTPS comprobadas no incluían HSTS. La revisión de los logs del proxy se realiza por separado.

Ejecutá estos GET contra el dominio efectivo **después del despliegue**. La primera solicitud muestra la redirección sin seguirla. Las solicitudes HTTPS verifican el certificado con la configuración normal de curl.

```sh
domain='TU-DEMO.up.railway.app'
curl --silent --show-error --max-time 15 --output /dev/null --dump-header - "http://$domain/health"
for endpoint in /health / '/api/contacts?page=1' /assets/css/contacts.css /no-route; do
    curl --silent --show-error --max-time 15 --output /dev/null --dump-header - "https://$domain$endpoint"
done
```

Comprobá que HTTP redirija al origen HTTPS esperado. En HTTPS, revisá `X-Request-ID`, `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` y `Cache-Control` en las respuestas PHP. El CSS servido por Apache debe incluir `nosniff`. Confirmá si aparece `Strict-Transport-Security` en HTTPS y anotá sus directivas. Si falta, su activación sigue pendiente de la revisión del dominio. [Red pública de Railway](https://docs.railway.com/networking/public-networking/specs-and-limits) · [HSTS](https://www.rfc-editor.org/rfc/rfc6797)
