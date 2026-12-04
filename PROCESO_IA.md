# Proceso de desarrollo asistido por IA

## Herramientas utilizadas

Durante el desarrollo de esta prueba técnica utilicé las siguientes herramientas:

- **ChatGPT:** principalmente para mejorar y estructurar mis prompts antes de enviarlos al agente de desarrollo. También lo utilicé para resolver dudas puntuales, discutir alternativas y revisar los resultados de algunas implementaciones.
- **Codex (GPT-6.2 Sol, High Reasoning):** agente utilizado para implementar las funcionalidades, realizar modificaciones sobre el código, ejecutar pruebas y realizar revisiones técnicas.
- **frontend-skill:** skill utilizada como complemento de Codex para mejorar el diseño de la interfaz y la experiencia de usuario.

## Metodología de trabajo

Para este proyecto decidí utilizar Spec-Driven Development (SDD), una metodología con la que ya había trabajado anteriormente. Mi objetivo fue definir los requerimientos, la arquitectura, las restricciones y los criterios de aceptación antes de comenzar con la implementación.

El flujo de trabajo consistió en plantear mis ideas y decisiones en lenguaje natural, utilizar ChatGPT para estructurarlas en instrucciones más precisas y posteriormente enviar estos prompts a Codex.

El desarrollo se realizó de manera incremental, utilizando ramas de Git para las distintas etapas del proyecto. Luego de cada implementación, revisé los resultados, solicité correcciones cuando fue necesario y verifiqué el funcionamiento antes de integrar los cambios a la rama principal.

Busqué aprovechar la IA para agilizar la implementación de mis ideas y aplicar los conocimientos adquiridos durante la carrera.

## Prompts clave

A continuación, se presentan tres de los prompts que considero más relevantes durante el desarrollo.

Los prompts iniciales conservan su redacción original, por lo que pueden contener errores ortográficos, gramaticales y expresiones informales. Las versiones estructuradas son extractos y síntesis de las instrucciones elaboradas con ChatGPT antes de enviarlas al agente de desarrollo.

**Prompt 1: Definición de especificaciones y arquitectura**

Prompt inicial:

> Buenas, tengo un proyecto web para hacer. Voy a volver a usar Spec driven developmnet. Antes de emepzar con el proyecto en si me gustaria definir ciertas cosas que ya estuve pensando y definiendo por mi lado. primero considero que para este caso el patron de arquitectura MVC es la mejor alternativa, no solo porque ya lo venimos usando en varios proyectos y es una arquitectura que me queda comoda, sino que tambien es muy escalable, prolija y facil de mantener. Por otra parte, me gustaria usar siempre que sea posible los principios SOLID, como separar las responsabilidades para que el rpoyecto sea mantenible y escalabe. Tambien pense en dockerizar todo el proyecto para mayor facilidad de desarollo y despliegue en un futuro. Desde ya si bien no lo pide la letra, estoy pensando en integrar test de tipo unit integration y e2e para poder aprovechar el uso de la IA y que tengamos un proyecto de buena calidad y cumpliendo con lo esperado. Tambien me gustaria poder utiliazr phpdoc o la mejor alternativa como si fuera javadoc o comentarios xml para doxygen en c#. de esa forma si bien es un proyecto chico podemos documentar lo mas importante para un futuro, ayudando tmb a la escalabilidad y facilidad de modificacion de futuros devs. Por ultimo, de lo que ya estuve pensando, me gustaria inlcuir y demostrar diferentes conocimientos q aprendi en la facultad, como por ejemplo diagramas de secuencia para el flujo de la app, las heurisiticas para diseño para la mejor UX posible, y todo lo aprendido en desarollo de software seguro. Por ahora tratemos de organizar todo bien, dame un prompt estructurado y prolijo y si esta todo bien ya puedo comenzar con el agent.

Prompt estructurado con IA antes de enviarlo al agente:

> Trabajar bajo una metodología Spec-Driven Development, tomando la consigna original como fuente de los requerimientos del proyecto.
>
> Antes de comenzar la implementación:
>
> - Definir los requerimientos funcionales, no funcionales y sus criterios de aceptación.
> - Diseñar una arquitectura MVC, aplicando separación de responsabilidades y principios SOLID cuando corresponda.
> - Definir las responsabilidades de los controladores, modelos, repositorios y demás componentes de la aplicación.
> - Diseñar el esquema de persistencia, sus restricciones de integridad y el contrato de la API.
> - Utilizar Docker y Docker Compose para garantizar un entorno de desarrollo reproducible.
> - Definir una estrategia de pruebas unitarias, de integración y E2E.
> - Utilizar PHPDoc para documentar contratos y comportamientos relevantes, evitando comentarios redundantes.
> - Documentar los casos de uso y sus diagramas de secuencia, incluyendo escenarios alternativos y errores.
> - Considerar las heurísticas de Nielsen para el diseño de la interfaz.
> - Incorporar criterios de desarrollo seguro desde las primeras etapas.
> - Diferenciar los requerimientos de la consigna de las mejoras adicionales propuestas.
>
> Presentar las especificaciones y las decisiones arquitectónicas para su revisión antes de comenzar a implementar funcionalidades. Evitar incorporar complejidad innecesaria para el alcance del proyecto.

