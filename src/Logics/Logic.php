<?php

namespace AxoloteSource\Logics\Logics;

use AxoloteSource\Logics\CoreLogic;
use AxoloteSource\Logics\ErrorContainer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Response;
use Spatie\LaravelData\Data;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @template TResponse of JsonResponse|StreamedResponse = JsonResponse
 */
abstract class Logic
{
    use CoreLogic;

    private array $dynamicProperties = [];

    protected ?Collection $response = null;

    public Model $model;

    private bool $aborted = false;

    public function __set(string $name, mixed $value): void
    {
        $this->dynamicProperties[$name] = $value;
    }

    public function __get(string $name): mixed
    {
        return $this->dynamicProperties[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->dynamicProperties[$name]);
    }

    abstract protected function action(): Logic;

    abstract protected function before(): bool;

    abstract protected function after(): bool;

    /**
     * Initialize any necessary state before the logic pipeline starts.
     * This runs before `before()` and can be used to set up models,
     * permissions, or any other pre-conditions.
     */
    protected function initializer(): bool
    {
        return true;
    }

    protected function validations(): array
    {
        return [];
    }

    protected function setResponse(array $response): void
    {
        $this->response = collect($response);
    }

    protected function getResponse(): Collection
    {
        return $this->response;
    }

    /**
     * @return array<int, string>
     */
    protected function with(): array
    {
        return [];
    }

    protected function withResource(): mixed
    {
        return $this->response;
    }

    /**
     * Run the logic pipeline without building a response.
     */
    final public function lazyRun(Data $input): static
    {
        $outerError = ErrorContainer::$error;

        $this->pipeline($input);

        ErrorContainer::$error = $outerError !== [] ? $outerError : ErrorContainer::$error;

        return $this;
    }

    /**
     * @return TResponse
     */
    final protected function logic(Data $input): JsonResponse|StreamedResponse
    {
        $this->pipeline($input);

        /** @var TResponse $response */
        $response = $this->aborted
            ? $this->errorResponse()
            : $this->response();

        return $response;
    }

    private function pipeline(Data $input): void
    {
        ErrorContainer::resetErrors();

        $this->aborted = false;
        $this->input = $input;

        if (! $this->initializer() || ! $this->before()) {
            $this->aborted = true;

            return;
        }

        foreach ($this->validations() as $validation) {
            if (! is_callable($validation)) {
                throw new \InvalidArgumentException('Validation must be a callable');
            }

            if (! call_user_func($validation)) {
                $this->aborted = true;

                return;
            }
        }

        $this->action();

        if ($this->hasErrors() || ! $this->after()) {
            $this->aborted = true;
        }
    }

    protected function getError(): JsonResponse
    {
        return $this->errorResponse();
    }

    private function errorResponse(): JsonResponse
    {
        if (! $this->hasErrors()) {
            return Response::error();
        }

        return Response::error(...ErrorContainer::$error);
    }

    protected function response(): JsonResponse|StreamedResponse
    {
        return Response::success($this->withResource());
    }

    protected function user(): ?User
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user;
    }

    protected function hasErrors(): bool
    {
        return ! empty(ErrorContainer::$error);
    }
}
