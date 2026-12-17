---
name: logics-endpoint
description: Guide for creating API endpoints and routing using Logics
globs: routes/**/*.php, app/Http/Controllers/**/*.php, config/actions.php
---

### AI Agent Skills Guide: API Endpoints and Routing

This guide explains how to define API endpoints, set up routing, and link them to the appropriate `Logic` classes.

#### 1. Endpoint Mapping to Logics

Depending on the HTTP method and the desired action, you must use one of the specialized `Logic` classes and its corresponding skill:

- **GET (List)**: Use `IndexLogic`. Use the `logics-index` skill.
- **GET (Single Record)**: Use `ShowLogic`. Use the `logics-show` skill.
- **POST (Create)**: Use `StoreLogic`. Use the `logics-store` skill.
- **PUT (Update)**: Use `UpdateLogic`. Use the `logics-update` skill.
- **DELETE (Remove)**: Use `DeleteLogic`. Use the `logics-delete` skill.

#### 2. Routing Structure

Routes should be organized into modules to maintain a clean `routes/api.php` file.

**Example: `routes/api.php`**

```php
<?php

use Illuminate\Support\Facades\Route;

// General prefix for auth or other global modules
Route::prefix('')->group(base_path('routes/modules/auth.php'));

// Grouped by middleware (e.g., auth)
Route::middleware('auth:authxolote')->group(function () {
    // Nested prefixes for specific business logic
    Route::prefix('businesses/{id}/wallets')->group(base_path('/routes/modules/wallet.php'));
    Route::prefix('businesses/{id}/coupons')->group(base_path('/routes/modules/coupon.php'));
});
```

**Example: `routes/modules/coupon.php`**

```php
<?php

use App\Http\Controllers\V1\Coupon\CouponController;
use Illuminate\Support\Facades\Route;

Route::controller(CouponController::class)->group(function () {
    Route::get('', 'index')
        ->middleware('isAllow:rewards.coupons.index');

    Route::post('', 'store')
        ->middleware('isAllow:rewards.coupons.store');

    Route::get('{id}', 'show')
        ->middleware('isAllow:rewards.coupons.show');

    Route::put('{id}', 'update')
        ->middleware('isAllow:rewards.coupons.update');

    Route::delete('{id}', 'destroy')
        ->middleware('isAllow:rewards.coupons.destroy');
});
```

#### 3. Mandatory Middleware: `isAllow`

Every route must use the `isAllow` middleware to handle permissions. The format for the permission string is usually `module.submodule.action`.

#### 4. Permission Registration in `config/actions.php`

All permissions used in the `isAllow` middleware must be registered in the `config/actions.php` file, assigned to specific roles.

**Example: `config/actions.php`**

```php
<?php

return [
    'roles' => [
        'admin' => [
            // Admin usually has all permissions
        ],
        'customer' => [
            'rewards.coupons.index',
            'rewards.coupons.show',
            'rewards.wallets.index',
        ],
    ],
];
```

#### 5. Controller Implementation

The controller acts as a bridge, injecting the required `Data` object and `Logic` class.

```php
class CouponController extends Controller
{
    public function index(CouponIndexData $data, CouponIndexLogic $logic): JsonResponse
    {
        return $logic->run($data);
    }

    public function store(CouponStoreData $data, CouponStoreLogic $logic): JsonResponse
    {
        return $logic->run($data);
    }
}
```

#### 6. Do Not Override `action()`

The base `action()` already fills and saves the injected model using `$this->input`:

```php
$this->model->fill($this->input->toArray())->save();
```

**Never override `action()` unless it is strictly necessary** (for example, when the operation does not create, update, or delete the injected model, such as creating a different resource).

When you need to validate or prepare data before the model is saved:

1. Declare the required properties on the `Data` class. Use `#[Rule(['prohibited'])]` for fields that must not come from the request.
2. Validate business rules and initialize those properties on `$this->input` inside `before()` or in the callbacks returned by `validations()`.
3. Let the base `action()` persist the model.

```php
class CouponStoreData extends Data
{
    #[Rule(['prohibited'])]
    public ?string $application_id = null;

    #[Rule(['prohibited'])]
    public bool $active = true;

    public function __construct(
        #[FromRouteParameter('applicationId'), Rule(['required', 'exists:applications,id'])]
        public string $applicationId,
        #[Rule(['required', 'string', 'max:255'])]
        public string $name,
    ) {}
}

class CouponStoreLogic extends StoreLogic
{
    protected function before(): bool
    {
        $this->input->application_id = Application::query()
            ->where('active', true)
            ->findOrFail($this->input->applicationId)
            ->id;

        $this->input->name = trim($this->input->name);
        $this->input->active = true;

        return true;
    }
}
```

#### 7. Testing Requirements

Whenever you create a new endpoint, you MUST create a corresponding feature test to verify its behavior.

**Test Location:**
Tests should be stored in the following directory structure:
`tests/Feature/{Model}/{ModelLogicType}Test.php`

**Example:**

- `tests/Feature/Coupon/CouponIndexTest.php`
- `tests/Feature/Coupon/CouponStoreTest.php`

**Helpers and Authentication:**
Review your project's `tests/TestCase.php` to discover available helper methods. For example, you might find methods like `loginAdmin()` or `loginUser()` to quickly authenticate during tests.

```php
    public function test_admin_can_list_coupons()
    {
        $this->loginAdmin(); // Helper method from TestCase

        $response = $this->getJson('/api/v1/coupons');

        $response->assertStatus(200);
    }
}
```

#### 8. Flow Model Authorization

When you use the `Flow*LogicBase` classes, the model is selected dynamically from the `{model}` route parameter. The host must implement these methods explicitly:

- `allowedModels()`: map of route key => model class. An unknown key returns `404`.
- `publicModels()`: route keys that can be accessed without a user or action check.
- `isAllow()`: map of route key => action name, checked against the authenticated user.

Authorization is **deny-by-default**: Flow returns `403` for any model that is not listed in `publicModels()` and is not mapped in `isAllow()`. Every non-public model must be mapped in `isAllow()`; there is no implicit public access.

```php
public function allowedModels(): array
{
    return [
        'coupons' => Coupon::class,
        'public-plans' => Plan::class,
    ];
}

public function publicModels(): array
{
    return ['public-plans'];
}

public function isAllow(): array
{
    return [
        'coupons' => 'rewards.coupons.index', // required for a non-public model
    ];
}
```
