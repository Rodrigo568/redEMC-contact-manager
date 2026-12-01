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

## Modelo de datos

| Columna    | Tipo propuesto  | Restricción                         |
| ---------- | --------------- | ----------------------------------- |
| id         | BIGINT UNSIGNED | Clave primaria autoincremental      |
| name       | VARCHAR(150)    | NOT NULL                            |
| email      | VARCHAR(254)    | NOT NULL, UNIQUE                    |
| phone      | CHAR(9)         | NULL, UNIQUE                        |
| created_at | TIMESTAMP       | NOT NULL, DEFAULT CURRENT_TIMESTAMP |

InnoDB, utf8mb4, collation insensible a mayúsculas y sensible a acentos compatible con MySQL 8.4, índice compuesto en created_at e id. La unicidad se garantiza en la base de datos incluso con solicitudes concurrentes. El teléfono es texto para conservar el cero inicial y NULL permite múltiples contactos sin teléfono. Verificar la collation y el esquema con pruebas reales.

## Estándares y calidad

- PSR-1 y PSR-12 para estilo; PSR-4 para autoloading; PSR-3 para logging mediante Monolog.
- PSR-7, PSR-15 y PSR-17 para HTTP, middleware y factories cuando se incorpore una implementación existente. El arranque mínimo no pretende cumplir estos tres estándares todavía.
- Tipado estricto, nombres en inglés, PHPDoc para contratos, excepciones y tipos no expresables directamente. Evitar comentarios redundantes.
- PHPStan, PHP_CodeSniffer y PHPUnit; Playwright para flujos de usuario. Dependencias con lockfiles y revisión de vulnerabilidades.
- OpenAPI como contrato de API; Swagger UI como visualización del mismo documento, sin duplicar la especificación en atributos PHP.

## Decisiones y límites

MVC con Service y Repository en lugar de un framework completo: facilita probar reglas de negocio y persistencia de manera independiente, a cambio de más componentes. No implementar un framework HTTP propio completo.

Paginación en servidor e índices antes de introducir caché: menor complejidad y sin invalidación externa. Medir antes de incorporar Redis. Búsqueda parcial y OFFSET tienen límites con grandes volúmenes.

No exigir autenticación para evaluar la demo (suponemos que el usuario está authenticated y con la autorizacion pertinente...); prever extensión mediante middleware. Esto no convierte la demo pública en un sistema protegido para datos reales.

Docker Compose para desarrollo y pruebas; Dockerfile para Railway. CI con GitHub Actions y despliegue desde main tras verificaciones. No se necesitan varios repositorios ni servicios de frontend independientes.
