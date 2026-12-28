<?php

namespace App\Mcp;

use App\Traits\Jobs;
use App\Utilities\Jalali;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

/**
 * A capability offered to AI clients.
 *
 * Tools only read or create/change records. Nothing that deletes or cancels is offered on purpose.
 * Every tool runs as the API key's user, in the key's company, so the user's own permissions apply.
 */
abstract class Tool
{
    use Jobs;

    public const READ = 'read';

    public const WRITE = 'write';

    /** Snake-case name the client calls, e.g. "create_invoice". */
    abstract public function name(): string;

    /** Short human title. */
    abstract public function title(): string;

    /** What the tool does and when to use it; written for the model. */
    abstract public function description(): string;

    /** Settings group that can switch the tool off (see ToolRegistry::GROUPS). */
    abstract public function group(): string;

    /** JSON Schema "properties" of the arguments. */
    abstract public function properties(): array;

    /** Laravel validation rules for the arguments. */
    abstract public function rules(): array;

    abstract public function handle(array $arguments): ToolResult;

    /** READ tools never change data; WRITE tools need a key with write access. */
    public function scope(): string
    {
        return static::READ;
    }

    /** Permission the key's user needs, or null when reading the company is enough. */
    public function permission(): ?string
    {
        return null;
    }

    /** Arguments that must be present. */
    public function required(): array
    {
        return [];
    }

    /** Whether repeating the same call has no further effect. */
    public function idempotent(): bool
    {
        return $this->scope() === static::READ;
    }

    /** False when the feature behind the tool is turned off for the company. */
    public function available(): bool
    {
        return true;
    }

    public function isWrite(): bool
    {
        return $this->scope() === static::WRITE;
    }

    /**
     * The entry returned by tools/list.
     */
    public function definition(): array
    {
        $properties = $this->properties();

        if ($this->isWrite()) {
            $properties['idempotency_key'] = [
                'type' => 'string',
                'maxLength' => 100,
                'description' => 'Optional. Send the same value when retrying this call; the first result is returned again instead of creating a duplicate.',
            ];
        }

        $schema = [
            'type' => 'object',
            'properties' => (object) $properties,
            'additionalProperties' => false,
        ];

        if ($required = $this->required()) {
            $schema['required'] = $required;
        }

        return [
            'name' => $this->name(),
            'title' => $this->title(),
            'description' => $this->description(),
            'inputSchema' => $schema,
            'annotations' => [
                'title' => $this->title(),
                'readOnlyHint' => ! $this->isWrite(),
                'destructiveHint' => false,
                'idempotentHint' => $this->idempotent(),
                'openWorldHint' => false,
            ],
        ];
    }

    /**
     * Validates the arguments with rules(); unknown arguments are dropped.
     */
    public function validate(array $arguments): array
    {
        unset($arguments['idempotency_key']);

        $validator = Validator::make($arguments, $this->rules());

        if ($validator->fails()) {
            throw ToolRejected::validation($validator->errors()->toArray());
        }

        return array_intersect_key($arguments, $this->rules() + array_flip($this->required()));
    }

    /**
     * A date argument as Y-m-d; Gregorian and Jalali dates are both accepted.
     */
    protected function date(?string $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = Jalali::toGregorian(Jalali::toLatinDigits($value), 'Y-m-d');

        if ($date === null) {
            throw ToolRejected::validation([$field => ['Use YYYY-MM-DD (Gregorian or Jalali, e.g. 2026-09-23 or 1405-07-01).']]);
        }

        return $date;
    }

    /** A date for the output: ISO value and the company's display format (Jalali when in use). */
    public function dateOut($date): ?array
    {
        if (empty($date)) {
            return null;
        }

        return [
            'date' => \App\Utilities\Date::parse($date)->format('Y-m-d'),
            'display' => company_date($date),
        ];
    }

    /** An amount with its currency and formatted text. */
    public function money($amount, ?string $currency): array
    {
        $currency = $currency ?: default_currency();

        return [
            'amount' => round((float) $amount, 4),
            'currency' => $currency,
            'formatted' => money((float) $amount, $currency)->format(),
        ];
    }

    protected function limit(array $arguments, int $default = 20): int
    {
        return max(1, min(100, (int) ($arguments['limit'] ?? $default)));
    }

    protected function page(array $arguments): int
    {
        return max(1, (int) ($arguments['page'] ?? 1));
    }

    /**
     * Runs the same form request the web forms and the REST API use, so a record made over MCP passes
     * exactly the same validation. Returns the validated request, ready for the job.
     *
     * @template T of \Illuminate\Foundation\Http\FormRequest
     * @param  class-string<T>  $class
     * @return T
     */
    protected function formRequest(string $class, array $payload)
    {
        $request = $class::create('/', 'POST', $payload);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => user());

        // Throws ValidationException, which the server turns into a "validation" rejection.
        $request->validateResolved();

        return $request;
    }

    /** A link that works without logging in and expires after config('mcp.link_ttl') minutes. */
    protected function signedUrl(string $route, array $parameters): string
    {
        return URL::temporarySignedRoute($route, now()->addMinutes((int) config('mcp.link_ttl', 60)), $parameters + ['company_id' => company_id()]);
    }

    /** "limit" and "page" schema properties shared by the list tools. */
    protected function paginationProperties(): array
    {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Rows per page (max 100).'],
            'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'Page number, starting at 1.'],
        ];
    }

    protected function paginationRules(): array
    {
        return [
            'limit' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ];
    }

    /** Pagination block for list results. */
    protected function paginated($paginator, array $rows): array
    {
        return [
            'data' => $rows,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ];
    }
}
