---
name: logics-store
description: Guide for creating StoreLogics in the project
globs: app/Logics/**/*StoreLogic.php
---

### AI Agent Skills Guide: Logics (StoreLogic)

This guide details how to create and use `Logics` within this project's ecosystem, specifically `StoreLogic`. These components encapsulate the business logic for creating new resources and are used in controllers via dependency injection.

#### 1. Usage from the Controller

`Logics` are injected directly into controller methods along with Data Objects.

```php
class UserController extends Controller
{
    public function store(UserStoreData $data, UserStoreLogic $logic): JsonResponse
    {
        // Execute the logic's run method passing the received data
        return $logic->run($data);
    }
}
```

#### 2. Logic Lifecycle

The main execution flow of a `StoreLogic` follows this order:

1.  `before()`: Pre-validations and business rules.
2.  `action()`: Business logic execution (filling the model and saving).
3.  `after()`: Additional logic after the model is saved (e.g., sending emails).
4.  `response()`: Returning the response with `HTTP 201 Created`.

#### 3. Validations in `before()`

Used for business rules or permissions. If it returns `false`, execution stops and an error is returned. Use the `error()` method inherited from `CoreLogic`.

```php
protected function before(): bool
{
    if (! auth()->user()->can('create_users')) {
        return $this->error(
            message: 'You do not have permission to create users.',
            status: Http::Forbidden
        );
    }

    return true; // Continue execution
}
```

#### 4. Automatic Action Logic

`StoreLogic` provides a default `action()` implementation that fills the model with input data and saves it.

```php
public function action(): self
{
    // Default implementation:
    // $this->model->fill($this->input->toArray())->save();
    // $this->response = collect($this->model->toArray());

    return $this;
}
```

Reserve `action()` overrides for genuinely custom persistence flows. Do not override it just to assign or calculate fields; prepare those values on `$this->input` in `before()`.

#### 5. Eager Loading with `with()`

Declare eager-loaded relations in `with()` instead of calling `$this->model->load(...)` in `withResource()`. `StoreLogic::action()` saves the model and then loads the relations declared in `with()`:

```php
/**
 * @return array<int, string>
 */
protected function with(): array
{
    return ['roles', 'profile'];
}
```

#### 6. Initializing values before saving in `before()`

`StoreLogic::action()` persists `$this->input->toArray()`. Any value that is normalized or calculated by the logic (dates, totals, amounts, statuses, IDs, references, creator, etc.) must be initialized on `$this->input->...` inside `before()`. **Do not assign those values directly to `$this->model` and do not override `action()` for this.**

If a field is calculated by the logic and must not be sent by the client, declare it in the Data store object with `#[Prohibited]` and a default value:

```php
use Spatie\LaravelData\Attributes\Validation\Prohibited;

class PaymentStoreData extends Data
{
    public function __construct(
        #[Required, IntegerType, Exists('students', 'id')]
        public int $student_id,
        #[Required, Date, BeforeOrEqual('today')]
        public string $paid_on,
        #[Required, IntegerType]
        public int $method_id,
        /**
         * @var array<int, PaymentItemData>
         */
        #[DataCollectionOf(PaymentItemData::class)]
        #[Rule('required', 'array', 'min:1')]
        public array $items,
        #[Sometimes, Nullable, Numeric, Min(0)]
        public ?float $discount_amount = null,
        #[Sometimes, Nullable, IntegerType]
        public ?int $status_id = null,
        #[Sometimes, Nullable, StringType, Max(1000)]
        public ?string $notes = null,
        #[Prohibited]
        public string $subtotal = '',
        #[Prohibited]
        public string $amount = '',
        #[Prohibited]
        public ?string $paid_at = null,
        #[Prohibited]
        public ?int $created_by = null,
    ) {}
}
```

Then normalize and calculate the values in `before()` and assign them to the input:

```php
$this->input->status_id = $statusId;
$this->input->discount_amount = $discountAmount;
$this->input->subtotal = number_format($subtotal, 2, '.', '');
$this->input->amount = number_format($amount, 2, '.', '');
$this->input->paid_on = Carbon::parse($this->input->paid_on)->toDateString();
$this->input->paid_at = $statusId === PaymentStatus::Paid->id()
    ? Carbon::now()->toDateTimeString()
    : null;
$this->input->created_by = $this->resolveLocalUser()?->id;
```

The base `action()` will fill and save the model with those values.

#### 7. Post-Action Logic with `after()`

Executed after the model has been saved to the database. Useful for side effects.

```php
protected function after(): bool
{
    // Logic after saving, e.g., assigning default roles
    $this->model->assignRole('user');

    return true;
}
```

#### 8. Response Transformation with `withResource()`

Allows transforming the created model before sending it to the final response.

```php
protected function withResource(): mixed
{
    return new UserResource($this->model);
}
```

#### Full Implementation Example

```php
class UserStoreLogic extends StoreLogic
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
        // Check for specific conditions
        if (User::where('email', $this->input->email)->exists()) {
             return $this->error('Email already exists');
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
