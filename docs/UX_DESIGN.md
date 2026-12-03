## Diseño de interacción - propuesta

Aplicar las 10 heurísticas de Nielsen como criterios de diseño, no como declaración de cumplimiento sin evaluar. Referencia: https://www.nngroup.com/articles/ten-usability-heuristics/ . Objetivo de accesibilidad: WCAG 2.2 AA donde corresponda; no afirmar certificación.

| Heurística                         | Aplicación verificable                                                                                    |
| ---------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Visibilidad del estado             | Carga, envío en curso, éxito, error y cantidad visible; aria-live para estado.                            |
| Correspondencia con mundo real     | Español natural, nombre/email/celular, fechas locales y ejemplo 09XXXXXXX.                                |
| Control y libertad                 | Limpiar búsqueda, reintentar carga; conservar formulario en errores. No perder datos por navegación AJAX. |
| Consistencia y estándares          | Bootstrap, etiquetas y botones consistentes, navegación predecible.                                       |
| Prevención de errores              | Regex, validación por campo, impedir doble submit, restricciones de DB.                                   |
| Reconocimiento antes que recuerdo  | Labels visibles, formato de teléfono explicado, error junto al campo.                                     |
| Flexibilidad y eficiencia          | Teclado, búsqueda, paginación y foco lógico; no forzar mouse.                                             |
| Diseño estético y minimalista      | Jerarquía clara; formulario y listado protagonistas; sin decoración que compita.                          |
| Reconocer/diagnosticar/recuperarse | Mensajes específicos y accionables; foco en primer error; diferenciar alta exitosa de fallo de recarga.   |
| Ayuda y documentación              | Indicaciones breves junto a los campos que las requieren.                                                |

## Layout propuesto

En escritorio, el formulario ocupa un tercio y el directorio dos tercios. Un divisor separa ambas secciones sobre la misma superficie. A menos de 992 px, se apilan en orden de lectura. El directorio utiliza una lista semántica con iniciales, nombre y email agrupados, y separadores finos entre contactos. Desde 768 px, los encabezados Contacto, Celular y Fecha de alta se alinean con los datos, en texto secundario sobre la misma superficie. En pantallas más estrechas, el celular y la fecha se agrupan debajo de la identidad y se distinguen por su icono y etiqueta. Los nombres y correos largos pueden ocupar varias líneas.

La vista usa Instrument Sans y Lucide. El azul destaca el foco. El tema claro se aplica por defecto. El menú de tema indica la opción activa y guarda la elección en `localStorage`. La opción **Usar sistema** sigue los cambios de `prefers-color-scheme`. El menú admite las flechas y se cierra con Escape, que devuelve el foco al botón. El efecto de cambio se omite con movimiento reducido. Los estados de error, aviso y confirmación tienen texto, icono o asociación con el campo y colores propios para cada tema.

Nombre y email tienen el atributo `required`, una etiqueta visible con asterisco rojo y una leyenda junto a los campos. El celular se identifica como opcional y muestra un ejemplo del formato. La validación enfoca el primer campo con errores y asocia el mensaje con el input. Si llega un rechazo después de que el usuario movió el foco fuera del formulario, se anuncia el mensaje y se mantiene el foco actual. Al corregir un campo desaparece su error sin generar anuncios en cada pulsación. El botón **Registrar contacto** indica cuándo hay un alta en curso. La confirmación se anuncia sin desplazar el foco.

El directorio usa filas de carga en la consulta inicial y conserva la última página visible mientras se consulta otra. El pie muestra el rango real y, si hay más de una página, permite navegar con **Anterior**, **Siguiente** y un máximo de cinco números, reducido a tres en móvil. Al navegar desde el paginador en móvil, el foco pasa al encabezado para mostrar el inicio de la nueva página. Si falla esa navegación, el aviso indica la página solicitada y la que se sigue mostrando, y el foco pasa a **Reintentar**. Estos cambios de foco respetan una interacción iniciada en otra zona mientras se esperaba la respuesta. El alta confirmada vuelve a la primera página y destaca brevemente el contacto si está visible. Si falla esa consulta, **Reintentar** recupera el listado. Cuando el resultado del alta es incierto, **Consultar directorio** permite comprobarlo antes de volver a enviar.

Búsqueda y confirmaciones
-------------------------

El buscador queda entre el título del directorio y las columnas. En escritorio ocupa todo el ancho del listado. Tiene una etiqueta accesible, una indicación visible de qué datos se pueden buscar y un botón para limpiar el término. Al actualizar el filtro mantiene el foco en el campo y anuncia los resultados. Cuando quedan filas de una consulta anterior, lo indica y retira de la vista su contador y su paginador. Distingue la ausencia de coincidencias de un directorio vacío y conserva el término si falla la búsqueda. El alta confirmada limpia el filtro e informa el cambio.

La confirmación aparece junto al formulario y se puede cerrar con un botón accesible. Dura cinco segundos de tiempo activo y se pausa mientras tenga el foco o el puntero encima. Una nueva confirmación interrumpe la salida en curso y reinicia el plazo. Cerrar desde el teclado devuelve el foco a **Registrar contacto**. Tanto el cierre manual como el automático desvanecen y desplazan levemente el mensaje hacia arriba mientras su espacio se contrae en 280 ms. Con movimiento reducido, el cierre es inmediato. Los errores y los avisos de recuperación se mantienen mientras sean relevantes, incluso después de que desaparezca la confirmación del alta.

Gestión desde el directorio
---------------------------

En entornos habilitados, un botón de tres puntos al final de cada fila abre las acciones. El menú se alinea a la derecha y puede abrir por encima del botón si queda cerca del borde inferior. Admite flechas, Escape y cierre al pulsar fuera. Los diálogos reutilizan la tipografía, los campos y los colores del directorio. En edición se enfoca el primer campo tras la carga. En eliminación se enfoca primero **Cancelar** y el botón de confirmación usa el color destructivo.

Un conflicto conserva el borrador hasta que el visitante revisa la versión actual y elige qué datos usar. Los errores y las opciones de recuperación permanecen visibles. El foco vuelve al botón de la fila o pasa a una fila próxima o al encabezado si esa fila desaparece. La edición y eliminación usan la misma confirmación que el alta, con cinco segundos de tiempo activo, cierre manual y salida de 280 ms. Los menús y diálogos respetan la preferencia de movimiento reducido.

## Evaluación antes de entrega

Probar 320/390/768/1440 px, zoom 200%, navegación Tab/Shift+Tab/Enter, foco visible, labels asociados, aria-invalid y aria-describedby, contraste 4.5:1 texto normal y 3:1 texto grande, estados no dependientes de color, reduced-motion. Probar error múltiple, duplicado, cero registros, más de ocho, búsqueda sin resultado y red lenta. Ejecutar axe si disponible y revisar manualmente. Registrar hallazgo, severidad, solución y evidencia real; una evaluación propia no equivale a test con usuarios.
