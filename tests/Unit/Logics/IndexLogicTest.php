<?php

namespace AxoloteSource\Logics\Tests\Unit\Logics;

use AxoloteSource\Logics\Data\IndexData;
use AxoloteSource\Logics\Logics\IndexLogic;
use AxoloteSource\Logics\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\LaravelData\Data;

class IndexLogicTest extends TestCase
{
    public function test_index_logic_runs_with_pagination_successfully()
    {
        // 1. Mock de la data de entrada
        $input = new class extends Data
        {
            public int $limit = 10;
            public int $page = 1;
        };

        // 2. Mock del modelo y query builder
        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);
        $collection = collect([['id' => 1, 'name' => 'Test']]);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->with([])->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->with(10, ['*'], 'page', 1)->andReturn($pagination);
        
        $pagination->shouldReceive('getCollection')->andReturn($collection);
        $pagination->shouldReceive('total')->andReturn(1);
        $pagination->shouldReceive('perPage')->andReturn(10);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        // 3. Implementación concreta
        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        // 4. Ejecución
        $response = $logic->run($input);

        // 5. Asertaciones
        $this->assertEquals(200, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('headers', $data);
    }

    #[DataProvider('limitPageProvider')]
    public function test_index_logic_normalizes_limit_and_page(?int $limit, ?int $page, int $expectedLimit, int $expectedPage)
    {
        $input = new class extends Data
        {
            public ?int $limit = 15;

            public ?int $page = 1;
        };
        $input->limit = $limit;
        $input->page = $page;

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->with([])->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')
            ->with($expectedLimit, ['*'], 'page', $expectedPage)
            ->once()
            ->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn($expectedLimit);
        $pagination->shouldReceive('currentPage')->andReturn($expectedPage);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public static function limitPageProvider(): array
    {
        return [
            'negative limit' => [-1, 1, 1, 1],
            'zero limit' => [0, 1, 1, 1],
            'negative large limit' => [-100, 1, 1, 1],
            'limit above max' => [1000000, 1, 100, 1],
            'negative page' => [15, -1, 15, 1],
            'zero page' => [15, 0, 15, 1],
        ];
    }

    public function test_index_logic_respects_custom_max_per_page()
    {
        $input = new class extends Data
        {
            public ?int $limit = 1000;

            public ?int $page = 1;
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->with([])->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')
            ->with(50, ['*'], 'page', 1)
            ->once()
            ->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(50);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected int $maxPerPage = 50;
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_with_filters()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'status', 'value' => 'active', 'operator' => '=']
            ];
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        
        // Filtro aplicado via Filter class (applyToQuery)
        $queryBuilder->shouldReceive('where')->with('status', '=', 'active')->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);
        
        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_rejects_disallowed_filter_properties()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'secret', 'value' => 'x', 'operator' => '='],
            ];
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $disallowedFilterProperties = ['secret'];
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('The filter property "secret" is not allowed.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_default_disallowed_filter_properties()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'password', 'value' => 'secret', 'operator' => '='],
            ];
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('The filter property "password" is not allowed.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_default_disallowed_filter_operators()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'name', 'value' => 'pattern', 'operator' => 'rlike'],
            ];
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('The filter operator "rlike" is not allowed.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_more_than_ten_filters_by_default()
    {
        $input = new class extends Data
        {
            public array $filters = [];

            public function __construct()
            {
                $this->filters = array_map(
                    fn (int $index): array => [
                        'property' => 'name',
                        'value' => "name{$index}",
                        'operator' => '=',
                    ],
                    range(0, 10),
                );
            }
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('Too many filters: the maximum is 10.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_disallowed_filter_operators_case_insensitively()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'name', 'value' => 'pattern', 'operator' => 'REGEXP'],
            ];
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $disallowedFilterOperators = ['regexp'];
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('The filter operator "regexp" is not allowed.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_multi_property_filter_when_one_property_is_disallowed()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'name|secret', 'value' => 'x', 'operator' => '='],
            ];
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $disallowedFilterProperties = ['secret'];
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('The filter property "secret" is not allowed.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_filters_when_max_filters_is_exceeded()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'name', 'value' => 'John', 'operator' => '='],
                ['property' => 'email', 'value' => 'john@example.com', 'operator' => '='],
                ['property' => 'status', 'value' => 'active', 'operator' => '='],
            ];
        };

        $model = Mockery::mock(Model::class);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected ?int $maxFilters = 2;
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('Too many filters: the maximum is 2.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_filter_exceeding_clause_budget()
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            [
                'property' => implode('|', array_fill(0, 64, 'name')),
                'value' => implode('|', array_fill(0, 64, 'v')),
                'operator' => '=',
            ],
        ];

        $model = Mockery::mock(Model::class);
        $model->shouldNotReceive('newQuery');

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('Filter is too complex.', $response->getData(true)['message']);
    }

    public function test_index_logic_rejects_property_with_excessive_pipe_segments()
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            [
                'property' => str_repeat('name|', 4000).'name',
                'value' => 'v',
                'operator' => '=',
            ],
        ];

        $model = Mockery::mock(Model::class);
        $model->shouldNotReceive('newQuery');

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected ?int $maxFilters = 10;
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame('Filter is too complex.', $response->getData(true)['message']);
    }

    public function test_index_logic_accepts_simple_filter_within_clause_budget()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'name', 'value' => 'x', 'operator' => '='],
            ];
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('where')->with('name', '=', 'x')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_with_search()
    {
        $input = new class extends Data
        {
            public string $search = 'query';
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        
        // Búsqueda por defecto usa 'name'
        $queryBuilder->shouldReceive('where')->with('name', 'like', '%query%')->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);
        
        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_with_custom_filters()
    {
        $input = new class extends Data
        {
            public array $filters = [
                ['property' => 'custom', 'value' => 'value']
            ];
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        
        // Custom filter expectation
        $queryBuilder->shouldReceive('whereIn')->with('type', ['A', 'B'])->andReturnSelf();
        
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);
        
        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function customFilters(): array
            {
                return [
                    'custom' => function ($filter) {
                        $this->queryBuilder->whereIn('type', ['A', 'B']);
                    }
                ];
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_dispatches_exact_custom_filter()
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            ['property' => 'role', 'value' => 'admin', 'operator' => '='],
        ];

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $counter = new \stdClass;
        $counter->calls = 0;

        $logic = new class($model, $counter) extends IndexLogic
        {
            private \stdClass $counter;

            public function __construct(Model $model, \stdClass $counter)
            {
                parent::__construct($model);
                $this->counter = $counter;
            }

            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function customFilters(): array
            {
                return [
                    'role' => function ($filter) {
                        $this->counter->calls++;
                    },
                ];
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertSame(1, $counter->calls);
    }

    #[DataProvider('customFilterVariantProvider')]
    public function test_index_logic_rejects_custom_filter_variants(string $property)
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            ['property' => $property, 'value' => 'admin', 'operator' => '='],
        ];

        $model = Mockery::mock(Model::class);
        $model->shouldNotReceive('newQuery');

        $counter = new \stdClass;
        $counter->calls = 0;

        $logic = new class($model, $counter) extends IndexLogic
        {
            private \stdClass $counter;

            public function __construct(Model $model, \stdClass $counter)
            {
                parent::__construct($model);
                $this->counter = $counter;
            }

            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function customFilters(): array
            {
                return [
                    'role' => function ($filter) {
                        $this->counter->calls++;
                    },
                ];
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertSame(0, $counter->calls);
    }

    public static function customFilterVariantProvider(): array
    {
        return [
            'piped' => ['role|email'],
            'qualified' => ['users.role'],
            'capitalized' => ['Role'],
            'qualified capitalized' => ['users.Role'],
        ];
    }

    public function test_index_logic_keeps_non_custom_filter_properties()
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            ['property' => 'email', 'value' => 'user@example.com', 'operator' => '='],
        ];

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('where')->with('email', '=', 'user@example.com')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function customFilters(): array
            {
                return [
                    'role' => function ($filter) {
                        // no-op
                    },
                ];
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_order_by_applies_order_with_default_direction()
    {
        $input = new class extends Data
        {
            public string $order_by = 'name';
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);

        $queryBuilder->shouldReceive('orderBy')->with('name', 'asc')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_order_by_applies_desc_direction_from_order_param()
    {
        $input = new class extends Data
        {
            public string $order_by = 'price';
            public string $order = 'desc';
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);

        $queryBuilder->shouldReceive('orderBy')->with('price', 'desc')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_order_by_translates_alias_via_aliasOrderBy()
    {
        $input = new class extends Data
        {
            public string $order_by = 'category_name';
        };

        $relation = Mockery::mock(\Illuminate\Database\Eloquent\Relations\BelongsTo::class);
        $relatedModel = Mockery::mock(Model::class);
        $relatedModel->shouldReceive('getTable')->andReturn('categories');
        $relation->shouldReceive('getRelated')->andReturn($relatedModel);
        $relation->shouldReceive('getOwnerKeyName')->andReturn('id');
        $relation->shouldReceive('getForeignKeyName')->andReturn('category_id');

        $productClass = 'ProductOrderAlias'.uniqid();
        $GLOBALS['__relMocks'][$productClass] = $relation;
        eval("
            class $productClass extends \Illuminate\Database\Eloquent\Model {
                protected \$table = 'products';
                public \$timestamps = false;
                public function category() {
                    return \$GLOBALS['__relMocks']['$productClass'];
                }
            }
        ");

        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        // El alias 'category_name' se traduce a la columna real 'category.name'
        $queryBuilder->shouldReceive('select')->with('products.*')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('leftJoin')->with('categories as category_0', 'category_0.id', '=', 'products.category_id')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('orderBy')->with('category_0.name', 'asc')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class(new $productClass(), $queryBuilder) extends IndexLogic
        {
            public $qb;

            public function __construct($model, $qb)
            {
                parent::__construct($model);
                $this->qb = $qb;
            }

            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $aliasOrderBy = [
                'category_name' => 'category.name',
            ];

            protected array $allowOrderByFields = ['category'];

            public function makeQuery(): Builder
            {
                return $this->qb;
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());

        unset($GLOBALS['__relMocks'][$productClass]);
    }

    public function test_index_logic_order_by_ignored_when_not_in_allowOrderByFields()
    {
        $input = new class extends Data
        {
            public string $order_by = 'forbidden_column';
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);

        // orderBy no debería ser llamado porque 'forbidden_column' no está en la lista
        $queryBuilder->shouldNotReceive('orderBy');
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $allowOrderByFields = ['id', 'name'];
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_order_by_allows_columns_in_allowOrderByFields()
    {
        $input = new class extends Data
        {
            public string $order_by = 'name';
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);

        $queryBuilder->shouldReceive('orderBy')->with('name', 'asc')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $allowOrderByFields = ['id', 'name', 'price'];
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_order_by_without_explicit_order_uses_default_id()
    {
        // El IndexData por defecto trae order_by = 'id' y order = 'asc'
        $input = new IndexData();

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);

        $queryBuilder->shouldReceive('orderBy')->with('id', 'asc')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_order_by_with_belongs_to_relation()
    {
        $queryBuilder = Mockery::mock(Builder::class);

        $relation = Mockery::mock(\Illuminate\Database\Eloquent\Relations\BelongsTo::class);
        $relatedModel = Mockery::mock(Model::class);
        $relatedModel->shouldReceive('getTable')->andReturn('users');
        $relation->shouldReceive('getRelated')->andReturn($relatedModel);
        $relation->shouldReceive('getOwnerKeyName')->andReturn('id');
        $relation->shouldReceive('getForeignKeyName')->andReturn('user_id');

        $postClass = 'PostOrderRel'.uniqid();
        $GLOBALS['__relMocks'][$postClass] = $relation;
        eval("
            class $postClass extends \Illuminate\Database\Eloquent\Model {
                protected \$table = 'posts';
                public \$timestamps = false;
                public function user() {
                    return \$GLOBALS['__relMocks']['$postClass'];
                }
            }
        ");

        $queryBuilder->shouldReceive('select')->with('posts.*')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('leftJoin')->with('users as user_0', 'user_0.id', '=', 'posts.user_id')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('orderBy')->with('user_0.name', 'desc')->once()->andReturnSelf();

        $logic = new class(new $postClass()) extends IndexLogic
        {
            protected array $allowOrderByFields = ['user'];

            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        // @phpstan-ignore-next-line
        $result = $logic->runQueryWithOrder($queryBuilder, 'user.name', 'desc');
        $this->assertSame($queryBuilder, $result);

        unset($GLOBALS['__relMocks'][$postClass]);
    }

    public function test_index_logic_order_by_with_has_one_relation()
    {
        $queryBuilder = Mockery::mock(Builder::class);

        $relation = Mockery::mock(\Illuminate\Database\Eloquent\Relations\HasOne::class);
        $relatedModel = Mockery::mock(Model::class);
        $relatedModel->shouldReceive('getTable')->andReturn('profiles');
        $relation->shouldReceive('getRelated')->andReturn($relatedModel);
        $relation->shouldReceive('getLocalKeyName')->andReturn('id');
        $relation->shouldReceive('getForeignKeyName')->andReturn('user_id');

        $userClass = 'UserOrderRel2'.uniqid();
        $GLOBALS['__relMocks'][$userClass] = $relation;
        eval("
            class $userClass extends \Illuminate\Database\Eloquent\Model {
                protected \$table = 'users2';
                public \$timestamps = false;
                public function profile() {
                    return \$GLOBALS['__relMocks']['$userClass'];
                }
            }
        ");

        $queryBuilder->shouldReceive('select')->with('users2.*')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('leftJoin')->with('profiles as profile_0', 'profile_0.user_id', '=', 'users2.id')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('orderBy')->with('profile_0.phone', 'asc')->once()->andReturnSelf();

        $logic = new class(new $userClass()) extends IndexLogic
        {
            protected array $allowOrderByFields = ['profile'];

            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        // @phpstan-ignore-next-line
        $result = $logic->runQueryWithOrder($queryBuilder, 'profile.phone', 'asc');
        $this->assertSame($queryBuilder, $result);

        unset($GLOBALS['__relMocks'][$userClass]);
    }

    public function test_index_logic_order_by_relation_falls_back_when_relation_method_missing()
    {
        $queryBuilder = Mockery::mock(Builder::class);

        // Modelo real sin el método de relación 'nonexistent' → fallback a orderBy directo
        $postClass = 'PostNoRel'.uniqid();
        eval("
            class $postClass extends \Illuminate\Database\Eloquent\Model {
                protected \$table = 'posts_norel';
                public \$timestamps = false;
            }
        ");

        $queryBuilder->shouldReceive('select')->with('posts_norel.*')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('orderBy')->with('nonexistent.column', 'asc')->once()->andReturnSelf();

        $logic = new class(new $postClass()) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        // @phpstan-ignore-next-line
        $result = $logic->runQueryWithOrder($queryBuilder, 'nonexistent.column', 'asc');
        $this->assertSame($queryBuilder, $result);
    }

    public function test_index_logic_order_by_does_not_dispatch_model_write_methods()
    {
        $modelClass = 'IndexEventWriteModel'.uniqid();

        eval("class $modelClass extends \\Illuminate\\Database\\Eloquent\\Model {
            public static int \$writeCalls = 0;
            protected \$table = 'events';
            protected \$fillable = ['note'];
            public \$timestamps = false;
            public function save(array \$options = []) { static::\$writeCalls++; return true; }
            public function push() { static::\$writeCalls++; return true; }
            public function touch(\$attribute = null) { static::\$writeCalls++; return true; }
            public function saveOrFail(array \$options = []) { static::\$writeCalls++; return true; }
            public function delete() { static::\$writeCalls++; return true; }
        }");

        $queryBuilder = Mockery::mock(Builder::class);
        $queryBuilder->shouldReceive('select')->andReturnSelf();
        $queryBuilder->shouldReceive('orderBy')->andReturnSelf();

        $logic = new class(new $modelClass()) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        foreach (['save.id', 'push.id', 'touch.id', 'saveOrFail.id', 'delete.id'] as $orderBy) {
            // @phpstan-ignore-next-line
            $result = $logic->runQueryWithOrder($queryBuilder, $orderBy, 'asc');
            $this->assertSame($queryBuilder, $result);
        }

        $this->assertSame(0, $modelClass::$writeCalls);
    }

    public function test_index_logic_order_by_does_not_invoke_undeclared_relation_method()
    {
        $modelClass = 'IndexUndeclaredRelationModel'.uniqid();

        eval("class $modelClass extends \\Illuminate\\Database\\Eloquent\\Model {
            public static int \$relationCalls = 0;
            protected \$table = 'events';
            public \$timestamps = false;
            public function user() { static::\$relationCalls++; return null; }
        }");

        $queryBuilder = Mockery::mock(Builder::class);
        $queryBuilder->shouldReceive('select')->andReturnSelf();
        $queryBuilder->shouldReceive('orderBy')->with('user.name', 'asc')->once()->andReturnSelf();

        $logic = new class(new $modelClass()) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        // @phpstan-ignore-next-line
        $logic->runQueryWithOrder($queryBuilder, 'user.name', 'asc');

        $this->assertSame(0, $modelClass::$relationCalls);
    }

    public function test_index_logic_sortable_columns_returns_all_when_allow_empty()
    {
        $logic = new class extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            public function exposedSortableColumns(): array
            {
                return $this->sortableColumns();
            }
        };

        $this->assertSame([], $logic->exposedSortableColumns());
    }

    public function test_index_logic_sortable_columns_merges_allowed_fields_and_alias_keys()
    {
        $logic = new class extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected array $allowOrderByFields = ['id', 'name', 'price'];

            protected array $aliasOrderBy = ['category_name' => 'category.name'];

            public function exposedSortableColumns(): array
            {
                return $this->sortableColumns();
            }
        };

        $this->assertSame(['id', 'name', 'price', 'category_name'], $logic->exposedSortableColumns());
    }

    #[DataProvider('disallowedFilterPropertiesProvider')]
    public function test_index_logic_rejects_canonicalized_disallowed_filter_properties(string $property)
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            ['property' => $property, 'value' => 'x', 'operator' => '='],
        ];

        $model = Mockery::mock(Model::class);
        $model->shouldNotReceive('newQuery');

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertStringContainsString($property, $response->getData(true)['message']);
    }

    public static function disallowedFilterPropertiesProvider(): array
    {
        return [
            'plain' => ['password'],
            'capitalized' => ['Password'],
            'uppercase' => ['PASSWORD'],
            'qualified' => ['users.password'],
            'qualified capitalized' => ['users.Password'],
            'deleted at' => ['deleted_at'],
            'qualified deleted at' => ['users.deleted_at'],
        ];
    }

    #[DataProvider('disallowedOrderByProvider')]
    public function test_index_logic_rejects_canonicalized_disallowed_order_by(string $orderBy)
    {
        $input = new class extends Data
        {
            public string $order_by = '';
        };
        $input->order_by = $orderBy;

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $model->shouldReceive('newQuery')->andReturn($queryBuilder);

        $queryBuilder->shouldNotReceive('orderBy');
        $queryBuilder->shouldNotReceive('with');
        $queryBuilder->shouldNotReceive('paginate');

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(422, $response->getStatusCode());
        $this->assertStringContainsString($orderBy, $response->getData(true)['message']);
    }

    public static function disallowedOrderByProvider(): array
    {
        return [
            'qualified password' => ['users.password'],
            'qualified deleted at' => ['users.deleted_at'],
        ];
    }

    #[DataProvider('allowedFilterPropertiesProvider')]
    public function test_index_logic_allows_non_disallowed_filter_properties(string $property)
    {
        $input = new class extends Data
        {
            public array $filters = [];
        };
        $input->filters = [
            ['property' => $property, 'value' => 'x', 'operator' => '='],
        ];

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('where')->with($property, '=', 'x')->once()->andReturnSelf();
        $queryBuilder->shouldReceive('with')->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(15);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public static function allowedFilterPropertiesProvider(): array
    {
        return [
            'plain' => ['name'],
            'qualified' => ['users.name'],
        ];
    }

    public function test_index_logic_eager_loads_relations_defined_in_with()
    {
        $input = new class extends Data
        {
            public int $limit = 10;
            public int $page = 1;
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->with(['roles', 'profile'])->once()->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(10);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function with(): array
            {
                return ['roles', 'profile'];
            }
        };

        $response = $logic->run($input);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_logic_supports_deprecated_with_relations()
    {
        $input = new class extends Data
        {
            public int $limit = 10;
            public int $page = 1;
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->with(['roles'])->once()->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(10);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function withRelations(): array
            {
                return ['roles'];
            }
        };

        $deprecations = [];
        set_error_handler(function (int $errno, string $errstr) use (&$deprecations): bool {
            if ($errno === E_USER_DEPRECATED) {
                $deprecations[] = $errstr;

                return true;
            }

            return false;
        });

        try {
            $response = $logic->run($input);
        } finally {
            restore_error_handler();
        }

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertCount(1, $deprecations);
        $this->assertStringContainsString('withRelations() is deprecated', $deprecations[0]);
    }

    public function test_index_logic_merges_with_and_deprecated_with_relations()
    {
        $input = new class extends Data
        {
            public int $limit = 10;
            public int $page = 1;
        };

        $model = Mockery::mock(Model::class);
        $queryBuilder = Mockery::mock(Builder::class);
        $pagination = Mockery::mock(LengthAwarePaginator::class);

        $model->shouldReceive('newQuery')->andReturn($queryBuilder);
        $queryBuilder->shouldReceive('with')->with(['roles', 'profile'])->once()->andReturnSelf();
        $queryBuilder->shouldReceive('paginate')->andReturn($pagination);

        $pagination->shouldReceive('getCollection')->andReturn(collect());
        $pagination->shouldReceive('total')->andReturn(0);
        $pagination->shouldReceive('perPage')->andReturn(10);
        $pagination->shouldReceive('currentPage')->andReturn(1);

        $logic = new class($model) extends IndexLogic
        {
            public function run(Data $input): JsonResponse
            {
                // @phpstan-ignore-next-line
                return $this->logic($input);
            }

            protected function with(): array
            {
                return ['profile'];
            }

            protected function withRelations(): array
            {
                return ['roles', 'profile'];
            }
        };

        set_error_handler(fn (): bool => true);

        try {
            $response = $logic->run($input);
        } finally {
            restore_error_handler();
        }

        $this->assertEquals(200, $response->getStatusCode());
    }
}
