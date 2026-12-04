# Especificación del sistema

## Requerimientos funcionales

| Identificador              | Requerimiento       | Criterio de aceptación                                                                                                                                              |
| -------------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Requerimiento funcional 01 | Registrar contacto  | Guardar nombre, email, teléfono opcional y fecha de inserción en MySQL mediante AJAX. Confirmar el alta solo después de persistir.                                  |
| Requerimiento funcional 02 | Validar nombre      | Obligatorio, no solo espacios; únicamente letras y espacios, incluidas tildes y ñ. Validar mediante regex en cliente y servidor.                                    |
| Requerimiento funcional 03 | Validar email       | Obligatorio, formato válido mediante regex y unicidad sin distinguir mayúsculas.                                                                                    |
| Requerimiento funcional 04 | Validar teléfono    | Opcional. Si se informa, exactamente nueve dígitos ASCII, empezando por 09, sin espacios, guiones ni prefijo internacional. Debe ser único. Validar mediante regex. |
| Requerimiento funcional 05 | Comunicar errores   | Identificar los campos y motivos de error; conservar los datos ingresados ante validaciones o duplicados.                                                           |
| Requerimiento funcional 06 | Consultar contactos | Mostrar datos persistidos, con el nuevo registro primero sin recarga de página y hasta ocho registros visibles por página; paginación AJAX.                         |
| Requerimiento funcional 07 | Buscar contactos    | Filtrar todo el directorio por coincidencia parcial en nombre, email o celular. Mostrar hasta ocho coincidencias por página y el total filtrado.                   |
| Requerimiento funcional 08 | Gestionar contactos | Consultar, editar y eliminar un contacto individual por API en todos los entornos. Una escritura exige la versión que leyó el cliente. |

## Requerimientos no funcionales

- Stack: HTML, CSS, Bootstrap, JavaScript/jQuery, PHP y MySQL.
- Interfaz adaptable a distintos tamaños de pantalla, compatible con distintos navegadores y sin tablas HTML para el listado.
- Código mantenible, eficiente, seguro y organizado.
- Entrega: repositorio público, aplicación desplegada con MySQL en el mismo proyecto Railway, esquema SQL, README de despliegue y PROCESO_IA.md.

## Decisiones de validación y comportamiento

- El nombre se recorta únicamente en sus extremos y solo para el espacio ASCII (U+0020). Se normaliza a Unicode NFC para que las formas equivalentes de letras acentuadas y ñ se traten igual. Después debe contener de 1 a 150 puntos de código y admitir solo letras Unicode y espacios ASCII internos. Se rechazan las marcas combinantes que permanezcan tras NFC, los tabs, los saltos de línea y los signos.
- El email admite hasta 254 caracteres ASCII y una parte local de hasta 64. La parte local usa el formato dot-atom, con puntos únicamente entre segmentos. El dominio requiere al menos un punto y etiquetas de hasta 63 caracteres formadas por letras, dígitos o guiones interiores. Se rechazan los espacios. El email completo se guarda en minúsculas y conserva los puntos y las etiquetas con +. La validación se limita a la sintaxis.
- Si el teléfono está ausente, es null o es la cadena vacía, se guarda como NULL. Cualquier otro valor debe ser una cadena de nueve dígitos ASCII que empiece por 09, sin recortar ni transformar lo ingresado.
- Rechazar tipos incorrectos y limitar tamaño de solicitudes. Las validaciones de cliente no sustituyen al servidor.
- Orden: fecha de creación descendente e identificador descendente como desempate. Fecha UTC, presentación local de Uruguay.
- Al registrar, volver a la primera página y limpiar búsqueda activa, si existe, informando al usuario. Si falla la actualización del listado después de guardar, informar que el registro se creó y permitir reintentar la consulta sin repetir el POST.
- Paginación fija de ocho registros. Página fuera de rango: lista vacía con metadatos; parámetros inválidos: error claro.

Búsqueda de contactos
---------------------

`GET /api/contacts` acepta el parámetro opcional `search` como un único texto UTF-8. Recorta exclusivamente espacios ASCII exteriores (U+0020), conserva los espacios internos y normaliza a NFC. El límite es de 254 puntos de código después de normalizar. La omisión y el texto vacío o compuesto solo de espacios ASCII consultan el directorio completo. Los arrays, valores repetidos, codificación inválida, caracteres de control y separadores de línea o párrafo devuelven `400` con `errors.search`. Si `page` también es inválido, se devuelve primero `errors.page`.

La consulta compara el término completo como una secuencia parcial en cada campo, sin distinguir mayúsculas. En el nombre ignora acentos y permite que `Pena` encuentre `Peña`. `%`, `_`, `!` y la barra inversa se interpretan literalmente. Cada contacto cuenta una sola vez aunque coincida en varios campos. Se conservan el orden y el tamaño de página del listado, y los metadatos describen el conjunto filtrado. Sin coincidencias, el total y el número de páginas son cero.

La interfaz aplica la misma normalización y consulta mediante AJAX 300 ms después de la última edición del término. Los cambios de filtro reinician la paginación, cancelan las consultas anteriores y descartan sus respuestas. Limpiar el campo restaura de inmediato el listado general. El filtro fallido se conserva para el reintento.

Gestión individual de contactos
--------------------------------

La demo pública está destinada exclusivamente a datos ficticios. Cualquier visitante puede consultar, buscar, registrar, editar y eliminar contactos sin iniciar sesión. La aplicación carece de autenticación y autorización en todos los entornos. El uso con datos reales requiere ambas.

`GET /api/contacts/{id}` devuelve el contacto actual y su `ETag`. `PUT` reemplaza nombre, email y celular con las mismas reglas del alta. Omitir el celular, enviar `null` o enviar la cadena vacía lo deja en `NULL`. Los campos adicionales se ignoran y se conservan el ID y la fecha de alta. Si los valores normalizados son iguales a los vigentes, devuelve el contacto sin ejecutar un `UPDATE`. `DELETE` elimina definitivamente el contacto y responde `204` sin cuerpo. Un contacto inexistente devuelve `404`.

El ID debe ser decimal ASCII entre `1` y `4294967295`, sin signo, ceros iniciales ni codificación porcentual. Un ID inválido en una ruta individual reconocida devuelve `400` con `errors.id`. Las escrituras requieren en `If-Match` una única etiqueta fuerte emitida por el `GET` individual. El servidor devuelve `428` si falta la cabecera y `412` si la etiqueta es válida pero dejó de coincidir. Una precondición inválida se rechaza con `400`.

## Mejoras propuestas

- Estados de carga, error y vacío, confirmación de alta y accesibilidad.
- Estadísticas básicas y tema claro/oscuro si el flujo obligatorio ya está verificado.
- Testing automatizado, logging, CI y documentación de API.