Resultado:

Este prompt permitió establecer las bases del proyecto antes de comenzar a programar. Las especificaciones, decisiones arquitectónicas, casos de uso y criterios de testing quedaron documentados en el directorio `docs/`, y fueron utilizados como referencia durante las siguientes etapas.

**Prompt 2: Diseño de interfaz y experiencia de usuario**

Prompt inicial:

> El diseño en generla quiero que sea profesional y moderno, pero sin alejarnos de la paleta de colores de redEMC. tambien tengo la skill de frontend-skill para poder mejorar el resultado y experiencia de usuario, tenemos que mantener bootstrap y tambien te pido que tengas en cuenta las heuristiscas de Nielsen. para poder asegurarnos de no solo tener un diseño bueno sino tambien la mejor experiencia de usuario posible. Obviamente no te olvides de hacer todo responsive. Inlcui media queries para todos los casos, desktop, y mobile.

Prompt estructurado con IA antes de enviarlo al agente:

> Revisar la interfaz utilizando frontend-skill como herramienta de apoyo.
>
> - Mantener Bootstrap y jQuery como tecnologías principales del frontend.
> - Diseñar una interfaz profesional, moderna y visualmente coherente con la paleta de colores de RedEMC.
> - Aplicar las heurísticas de Nielsen, especialmente la visibilidad del estado del sistema, la prevención de errores, la consistencia y el control por parte del usuario.
> - Mantener una jerarquía visual clara entre el formulario y el directorio de contactos.
> - Mostrar mensajes específicos de validación y conservar los datos ingresados ante errores.
> - Adaptar la distribución y presentación de los contactos a dispositivos de escritorio y móviles mediante Bootstrap y media queries.
> - Considerar accesibilidad, navegación mediante teclado, contraste y estados de foco.
> - Mantener consistencia entre los modos claro y oscuro.
> - Evitar elementos decorativos innecesarios y conservar la funcionalidad existente.
>
> Verificar el resultado en diferentes resoluciones y navegadores, realizando ajustes a partir de la revisión visual.

Resultado:

Se obtuvo una interfaz responsive, con una identidad visual inspirada en RedEMC, distintos modos de apariencia y mecanismos de feedback para el usuario. El resultado fue refinado mediante varias iteraciones y revisiones visuales.

**Prompt 3: Rendimiento y estrategia de testing**

Prompt inicial:

> Me gustaria comprobar que lo que venimos haciendo este del bien optmzado y sea escalable. Estaba penansdo en un benchmark con 20000 contactos, y usar explain analyze para poder evaluar los indices. Tambien me gustaria reducri el tiempo del CI, creo que algunas E2E estan siendo muy costosas para los flujos necesarios. por lo que podemos priorizar las unitarias y las de integracion en este caso, obviamente dejando las E2E un poco mas optimizadas priorizando las mas importantes. pero sin dejar por sentado que todo fnciona bien en todos los browsers como chrome firefox o webkit.

Prompt estructurado con IA antes de enviarlo al agente:

> Realizar una revisión acotada del rendimiento de las consultas MySQL y optimizar los tiempos de ejecución del CI.
>
> Rendimiento:
>
> - Utilizar un entorno Docker Compose aislado con datos exclusivamente ficticios.
> - Generar conjuntos reproducibles de 1.000 y 20.000 contactos, evaluando opcionalmente 100.000 registros.
> - Medir el listado inicial, la paginación profunda, las búsquedas parciales y las consultas individuales por ID.
> - Realizar calentamiento y múltiples mediciones, informando mediana y p95.
> - Utilizar EXPLAIN ANALYZE para comprobar los planes de ejecución y el aprovechamiento de los índices existentes.
> - Implementar optimizaciones únicamente cuando las mediciones identifiquen un problema concreto y demuestren un beneficio.
> - Mantener la implementación actual si su rendimiento resulta adecuado.
>
> Testing y CI:
>
> - Revisar la distribución de las pruebas siguiendo los principios de la pirámide de testing.
> - Priorizar las pruebas unitarias, de integración y de API para verificar la lógica, las validaciones y la persistencia.
> - Reservar las pruebas E2E para comportamientos que realmente necesitan verificarse mediante un navegador.
> - Evaluar una suite completa en Chromium y una suite reducida de flujos críticos en Firefox y WebKit.
> - Mantener la cobertura CrossBrowser y responsive.
> - Revisar las instalaciones redundantes de dependencias y las oportunidades de optimización del workflow.
> - Evitar ejecuciones duplicadas y cancelar ejecuciones obsoletas.
> - Documentar las mediciones, decisiones y limitaciones sin afirmar mejoras que todavía no hayan sido verificadas.

