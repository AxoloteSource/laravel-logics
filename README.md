# Laravel Logics

[![Latest Version on Packagist](https://img.shields.io/packagist/v/axolote-source/laravel-logics.svg?style=flat-square)](https://packagist.org/packages/axolote-source/laravel-logics)
[![Total Downloads](https://img.shields.io/packagist/dt/axolote-source/laravel-logics.svg?style=flat-square)](https://packagist.org/packages/axolote-source/laravel-logics)

A library for Laravel that provides a structured way to handle business logic using specialized classes (Logics) injected into controllers. This approach helps keep controllers thin and promotes code reuse and testability.

## Table of Contents

- [Installation](#installation)
- [AI Agent Skills](#ai-agent-skills)
  - [Available Skills](#available-skills)
  - [How to use them](#how-to-use-them)
- [Core Concept: Logics](#core-concept-logics)
  - [Base Logic Class](#base-logic-class)
  - [How a Logic Executes](#how-a-logic-executes)
  - [Logic Class Map](#logic-class-map)
- [Specialized Logics](#specialized-logics)
  - [1. IndexLogic](#1-indexlogic)
    - [Ordering](#ordering)
  - [2. StoreLogic](#2-storelogic)
  - [3. ShowLogic](#3-showlogic)
  - [4. UpdateLogic](#4-updatelogic)
  - [5. DeleteLogic](#5-deletelogic)
- [Flow: Automated Logic Execution](#flow-automated-logic-execution)
  - [Flow Request Lifecycle](#flow-request-lifecycle)
- [Benefits](#benefits)
- [Testing](#testing)
- [License](#license)

## Installation

You can install the package via composer:

```bash
composer require axolote-source/laravel-logics
```

## AI Agent Skills

This package includes a command to install "skills" (rules and guides) for AI agents like Codex, Claude, and Junie. These skills help the AI understand how to work with the Logics in your project, providing context about lifecycle, validation, and naming conventions.

To install the skills, run:

```bash
php artisan logics:install-skills
```

### Available Skills
Once installed, the following skills will be available to your AI agent:

- **logics-index**: Instructions for listing resources, pagination, and filtering.
- **logics-store**: Guidance for creating new resources and automatic model filling.
- **logics-show**: Instructions for retrieving a single resource.
- **logics-update**: Guidance for updating existing resources.
- **logics-delete**: Instructions for removing resources (hard/soft deletes).
- **logics-endpoint**: Comprehensive guide on how to link routes, controllers, permissions (`isAllow`), and requirements for creating new features, including testing.

### How to use them
When you use an AI agent (like Junie, Codex, or Claude), it will automatically pick up these rules if it supports them. You can also explicitly ask the agent to:
- "Create a new index endpoint for the Product model using the logics-index skill."
- "Implement a StoreLogic for the Order model following logics-store."
- "Add a new route in `routes/modules/` and a permission in `config/actions.php` using the logics-endpoint guide."

## Core Concept: Logics

Logics are classes that encapsulate a specific action on a model (or multiple models). They follow a predefined execution flow:

1.  **`before()`**: Validation or pre-processing logic. Returns `bool`.
2.  **`action()`**: The main business logic execution. Returns `self`.
3.  **`after()`**: Post-processing logic (e.g., logging, notifications). Returns `bool`.

### Base Logic Class

The `Logic` class is the foundation for all other logics. It provides common functionality like error handling and response formatting. Use it when your action doesn't fit into standard CRUD operations.

```php
use AxoloteSource\Logics\Logics\Logic;

class CustomActionLogic extends Logic {
    protected function before(): bool {
        // Validation logic
        return true;
    }

    protected function action(): self {
        // Business logic here
        return $this;
    }

    protected function after(): bool {
        // Post-action logic
        return true;
    }
}
```

### How a Logic Executes

`run()` is declared by each concrete Logic. Most implementations simply delegate to `logic()`, which runs the pipeline and builds the response. `lazyRun()` runs the same pipeline but returns the Logic instance instead of a response, so the caller can inspect the response data and the recorded error afterwards.

```mermaid
flowchart TD
    A["Controller → run(data)"] --> B["logic(input)"]
    LZ["lazyRun(data)"] --> P["pipeline(input)"]
    B --> P
    P --> C["ErrorContainer::resetErrors()<br/>aborted = false · store input"]
    C --> D{"initializer()"}
    D -->|false| AB["aborted = true"]
    D -->|true| E{"before()"}
    E -->|false| AB
    E -->|true| F{"validations() callables"}
    F -->|false| AB
    F -->|true| G["action()"]
    G --> H{"hasErrors()?"}
    H -->|yes| AB
    H -->|no| I{"after()"}
    I -->|false| AB
    I -->|true| Z["pipeline ends"]
    AB --> Z
    Z -->|"lazyRun()"| K["return $this"]
    Z -->|"logic() · aborted"| M["getError() → Response::error(...)"]
    Z -->|"logic() · not aborted"| L["response() → withResource()"]
    L --> N["JsonResponse / StreamedResponse"]
    M --> N
```

Key details the diagram makes explicit:

- The pipeline is shared: `logic()` and `lazyRun()` both call `pipeline()`. Only `logic()` turns the result into a response.
- `action()` returns `self` for readability, but the pipeline **ignores the return value**. Results are shared through the instance (`$this->response`, `$this->model`, ...).
- `error()` (from the `CoreLogic` trait) records a message, optional data and an `Http` status in the static `ErrorContainer`, then returns `false`. That is why any `before()` or `after()` can abort with `return $this->error(...)`.
- `validations()` returns callables; a single `false` aborts the pipeline before `action()` runs.
- When the pipeline aborts, `logic()` returns `Response::error(...)` through `getError()`. `lazyRun()` never builds a response: it returns the Logic so the caller can inspect the error without producing one.
- `ShowLogic`, `UpdateLogic` and `DeleteLogic` add the `ValidateNotFound` trait, whose `initializer()` resolves the record with `makeQuery()->first()` and returns `404` when it does not exist.

### Logic Class Map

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

    Logic ..> CoreLogic : uses
    ShowLogic ..> ValidateNotFound : uses
    UpdateLogic ..> ValidateNotFound : uses
    DeleteLogic ..> ValidateNotFound : uses
```

What each specialization changes:

| Logic | `initializer()` | `action()` | Default response |
|---|---|---|---|
| `IndexLogic` | — | Builds the query, applies filters/search/order, paginates | `206` data table |
| `StoreLogic` | — | `fill($input)->save()` | `201` |
| `ShowLogic` | `ValidateNotFound` resolves the record or `404` | Collects the model | `200` |
| `UpdateLogic` | `ValidateNotFound` resolves the record or `404` | `fill($input)->save()` | `200` |
| `DeleteLogic` | `ValidateNotFound` resolves the record or `404` | Collects, then `delete()` | `204` |

The `Flow*LogicBase` classes reuse these five classes and add dynamic model resolution plus authorization; that lifecycle is shown in the next section.

## Specialized Logics

The package includes pre-built abstract classes for standard CRUD operations:

### 1. IndexLogic
Used for listing resources. It includes built-in support for:
-   **Pagination**: Automatic handling of `limit` and `page`.
-   **Filtering**: Flexible system for applying filters to the query.
-   **Search**: Basic search functionality on a specified column.
-   **Ordering**: Sort results by a given column and direction.

#### Ordering

The `IndexData` input accepts two parameters for sorting the results:

| Parameter  | Type   | Default | Description                                                          |
|------------|--------|---------|----------------------------------------------------------------------|
| `order_by` | string | `id`    | The column (or alias) to sort by.                                    |
| `order`    | string | `asc`   | The sort direction: `asc` or `desc`.                                |

The `IndexLogic` exposes two protected properties to control which fields are allowed and how they are mapped:

- `protected array $allowOrderByFields = [];` — Allowlist of columns and relation names that can be used for sorting. When empty, **any plain column** is allowed, but relations are denied. To allow `user.name`, include `'user'`; for nested paths, include every relation segment.
- `protected array $aliasOrderBy = [];` — Map of aliases (`'alias' => 'real_column'`). If the provided `order_by` matches a key, it is translated to the corresponding database column before being applied.

Ordering also supports related columns using the dot notation `relation.column` (e.g. `user.name`), automatically joining the related table when the relation name is declared in `allowOrderByFields`.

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

Request example:

```
GET /products?order_by=name&order=desc
GET /products?order_by=category_name&order=asc
```

### 2. StoreLogic
Used for creating new resources. It handles:
-   Data mapping from `input` to the `model`.
-   Automatic saving of the model.

### 3. ShowLogic
Used for retrieving a single resource by its ID or a specific attribute.

### 4. UpdateLogic
Used for updating an existing resource. Similar to `StoreLogic`, but works on an existing model instance.

### 5. DeleteLogic
Used for removing a resource. It can handle both hard and soft deletes.

## Flow: Automated Logic Execution

The `Flow` sub-package allows for a more automated way to handle CRUD operations by mapping routes to models and resources dynamically. 

It uses traits like `FlowLogic` to:
-   Validate if a model is allowed for the current operation.
-   Automatically transform the result using the mapped Eloquent Resource.
-   Handle permissions based on user actions.

Example components of Flow:
-   `FlowIndexLogicBase`: Base for automated listing.
-   `FlowStoreLogicBase`: Base for automated creation.
-   `FlowShowLogicBase`: Base for automated single resource retrieval.
-   `FlowUpdateLogicBase`: Base for automated updating.
-   `FlowDeleteLogicBase`: Base for automated deletion.

> **Security note (breaking change):** Flow model authorization is deny-by-default. Models must be declared in `publicModels()` to be publicly accessible; every other model must be mapped in `isAllow()` to an action checked against the authenticated user. Models that are neither public nor mapped now return `403` instead of running without authorization. Configure `allowedModels()`, `publicModels()` and `isAllow()` accordingly.

### Flow Request Lifecycle

Flow replaces the model fixed in the constructor with the `{model}` route parameter. The route key is resolved through `allowedModels()`, and authorization is deny-by-default: a model must be listed in `publicModels()` or mapped in `isAllow()`.

```mermaid
sequenceDiagram
    autonumber
    participant Client
    participant T as TransactionMiddleware
    participant C as Controller
    participant L as Flow*Logic
    participant F as FlowLogic + auth traits
    participant M as Eloquent Model

    Client->>T: HTTP request
    T->>T: beginTransaction()
    Note right of T: skipped for GET requests
    T->>C: next(request)
    C->>L: run(input)
    L->>L: read model key
    L->>F: validIsAllowModel()
    Note over F: key not in allowedModels() → 404
    F-->>L: model allowed
    L->>F: validateAction()
    Note over F: key in publicModels() → allowed<br/>key in isAllow() + user belongsToAction() → allowed<br/>otherwise → 403
    F-->>L: authorized
    L->>M: new Model() / validateAndCreate(input)
    L->>L: logic(input) pipeline
    L->>F: withResource()
    F-->>L: Resource or Resource::collection()
    L-->>C: JsonResponse
    C-->>T: response
    alt status >= 400
        T-->>Client: rollBack() + response
    else status < 400
        T-->>Client: commit() + response
    end
```

Notes:

- `FlowIndexLogicBase`, `FlowShowLogicBase` and `FlowDeleteLogicBase` use `WithoutValidate`, whose `initializer()` performs the checks after the model key is read from the input.
- `FlowStoreLogicBase` and `FlowUpdateLogicBase` use `WithValidates`, whose `run()` performs the checks first and then builds the Data object with `validates()[modelKey]::validateAndCreate(...)`.
- `FlowLogic::withResource()` maps the route key to the Resource returned by `resources()`; unmapped keys fall back to the raw response collection.

## Benefits
-   **Structured Code**: Clearly defined execution steps (`before`, `action`, `after`).
-   **Consistency**: Standardized way of handling CRUD across the application.
-   **Reusability**: Core logic is decoupled from controllers.
-   **Extensibility**: Easily extend base classes to add custom behavior.

## Testing

To run the package tests, install dependencies and execute PHPUnit:

```bash
composer install
vendor/bin/phpunit
```

## License
MIT
