<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Services\Settings\SettingsReader;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Throwable;

/**
 * Collection query grammar for API v1 (Part 5, F-Endpoints-to-impleme-024):
 *
 *   pagination — page[number] / page[size], size capped by
 *                ApiSettings::max_records_per_page (§3.25.7);
 *   sorting    — sort=-created_at,name ("-" prefix = descending), whitelisted;
 *   filtering  — filter[column]=value exact matches, whitelisted;
 *   sparse     — fields=uid,name comma list applied by ApiResource.
 *
 * Unknown sort/filter columns are ignored rather than erroring, so adding
 * attributes later never breaks existing clients.
 */
final class ApiQuery
{
    public static function pageNumber(Request $request): int
    {
        return max(1, (int) $request->input('page.number', 1));
    }

    public static function pageSize(Request $request): int
    {
        $default = (int) config('emp-api.default_page_size', 25);

        try {
            $cap = SettingsReader::api()->maxRecordsPerPage();
        } catch (Throwable) {
            $cap = 100;
        }

        $size = (int) $request->input('page.size', $default);
        $size = max(1, $size);

        return $cap > 0 ? min($size, $cap) : $size;
    }

    public static function paginate(Builder $query, Request $request): LengthAwarePaginator
    {
        return $query
            ->paginate(perPage: self::pageSize($request), page: self::pageNumber($request))
            ->withQueryString();
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function applySort(Builder $query, Request $request, array $allowed, string $default = '-created_at'): Builder
    {
        $sort = (string) $request->query('sort', $default);
        $applied = false;

        foreach (explode(',', $sort) as $term) {
            $term = trim($term);
            $direction = str_starts_with($term, '-') ? 'desc' : 'asc';
            $column = ltrim($term, '-');

            if ($column !== '' && in_array($column, $allowed, true)) {
                $query->orderBy($query->qualifyColumn($column), $direction);
                $applied = true;
            }
        }

        if (! $applied && $default !== '') {
            $column = ltrim($default, '-');
            $query->orderBy($query->qualifyColumn($column), str_starts_with($default, '-') ? 'desc' : 'asc');
        }

        return $query;
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function applyFilters(Builder $query, Request $request, array $allowed): Builder
    {
        $filters = $request->query('filter', []);

        if (! is_array($filters)) {
            return $query;
        }

        foreach ($filters as $column => $value) {
            if (in_array($column, $allowed, true) && is_scalar($value) && (string) $value !== '') {
                $query->where($query->qualifyColumn((string) $column), (string) $value);
            }
        }

        return $query;
    }

    /**
     * Sparse fieldset list from ?fields=a,b,c — null means "all fields".
     *
     * @return list<string>|null
     */
    public static function fields(Request $request): ?array
    {
        $fields = $request->query('fields');

        if (! is_string($fields) || trim($fields) === '') {
            return null;
        }

        $list = array_values(array_filter(array_map('trim', explode(',', $fields))));

        return $list === [] ? null : $list;
    }
}
