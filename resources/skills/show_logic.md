---
name: logics-show
description: Guide for creating ShowLogics in the project
globs: app/Logics/**/*ShowLogic.php
---

### AI Agent Skills Guide: Logics (ShowLogic)

This guide details how to create and use `Logics` within this project's ecosystem, specifically `ShowLogic`. These components encapsulate the business logic for retrieving a single resource and are used in controllers via dependency injection.

#### 1. Usage from the Controller

`Logics` are injected directly into controller methods along with Data Objects.

```php
class UserController extends Controller
{
    public function show(UserShowData $data, UserShowLogic $logic): JsonResponse
    {
        // Execute the logic's run method passing the received data
        return $logic->run($data);
    }
}
```

#### 2. Logic Lifecycle

The main execution flow of a `ShowLogic` follows this order:

1.  `before()`: Pre-validations and finding the model by ID (default behavior).
2.  `action()`: Business logic execution (querying the model).
3.  `after()`: Additional logic after the record is retrieved.
4.  `response()`: Returning the response with the resource or `HTTP 404 Not Found`.

> **IMPORTANT**: Do NOT override the `action()` method when extending `ShowLogic`. The base class already handles finding the model. Declare eager-loaded relations in `with()`; override `makeQuery()` only when you need custom query constraints. Only override `action()` when extending the base `Logic` class directly.

#### 3. Validations and Model Finding in `before()`

By default, `ShowLogic` tries to find the model using `$this->input->id`. If not found, it returns an error with status code 404.

```php
protected function before(): bool
{
    // Default implementation:
    // $foundModel = $this->model->find($this->input->id);
    // if (is_null($foundModel)) {
    //     return $this->error(message: 'Not Found', status: Http::NotFound);
    // }
    // $this->model = $foundModel;

    // You can add extra validations here
    if (! auth()->user()->can('view', $this->model)) {
        return $this->error('Unauthorized', status: Http::Forbidden);
    }

    return true;
}
```

#### 4. Eager Loading with `with()` and Custom Query with `makeQuery()`

By default, `ShowLogic::makeQuery()` looks for a `scopeShow()` or `show()` method on the model, or uses `where('id', $this->input->id)`, and then applies the relations declared in `with()`. Declare eager-loaded relations in `with()` instead of overriding `makeQuery()` just to call `with(...)`:

```php
/**
 * @return array<int, string>
 */
protected function with(): array
{
    return ['roles', 'profile'];
}
```

Override `makeQuery()` only when you need custom constraints or base query logic. If you override it, call `parent::makeQuery()` so the relations declared in `with()` are preserved:

```php
protected function makeQuery(): Builder
{
    return parent::makeQuery()->where('is_active', true);
}
```

#### 5. Post-Action Logic with `after()`

Executed after the query has been processed.

```php
protected function after(): bool
{
    // Additional logic, e.g., logging
    Log::info("Viewed record: " . $this->model->id);

    return true;
}
```

#### 6. Response Transformation with `withResource()`

Allows transforming the found model before sending it to the final response.

```php
protected function withResource(): mixed
{
    return new UserResource($this->model);
}
```

#### Full Implementation Example

```php
class UserShowLogic extends ShowLogic
{
    public function __construct(User $model)
    {
        parent::__construct($model);
    }

    public function run(Data $input): JsonResponse|StreamedResponse
    {
        // The base class logic() method handles the lifecycle
        return $this->logic($input);
    }

    protected function before(): bool
    {
        if (! parent::before()) return false;

        return auth()->user()->can('view', $this->model);
    }

    protected function with(): array
    {
        return ['roles', 'profile'];
    }

    protected function withResource(): mixed
    {
        return new UserResource($this->model);
    }
}
```
