<?php

namespace App\Nova\Filters;

use Closure;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * A select filter defined where it is used: a name, a unique key, its options
 * (label => value, or a closure returning them) and how it limits the query.
 */
class CallbackFilter extends Filter
{
    public $component = 'select-filter';

    /**
     * @param  array<string, string|int>|Closure(NovaRequest): array<string, string|int>  $options
     * @param  Closure(NovaRequest, mixed $query, mixed $value): mixed  $apply
     */
    public function __construct(string $name, private string $filterKey, private array|Closure $options, private Closure $apply)
    {
        $this->name = $name;
    }

    public function key()
    {
        return $this->filterKey;
    }

    public function apply(NovaRequest $request, $query, $value)
    {
        return ($this->apply)($request, $query, $value);
    }

    public function options(NovaRequest $request)
    {
        return $this->options instanceof Closure ? ($this->options)($request) : $this->options;
    }
}
