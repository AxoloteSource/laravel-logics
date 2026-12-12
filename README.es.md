# Laravel Logics

[![Latest Version on Packagist](https://img.shields.io/packagist/v/axolote-source/laravel-logics.svg?style=flat-square)](https://packagist.org/packages/axolote-source/laravel-logics)
[![Total Downloads](https://img.shields.io/packagist/dt/axolote-source/laravel-logics.svg?style=flat-square)](https://packagist.org/packages/axolote-source/laravel-logics)

Una librería para Laravel que proporciona una forma estructurada de manejar la lógica de negocio mediante clases especializadas (Logics) inyectadas en los controladores. Este enfoque ayuda a mantener los controladores delgados y promueve la reutilización del código y la capacidad de prueba.

## Índice

- [Instalación](#instalación)
- [Skills para Agentes de IA](#skills-para-agentes-de-ia)
  - [Skills Disponibles](#skills-disponibles)
  - [Cómo usarlos](#cómo-usarlos)
- [Concepto Principal: Logics](#concepto-principal-logics)
  - [Clase Logic Base](#clase-logic-base)
  - [Cómo se ejecuta un Logic](#cómo-se-ejecuta-un-logic)
  - [Mapa de clases de Logic](#mapa-de-clases-de-logic)
- [Logics Especializados](#logics-especializados)
  - [1. IndexLogic](#1-indexlogic)
    - [Ordenamiento](#ordenamiento)
  - [2. StoreLogic](#2-storelogic)
  - [3. ShowLogic](#3-showlogic)
  - [4. UpdateLogic](#4-updatelogic)
  - [5. DeleteLogic](#5-deletelogic)
- [Flow: Ejecución de Logics Automatizada](#flow-ejecución-de-logics-automatizada)
  - [Ciclo de vida de una petición Flow](#ciclo-de-vida-de-una-petición-flow)
- [Beneficios](#beneficios)
- [Pruebas (Testing)](#pruebas-testing)
- [Licencia](#licencia)

## Instalación

Puedes instalar el paquete vía composer:

```bash
composer require axolote-source/laravel-logics
```

## Skills para Agentes de IA

Este paquete incluye un comando para instalar "skills" (reglas y guías) para agentes de IA como Codex, Claude y Junie. Estos skills ayudan a la IA a entender cómo trabajar con los Logics en tu proyecto, proporcionando contexto sobre el ciclo de vida, validaciones y convenciones de nombres.

Para instalar los skills, ejecuta:

```bash
php artisan logics:install-skills
```

### Skills Disponibles
Una vez instalados, los siguientes skills estarán disponibles para tu agente de IA:

- **logics-index**: Instrucciones para listar recursos, paginación y filtrado.
- **logics-store**: Guía para crear nuevos recursos y llenado automático de modelos.
- **logics-show**: Instrucciones para recuperar un solo registro.
- **logics-update**: Guía para actualizar recursos existentes.
- **logics-delete**: Instrucciones para eliminar registros (eliminación física o lógica).
- **logics-endpoint**: Guía completa sobre cómo vincular rutas, controladores, permisos (`isAllow`) y requisitos para crear nuevas funcionalidades, incluyendo pruebas (tests).

### Cómo usarlos
Cuando usas un agente de IA (como Junie, Codex o Claude), este detectará automáticamente estas reglas si las soporta. También puedes pedirle explícitamente al agente:
- "Crea un nuevo endpoint de index para el modelo Product usando el skill logics-index."
- "Implementa un StoreLogic para el modelo Order siguiendo logics-store."
- "Agrega una nueva ruta en `routes/modules/` y un permiso en `config/actions.php` usando la guía logics-endpoint."

## Concepto Principal: Logics

Los Logics son clases que encapsulan una acción específica sobre un modelo (o varios modelos). Siguen un flujo de ejecución predefinido:

1.  **`before()`**: Lógica de validación o preprocesamiento. Devuelve `bool`.
2.  **`action()`**: Ejecución de la lógica de negocio principal. Devuelve `self`.
3.  **`after()`**: Lógica de posprocesamiento (por ejemplo, registros, notificaciones). Devuelve `bool`.

### Clase Logic Base

La clase `Logic` es la base para todos los demás logics. Proporciona funcionalidad común como el manejo de errores y el formateo de respuestas. Úsala cuando tu acción no encaje en las operaciones CRUD estándar.

```php
use AxoloteSource\Logics\Logics\Logic;

class CustomActionLogic extends Logic {
    protected function before(): bool {
        // Lógica de validación
        return true;
    }

    protected function action(): self {
        // Lógica de negocio aquí
        return $this;
    }

    protected function after(): bool {
        // Lógica pos-acción
        return true;
    }
}
```

### Cómo se ejecuta un Logic

`run()` se declara en cada Logic concreto. La mayoría de las implementaciones simplemente delegan en `logic()`, que ejecuta el pipeline y construye la respuesta. `lazyRun()` ejecuta el mismo pipeline pero devuelve la instancia del Logic en lugar de una respuesta, para que quien lo invoca pueda inspeccionar los datos de la respuesta y el error registrado después.

```mermaid
flowchart TD
    A["Controller → run(data)"] --> B["logic(input)"]
    LZ["lazyRun(data)"] --> P["pipeline(input)"]
    B --> P
    P --> C["ErrorContainer::resetErrors()<br/>aborted = false · guardar input"]
    C --> D{"initializer()"}
    D -->|false| AB["aborted = true"]
    D -->|true| E{"before()"}
    E -->|false| AB
    E -->|true| F{"validations() callables"}
    F -->|false| AB
    F -->|true| G["action()"]
    G --> H{"¿hasErrors()?"}
    H -->|sí| AB
    H -->|no| I{"after()"}
    I -->|false| AB
    I -->|true| Z["termina pipeline"]
    AB --> Z
    Z -->|"lazyRun()"| K["return $this"]
    Z -->|"logic() · abortado"| M["getError() → Response::error(...)"]
    Z -->|"logic() · sin errores"| L["response() → withResource()"]
    L --> N["JsonResponse / StreamedResponse"]
    M --> N
```

Detalles que el diagrama deja explícitos:

- El pipeline es compartido: `logic()` y `lazyRun()` llaman a `pipeline()`. Solo `logic()` convierte el resultado en respuesta.
- `action()` devuelve `self` por legibilidad, pero el pipeline **ignora el valor de retorno**. Los resultados se comparten a través de la instancia (`$this->response`, `$this->model`, etc.).
- `error()` (del trait `CoreLogic`) registra un mensaje, datos opcionales y un estado `Http` en el `ErrorContainer` estático, y devuelve `false`. Por eso cualquier `before()` o `after()` puede abortar con `return $this->error(...)`.
- `validations()` devuelve callables; un solo `false` aborta el pipeline antes de que se ejecute `action()`.
- Cuando el pipeline aborta, `logic()` devuelve `Response::error(...)` mediante `getError()`. `lazyRun()` nunca construye una respuesta: devuelve el Logic para que quien lo invoca pueda inspeccionar el error sin producir una.
- `ShowLogic`, `UpdateLogic` y `DeleteLogic` agregan el trait `ValidateNotFound`, cuyo `initializer()` resuelve el registro con `makeQuery()->first()` y devuelve `404` cuando no existe.

### Mapa de clases de Logic

```mermaid
classDiagram
    class Logic {
        <<abstract>>
        #Data input
        #Collection response
        +Model model
        +lazyRun(Data) static
        #logic(Data) JsonResponse|StreamedResponse
        #getError() JsonResponse
        #initializer() bool
        #before()* bool
        #validations() array
        #action()* Logic
        #after()* bool
        #response() JsonResponse
        #withResource() mixed
    }

    class CoreLogic {
        <<trait>>
        +error(string, array, Http) false
    }

    class ValidateNotFound {
        <<trait>>
        #makeQuery() Builder
    }

    class IndexLogic {
        +action() self
        +makeQuery() Builder
        +runQueryFilters(array) Builder
        +runQueryWithSearch(string) Builder
        +runQueryWithOrder(Builder, string, string) Builder
    }

    class StoreLogic {
        +action() self
    }

    class ShowLogic {
        +action() self
        +makeQuery() Builder
    }

    class UpdateLogic {
        +action() Logic
        +makeQuery() Builder
    }

    class DeleteLogic {
        +action() Logic
        +makeQuery() Builder
    }

    Logic <|-- IndexLogic
    Logic <|-- StoreLogic
    Logic <|-- ShowLogic
    Logic <|-- UpdateLogic
    Logic <|-- DeleteLogic

    Logic ..> CoreLogic : usa
    ShowLogic ..> ValidateNotFound : usa
    UpdateLogic ..> ValidateNotFound : usa
    DeleteLogic ..> ValidateNotFound : usa
```

Qué cambia cada especialización:

| Logic | `initializer()` | `action()` | Respuesta por defecto |
|---|---|---|---|
| `IndexLogic` | — | Construye la query, aplica filtros/búsqueda/orden y pagina | `206` data table |
| `StoreLogic` | — | `fill($input)->save()` | `201` |
| `ShowLogic` | `ValidateNotFound` resuelve el registro o `404` | Recolecta el modelo | `200` |
| `UpdateLogic` | `ValidateNotFound` resuelve el registro o `404` | `fill($input)->save()` | `200` |
| `DeleteLogic` | `ValidateNotFound` resuelve el registro o `404` | Recolecta y luego `delete()` | `204` |

Las clases `Flow*LogicBase` reutilizan estos cinco Logics y agregan resolución dinámica de modelos y autorización; ese ciclo de vida se muestra en la siguiente sección.

## Logics Especializados

El paquete incluye clases abstractas preconstruidas para operaciones CRUD estándar:

### 1. IndexLogic
Se utiliza para listar recursos. Incluye soporte integrado para:
-   **Paginación**: Manejo automático de `limit` y `page`.
-   **Filtrado**: Sistema flexible para aplicar filtros a la consulta.
-   **Búsqueda**: Funcionalidad de búsqueda básica en una columna especificada.
-   **Ordenamiento**: Ordena los resultados por una columna y dirección dadas.

#### Ordenamiento

El input `IndexData` acepta dos parámetros para ordenar los resultados:

| Parámetro  | Tipo   | Por defecto | Descripción                                                              |
|------------|--------|-------------|--------------------------------------------------------------------------|
| `order_by` | string | `id`        | La columna (o alias) por la que se va a ordenar.                         |
| `order`    | string | `asc`       | La dirección del ordenamiento: `asc` o `desc`.                           |

El `IndexLogic` expone dos propiedades protegidas para controlar qué campos están permitidos y cómo se mapean:

- `protected array $allowOrderByFields = [];` — Lista blanca de columnas y nombres de relaciones que pueden usarse para ordenar. Cuando está vacía, se permite **cualquier columna plana**, pero las relaciones quedan denegadas. Para permitir `user.name`, incluye `'user'`; en rutas anidadas, incluye cada segmento de relación.
- `protected array $aliasOrderBy = [];` — Mapa de alias (`'alias' => 'columna_real'`). Si el `order_by` recibido coincide con una key, se traduce a la columna correspondiente de la base de datos antes de aplicarse.

El ordenamiento también soporta columnas de relaciones mediante la notación con punto `relacion.columna` (por ejemplo `user.name`), realizando automáticamente el join de la tabla relacionada cuando el nombre de la relación está declarado en `allowOrderByFields`.

```php
class ProductIndexLogic extends IndexLogic
{
    public function __construct()
    {
        parent::__construct(new Product());
    }

    protected array $allowOrderByFields = ['id', 'name', 'price', 'category'];

    protected array $aliasOrderBy = [
        'category_name' => 'category.name',
    ];

    public function run(Data $input): JsonResponse
    {
        return $this->logic($input);
    }
}
```

Ejemplo de petición:

```
GET /products?order_by=name&order=desc
GET /products?order_by=category_name&order=asc
```

### 2. StoreLogic
Se utiliza para crear nuevos recursos. Maneja:
-   Mapeo de datos desde `input` al `model`.
-   Guardado automático del modelo.

### 3. ShowLogic
Se utiliza para recuperar un solo recurso por su ID o un atributo específico.

### 4. UpdateLogic
Se utiliza para actualizar un recurso existente. Similar a `StoreLogic`, pero trabaja sobre una instancia de modelo existente.

### 5. DeleteLogic
Se utiliza para eliminar un recurso. Puede manejar eliminaciones permanentes y lógicas (soft deletes).

## Flow: Ejecución de Logics Automatizada

El subpaquete `Flow` permite una forma más automatizada de manejar las operaciones CRUD mapeando rutas a modelos y recursos de forma dinámica.

Utiliza traits como `FlowLogic` para:
-   Validar si un modelo está permitido para la operación actual.
-   Transformar automáticamente el resultado utilizando el Eloquent Resource mapeado.
-   Manejar permisos basados en las acciones del usuario.

Componentes de ejemplo de Flow:
-   `FlowIndexLogicBase`: Base para listado automatizado.
-   `FlowStoreLogicBase`: Base para creación automatizada.
-   `FlowShowLogicBase`: Base para recuperación automatizada de un solo recurso.
-   `FlowUpdateLogicBase`: Base para actualización automatizada.
-   `FlowDeleteLogicBase`: Base para eliminación automatizada.

> **Nota de seguridad (cambio incompatible):** La autorización de modelos en Flow es deny-by-default. Los modelos deben declararse en `publicModels()` para ser públicos; cualquier otro modelo debe mapearse en `isAllow()` a una acción que se valida contra el usuario autenticado. Los modelos que no son públicos ni están mapeados ahora devuelven `403` en lugar de ejecutarse sin autorización. Configura `allowedModels()`, `publicModels()` e `isAllow()` en consecuencia.

### Ciclo de vida de una petición Flow

Flow reemplaza el modelo fijado en el constructor por el parámetro de ruta `{model}`. La clave de ruta se resuelve mediante `allowedModels()`, y la autorización es deny-by-default: el modelo debe estar en `publicModels()` o mapeado en `isAllow()`.

```mermaid
sequenceDiagram
    autonumber
    participant Client
    participant T as TransactionMiddleware
    participant C as Controller
    participant L as Flow*Logic
    participant F as FlowLogic + traits de autorización
    participant M as Modelo Eloquent

    Client->>T: petición HTTP
    T->>T: beginTransaction()
    Note right of T: se omite en peticiones GET
    T->>C: next(request)
    C->>L: run(input)
    L->>L: leer clave del modelo
    L->>F: validIsAllowModel()
    Note over F: clave no está en allowedModels() → 404
    F-->>L: modelo permitido
    L->>F: validateAction()
    Note over F: clave en publicModels() → permitido<br/>clave en isAllow() + usuario belongsToAction() → permitido<br/>en otro caso → 403
    F-->>L: autorizado
    L->>M: new Model() / validateAndCreate(input)
    L->>L: pipeline logic(input)
    L->>F: withResource()
    F-->>L: Resource o Resource::collection()
    L-->>C: JsonResponse
    C-->>T: response
    alt status >= 400
        T-->>Client: rollBack() + response
    else status < 400
        T-->>Client: commit() + response
    end
```

Notas:

- `FlowIndexLogicBase`, `FlowShowLogicBase` y `FlowDeleteLogicBase` usan `WithoutValidate`, cuyo `initializer()` hace las validaciones después de leer la clave del modelo desde el input.
- `FlowStoreLogicBase` y `FlowUpdateLogicBase` usan `WithValidates`, cuyo `run()` hace las validaciones primero y luego construye el Data con `validates()[modelKey]::validateAndCreate(...)`.
- `FlowLogic::withResource()` mapea la clave de ruta al Resource devuelto por `resources()`; las claves no mapeadas usan la colección de respuesta sin transformar.

## Beneficios
-   **Código Estructurado**: Pasos de ejecución claramente definidos (`before`, `action`, `after`).
-   **Consistencia**: Forma estandarizada de manejar CRUD en toda la aplicación.
-   **Reutilización**: La lógica central está desacoplada de los controladores.
-   **Extensibilidad**: Fácil de extender las clases base para agregar comportamientos personalizados.

## Pruebas (Testing)

Para ejecutar las pruebas del paquete, instala las dependencias y ejecuta PHPUnit:

```bash
composer install
vendor/bin/phpunit
```

## Licencia
MIT
