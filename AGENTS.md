Instrucciones de desarrollo
===========================

Leer SPECIFICATION.md, ARCHITECTURE.md, USE_CASES.md, UX_DESIGN.md, SECURITY.md, TEST_PLAN.md y openapi.yaml en docs/ antes de modificar código.

- Trabajar una tarea por vez. Presentar un plan breve y señalar ambigüedades antes de cambiar decisiones de arquitectura.
- Respetar PHP, MySQL, Bootstrap, jQuery y AJAX. No incorporar frameworks completos ni dependencias nuevas sin justificación.
- Seguir las responsabilidades y estándares definidos en ARCHITECTURE.md. PHPDoc cuando aporte información, no comentarios redundantes.
- Mantener validaciones en cliente y servidor, constraints en MySQL, respuestas HTTP consistentes y datos de formulario ante errores.
- Mantener documentación y contrato OpenAPI coherentes con el comportamiento real. No afirmar que existen funcionalidades o pruebas que no se han ejecutado.
- Ejecutar pruebas relevantes en entorno local aislado; nunca usar datos ni credenciales de producción para testing destructivo.
- No incluir secretos, datos personales ni logs privados en Git. No crear commits, ramas, pushes ni despliegues sin solicitud explícita.
- Informar cambios, pruebas ejecutadas, resultados, limitaciones y decisiones que requieran revisión humana.
- Usar Conventional Commits, nombres de código en inglés, documentación e interfaz en español. En archivos Markdown utilizar títulos Setext o negrita, sin numeral ni guion largo.
