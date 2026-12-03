Casos de uso e interacciones
===========================

Actor: visitante de la demo. Los casos describen el comportamiento previsto, no funcionalidades ya implementadas.

Caso de uso 01: Registrar contacto
----------------------------------

Precondición: formulario disponible. El usuario proporciona nombre, email y opcionalmente teléfono. El cliente valida y envía los datos por AJAX; el servidor valida nuevamente y persiste en MySQL. El resultado exitoso devuelve el contacto creado, limpia el formulario y actualiza el listado en la primera página.

Flujos alternativos: campos inválidos, email o teléfono duplicado, error interno, error de red y alta exitosa con fallo posterior de actualización. Mantener datos ante rechazo del alta; si el resultado del POST es incierto, no reenviar automáticamente y ofrecer consultar el listado antes de reintentar.

```mermaid
sequenceDiagram
    actor U as Usuario
    participant V as UI jQuery
    participant C as Controller
    participant S as Service
    participant R as Repository
    participant D as MySQL
    U->>V: Enviar formulario
    V->>V: Validar entradas
    alt Validación de cliente fallida
        V-->>U: Mostrar errores y conservar datos
    else Validación de cliente exitosa
        V->>C: POST /api/contacts
        C->>S: Procesar datos
        S->>S: Validar en servidor
        alt Datos inválidos
            S-->>C: Errores por campo
            C-->>V: 422 + errores
            V-->>U: Mostrar errores y conservar datos
        else Datos válidos
            S->>R: Crear contacto
            R->>D: INSERT parametrizado
            alt Conflicto UNIQUE
                D-->>R: Violación de unicidad
                R-->>S: Conflicto por campo
                S-->>C: Error de duplicado
                C-->>V: 409 + errores por campo
                V-->>U: Mostrar error y conservar datos
            else Fallo de persistencia
                D-->>R: Error de base de datos
                R-->>S: Excepción
                S-->>C: Error interno
                C-->>V: 500 + mensaje genérico
                V-->>U: Informar error y conservar datos
            else Contacto creado
                D-->>R: Inserción exitosa
                R-->>S: Contacto persistido
                S-->>C: Contacto
                C-->>V: 201 + contacto
                V-->>U: Confirmar alta y limpiar formulario
                V->>C: GET /api/contacts?page=1
                C->>S: Consultar contactos
                S->>R: Obtener listado
                R->>D: SELECT paginado
                alt Consulta exitosa
                    D-->>R: Registros
                    R-->>S: Listado
                    S-->>C: Listado
                    C-->>V: 200 + datos y paginación
                    V-->>U: Mostrar listado actualizado
                else Consulta fallida
                    D-->>R: Error
                    R-->>S: Excepción
                    S-->>C: Error interno
                    C-->>V: 500 + mensaje genérico
                    V-->>U: Alta confirmada; reintentar solo consulta
                end
            end
        end
    end
```

Caso de uso 02: Consultar contactos
----------------------------------

El visitante abre la aplicación o cambia de página. La interfaz solicita hasta ocho contactos, renderiza los resultados y actualiza los controles de paginación sin recargar. Si no hay resultados, muestra un estado vacío. Si falla la consulta, informa el problema y permite reintentar.

Buscar contactos
----------------

La API recibe un término opcional en `GET /api/contacts`, busca por nombre, email o celular en todo el directorio y devuelve hasta ocho coincidencias con el total filtrado. Un término inválido genera un error asociado a `search`. Una consulta válida sin coincidencias devuelve una lista vacía.

Al cambiar el término, la interfaz vuelve a la primera página, espera 300 ms desde la última edición y descarta las respuestas obsoletas. Al limpiar el campo, consulta de inmediato el listado general. Un fallo conserva el término y permite reintentar la consulta. Un alta confirmada limpia el filtro y vuelve a la primera página con un aviso. Si falla el refresco posterior al alta, se reintenta solo el listado. Un alta incierta conserva el formulario y la búsqueda para que el visitante pueda revisar el resultado antes de decidir si vuelve a enviar.

Editar o eliminar un contacto
-----------------------------

En un entorno habilitado, el visitante abre el menú del contacto y elige **Editar contacto** o **Eliminar contacto**. El diálogo consulta el contacto individual y recibe su etiqueta de versión. La edición precarga los campos y conserva el borrador ante errores. La eliminación muestra el nombre actualizado y pide confirmación explícita.

Si el registro cambió, el diálogo permite consultar la versión actual. Antes de volver a editar, el visitante elige si carga esos datos o conserva su borrador. Si se pierde la respuesta de una escritura, **Verificar resultado** consulta el estado antes de permitir otro intento. Si el contacto ya no está disponible, el directorio se actualiza al cerrar el diálogo.

Después de una operación confirmada se mantiene el filtro y se vuelve a consultar la página actual. Si dejó de existir, se muestra la última página disponible. Un fallo de actualización ofrece reintentar solo la consulta.
