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
| Ayuda y documentación              | Ayuda breve inline y aviso de datos ficticios; no manual innecesario.                                     |

## Layout propuesto

Escritorio: encabezado breve, formulario a izquierda, listado a derecha; móvil: bloques verticales. Divs con listas/roles semánticos cuando corresponda, sin tabla HTML.

## Evaluación antes de entrega

Probar 320/390/768/1440 px, zoom 200%, navegación Tab/Shift+Tab/Enter, foco visible, labels asociados, aria-invalid y aria-describedby, contraste 4.5:1 texto normal y 3:1 texto grande, estados no dependientes de color, reduced-motion. Probar error múltiple, duplicado, cero registros, más de ocho, búsqueda sin resultado y red lenta. Ejecutar axe si disponible y revisar manualmente. Registrar hallazgo, severidad, solución y evidencia real; una evaluación propia no equivale a test con usuarios.
