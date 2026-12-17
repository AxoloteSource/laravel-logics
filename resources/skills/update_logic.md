---
name: logics-update
description: Guide for creating UpdateLogics in the project
globs: app/Logics/**/*UpdateLogic.php
---

### AI Agent Skills Guide: Logics (UpdateLogic)

This guide details how to create and use `Logics` within this project's ecosystem, specifically `UpdateLogic`. These components encapsulate the business logic for updating existing resources and are used in controllers via dependency injection.

#### 1. Usage from the Controller

`Logics` are injected directly into controller methods along with Data Objects.

```php
class UserController extends Controller
{
    public function update(UserUpdateData $data, UserUpdateLogic $logic): JsonResponse
    {
        // Execute the logic's run method passing the received data
        return $logic->run($data);
    }
}
```

#### 2. Logic Lifecycle

The main execution flow of an `UpdateLogic` follows this order:

1.  `before()`: Pre-validations and business rules. By default, it finds the model by `$this->input->id`.
2.  `action()`: Business logic execution (filling the model and saving).
3.  `after()`: Additional logic after the model is updated (e.g., logging changes).
4.  `response()`: Returning the response with `HTTP 200 OK`.

#### 3. Validations in `before()`

Used for business rules or permissions. By default, `UpdateLogic` uses `before()` to find the model by ID. If not found, it returns a 404 error.

```php
protected function before(): bool
{
    // Default implementation:
    // $foundModel = $this->model->find($this->input->id);
    // if (is_null($foundModel)) {
    //     return $this->error(message: 'Not Found', status: Http::NotFound);
    // }
    // $this->model = $foundModel;

    if (! auth()->user()->can('update_users')) {
        return $this->error(
            message: 'You do not have permission to update users.',
            status: Http::Forbidden
        );
    }

    return parent::before(); // Always call parent::before() to ensure the model is found
}
```

#### 4. Automatic Action Logic

`UpdateLogic` provides a default `action()` implementation that fills the model with input data and saves it.

```php
public function action(): self
{
    // Default implementation:
    // $this->model->fill($this->input->toArray());
    // $this->model->save();
    // $this->response = collect($this->model);

    return $this;
}
```

> **IMPORTANT**: Do NOT override the `action()` method when extending `UpdateLogic`. The base class already handles filling and saving the model. Override `after()` for side effects (e.g., logging, notifications). Only override `action()` when extending the base `Logic` class directly.

#### 5. Eager Loading with `with()`

By default, `UpdateLogic::makeQuery()` finds the model by `$this->input->id` and applies the relations declared in `with()`. Declare eager-loaded relations in `with()` instead of calling `$this->model->load(...)` in `withResource()` or overriding `makeQuery()` just to call `with(...)`:

```php
/**
 * @return array<int, string>
 */
protected function with(): array
{
    return ['roles', 'profile'];
}
```

Override `makeQuery()` only when you need custom constraints, locks, or base query logic. If you override it, call `parent::makeQuery()` so the relations declared in `with()` are preserved:

```php
protected function makeQuery(): Builder
{
    return parent::makeQuery()->lockForUpdate();
}
```

#### 6. Initializing values to update in `before()`

`UpdateLogic::action()` persists `$this->input->toArray()`. Any value that is normalized or calculated by the logic (dates, totals, amounts, statuses, IDs, concatenated notes, etc.) must be initialized on `$this->input->...` inside `before()`, just like in `StoreLogic`. **Do not assign business, normalized or calculated fields directly to `$this->model` in `before()`**; the base `action()` fills the model from `$this->input->toArray()`, so direct model assignments can be overwritten or leave the model and input out of sync.

Keep optional input fields (`Optional`) untouched when the client did not send them so the model preserves its current value. Assign only the fields that must be persisted, including every calculated field, even when its resulting value is `null`.

If a field is calculated by the logic and must not be sent by the client, declare it in the Data object with `#[Prohibited]` and a default value:

```php
use Spatie\LaravelData\Attributes\Validation\Prohibited;

class PaymentUpdateData extends Data
{
    public function __construct(
        #[FromRouteParameter('payment')]
        public int $id,
        #[Nullable, IntegerType]
        public int|Optional|null $status_id,
        #[Numeric, Min(0)]
        public float|Optional $discount_amount,
        #[Prohibited]
        public string $subtotal = '',
        #[Prohibited]
        public string $amount = '',
        #[Prohibited]
        public ?string $paid_at = null,
    ) {}
}
```

Then initialize the values in `before()`:

```php
$this->input->discount_amount = $discountAmount;
$this->input->status_id = $statusId;
$this->input->subtotal = number_format($itemsTotal, 2, '.', '');
$this->input->amount = number_format($amount, 2, '.', '');
$this->input->paid_at = $statusId === PaymentStatus::Paid->id()
    ? ($payment->paid_at?->toDateTimeString() ?? Carbon::now()->toDateTimeString())
    : null;
```

The base `action()` will fill and save the model with those values.

#### 7. Post-Action Logic with `after()`

Executed after the model has been updated in the database. Useful for side effects or logging.

```php
protected function after(): bool
{
    // Logic after updating
    Log::info("User {$this->model->id} has been updated.");

    return true;
}
```

#### 8. Response Transformation with `withResource()`

Allows transforming the updated model before sending it to the final response.

```php
protected function withResource(): mixed
{
    return new UserResource($this->model);
}
```

#### Full Implementation Example

```php
class UserUpdateLogic extends UpdateLogic
{
    public function __construct(User $model)
    {
        parent::__construct($model);
    }

    public function run(Data $input): JsonResponse
    {
        // The base class logic() method handles the lifecycle
        return $this->logic($input);
    }

    protected function before(): bool
    {
        if (! parent::before()) {
            return false;
        }

        // Additional checks, for example, if the user owns the record
        if ($this->model->user_id !== auth()->id()) {
            return $this->error('Unauthorized access to this resource', status: Http::Forbidden);
        }

        return true;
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