Resultado:

Se realizaron benchmarks con 1.000, 20.000 y 100.000 contactos ficticios. Con 20.000 contactos, todas las operaciones medidas presentaron tiempos de respuesta HTTP inferiores a 10 ms de p95 en el entorno local.

Estos resultados permitieron justificar la decisión de conservar las consultas y los índices existentes, evitando optimizaciones prematuras.

Por otra parte, se redujeron las ejecuciones E2E por Pull Request de 78 a 50, manteniendo la cobertura de Chromium, Firefox y WebKit, además de la posibilidad de ejecutar la suite completa manualmente.

## Revisión de las propuestas de IA

Durante el desarrollo hubo distintas propuestas de la IA que decidí corregir, adaptar o descartar.

**Autenticación y autorización**

La IA propuso incorporar mecanismos de autenticación y autorización para restringir el acceso a la aplicación.

Desde el comienzo consideré que, para el alcance de esta prueba técnica, podíamos asumir a nivel funcional que el usuario ya estaba autenticado y autorizado para gestionar los contactos. Por este motivo, decidí no implementar un sistema de autenticación que ampliara innecesariamente el alcance del proyecto.

Esto no significa que exista una autenticación real en la demostración. Dejé documentada esta limitación y la necesidad de incorporar estos mecanismos antes de utilizar la aplicación en un entorno productivo con datos reales.

**Estrategia de pruebas E2E**

En distintas etapas, la IA propuso ampliar la cobertura mediante pruebas E2E para nuevas funcionalidades y escenarios.

Consideré que ejecutar todas estas pruebas en cada navegador y resolución resultaba demasiado costoso para el alcance del proyecto, especialmente teniendo en cuenta la cantidad de pruebas unitarias y de integración existentes.

Decidí reorganizar la estrategia siguiendo la pirámide de testing, priorizando las pruebas de menor coste y reservando las E2E para los flujos más importantes, sin perder la cobertura CrossBrowser.

**Diseño de interfaz**

Realicé distintas correcciones sobre las propuestas visuales de la IA, principalmente relacionadas con la paleta de colores, la presentación del directorio de contactos y la distribución de los elementos en dispositivos móviles.

Mi objetivo fue mantener una interfaz coherente con la identidad visual de RedEMC y evitar que las decisiones estéticas perjudicaran la usabilidad.

**Diagramas de secuencia**

Durante la etapa de especificación, solicité correcciones en los diagramas de secuencia para representar adecuadamente los escenarios alternativos y el tratamiento de errores.

Entre ellos, la conservación de los datos ingresados ante una validación fallida y la distinción entre un error al guardar un contacto y un error al actualizar el listado después de haberlo guardado correctamente.

Estas correcciones permitieron definir mejor el comportamiento esperado antes de comenzar con la implementación.

## Aprendizajes

Esta prueba me permitió profundizar mis conocimientos en PHP y su ecosistema, además de trabajar con tecnologías que no suelo utilizar habitualmente en mis proyectos, como jQuery y AJAX. Me resultó interesante desarrollar una aplicación dinámica utilizando estas herramientas, sin recurrir a los frameworks de frontend que utilizo con mayor frecuencia.

También pude profundizar en el análisis del rendimiento de consultas MySQL mediante EXPLAIN ANALYZE, el aprovechamiento de índices, el control de concurrencia mediante ETag e If-Match y la optimización de los tiempos de ejecución de un pipeline de integración continua.

Por otra parte, cada vez estoy más convencido de las ventajas de utilizar Spec-Driven Development en proyectos desarrollados con asistencia de IA. Si bien ya venía aplicando esta metodología en otros proyectos, en esta oportunidad decidí hacerlo de una manera más rigurosa, prestando especial atención a la documentación, la calidad del código, las pruebas automatizadas, la seguridad y el flujo de trabajo con Git.

Considero que esto me permitió acercarme aún más a un entorno de desarrollo profesional, aplicando de forma conjunta muchos de los conocimientos adquiridos durante la carrera.

Finalmente, esta experiencia reforzó mi postura sobre el uso de la IA en el desarrollo de software. Considero que su mayor potencial está en combinar la capacidad de estas herramientas con el criterio técnico del desarrollador, siendo capaz de evaluar sus propuestas, identificar cuándo una solución resulta innecesariamente compleja y verificar que la implementación cumpla con lo esperado.
