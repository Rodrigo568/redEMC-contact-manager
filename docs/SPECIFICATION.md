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

## Mejoras propuestas

- Búsqueda por nombre, email y teléfono, con debounce y control de respuestas obsoletas.
- Estados de carga, error y vacío, confirmación de alta y accesibilidad.
- Estadísticas básicas y tema claro/oscuro si el flujo obligatorio ya está verificado.
- Testing automatizado, logging, CI y documentación de API.
