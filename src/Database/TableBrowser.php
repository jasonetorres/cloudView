<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Database;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Jasontorres\CloudView\Exceptions\CloudViewException;

class TableBrowser
{
    public function __construct(
        private readonly ConnectionManager $connections,
        private readonly ColumnMasker $masker,
    ) {}

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $name = $this->connections->connectionName();
        $tables = array_values(array_filter(
            $this->listTables(DB::connection($name)),
            fn (string $table) => $this->visible($table)
        ));
        sort($tables);

        return $tables;
    }

    /**
     * @return array{data: list<array<string, mixed>>, columns: list<array{name: string, type: string, masked: bool}>, meta: array<string, mixed>}
     */
    public function rows(string $table, Request $request): array
    {
        $prepared = $this->prepare($table, $request);
        $perPage = $this->perPage($request);
        $page = max(1, (int) $request->input('page', 1));
        $paginator = $prepared['query']->paginate($perPage, ['*'], 'page', $page);

        $data = [];

        foreach ($paginator->items() as $row) {
            $data[] = $this->present((array) $row, $prepared['columns']);
        }

        return [
            'data' => $data,
            'columns' => $this->describe($prepared['columns']),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }

    /**
     * @return array{connection: string, table: string, columns: list<array{name: string, type: string}>, query: Builder}
     */
    public function prepare(string $table, Request $request): array
    {
        $connectionName = $this->connections->connectionName();
        $table = $this->assertTable($connectionName, $table);
        $columns = $this->columns($connectionName, $table);
        $query = $this->filteredQuery(DB::connection($connectionName), $table, $columns, $request);

        return [
            'connection' => $connectionName,
            'table' => $table,
            'columns' => $columns,
            'query' => $query,
        ];
    }

    /**
     * @param  list<array{name: string, type: string}>  $columns
     */
    public function filteredQuery(Connection $connection, string $table, array $columns, Request $request): Builder
    {
        $query = $connection->table($table);
        $names = array_column($columns, 'name');
        $search = $this->searchText($request);

        if ($search !== '') {
            $searchable = array_values(array_filter(
                $columns,
                fn (array $column) => ! $this->masker->masks($column['name']) && ! $this->isBinary($column['type'])
            ));

            if ($searchable === []) {
                $query->whereRaw('1 = 0');
            } else {
                $grammar = $connection->getQueryGrammar();
                $operator = $connection->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $pattern = $this->likePattern($search);

                $query->where(function (Builder $nested) use ($searchable, $grammar, $operator, $pattern) {
                    foreach ($searchable as $column) {
                        $nested->orWhereRaw(
                            $grammar->wrap($column['name']).' '.$operator.' ? escape ?',
                            [$pattern, '\\']
                        );
                    }
                });
            }
        }

        foreach ($this->filters($request, $names) as $column => $value) {
            $grammar = $connection->getQueryGrammar();
            $operator = $connection->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereRaw(
                $grammar->wrap($column).' '.$operator.' ? escape ?',
                [$this->likePattern($value), '\\']
            );
        }

        $sort = $this->sortColumn($request, $names);
        $direction = strtolower((string) $request->input('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sort !== null) {
            $query->orderBy($sort, $direction);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array{name: string, type: string}>  $columns
     * @return array<string, mixed>
     */
    public function present(array $row, array $columns): array
    {
        $clean = [];

        foreach ($columns as $column) {
            $clean[$column['name']] = $this->scalar($row[$column['name']] ?? null);
        }

        return $this->masker->apply($clean);
    }

    /**
     * @param  list<array{name: string, type: string}>  $columns
     * @return list<array{name: string, type: string, masked: bool}>
     */
    public function describe(array $columns): array
    {
        return array_map(fn (array $column) => [
            'name' => $column['name'],
            'type' => $column['type'],
            'masked' => $this->masker->masks($column['name']),
        ], $columns);
    }

    private function assertTable(string $connectionName, string $table): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1 || ! $this->visible($table)) {
            throw new CloudViewException('Table not found.', 404);
        }

        $tables = $this->listTables(DB::connection($connectionName));

        if (! in_array($table, $tables, true)) {
            throw new CloudViewException('Table not found.', 404);
        }

        return $table;
    }

    /**
     * @return list<string>
     */
    private function listTables(Connection $connection): array
    {
        $driver = $connection->getDriverName();

        $rows = match ($driver) {
            'sqlite' => $connection->select("select name from sqlite_master where type = 'table' and name not like 'sqlite\\_%' escape '\\'"),
            'mysql' => $connection->select(
                'select table_name as name from information_schema.tables where table_schema = ? and table_type = ?',
                [$connection->getDatabaseName(), 'BASE TABLE']
            ),
            'pgsql' => $connection->select(
                'select tablename as name from pg_catalog.pg_tables where schemaname = ?',
                [$this->pgsqlSchema()]
            ),
            'sqlsrv' => $connection->select(
                "select table_name as name from information_schema.tables where table_type = 'BASE TABLE'"
            ),
            default => throw new CloudViewException('That database driver is not supported.', 422),
        };

        $names = [];

        foreach ($rows as $row) {
            $lower = array_change_key_case((array) $row, CASE_LOWER);

            if (isset($lower['name']) && is_string($lower['name'])) {
                $names[] = $lower['name'];
            }
        }

        return $names;
    }

    /**
     * @return list<array{name: string, type: string}>
     */
    private function columns(string $connectionName, string $table): array
    {
        try {
            $schema = Schema::connection($connectionName)->getColumns($table);
        } catch (\Throwable) {
            $schema = array_map(
                fn (string $name) => ['name' => $name, 'type_name' => 'text'],
                Schema::connection($connectionName)->getColumnListing($table)
            );
        }

        $columns = [];

        foreach ($schema as $column) {
            $name = (string) ($column['name'] ?? '');

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
                continue;
            }

            $columns[] = [
                'name' => $name,
                'type' => strtolower((string) ($column['type_name'] ?? $column['type'] ?? 'text')),
            ];
        }

        return $columns;
    }

    private function visible(string $table): bool
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1 || str_starts_with($table, 'sqlite_')) {
            return false;
        }

        $hidden = config('cloudview.hidden_tables', []);

        if (is_array($hidden) && in_array($table, $hidden, true)) {
            return false;
        }

        $prefixes = config('cloudview.hidden_table_prefixes', []);

        if (is_array($prefixes)) {
            foreach ($prefixes as $prefix) {
                if (is_string($prefix) && $prefix !== '' && str_starts_with($table, $prefix)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function perPage(Request $request): int
    {
        $perPage = (int) $request->input('per_page', config('cloudview.per_page', 25));
        $max = max(1, (int) config('cloudview.max_per_page', 100));

        return max(1, min($perPage, $max));
    }

    private function searchText(Request $request): string
    {
        $search = $request->input('search', '');

        if (! is_string($search)) {
            throw new CloudViewException('Search text must be a string.', 422);
        }

        $search = trim($search);

        if (strlen($search) > 200) {
            throw new CloudViewException('Search text is too long.', 422);
        }

        return $search;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, string>
     */
    private function filters(Request $request, array $names): array
    {
        $filters = $request->input('filters', []);

        if ($filters === null || $filters === '') {
            return [];
        }

        if (! is_array($filters)) {
            throw new CloudViewException('Filters must be an object of column names.', 422);
        }

        if (count($filters) > 20) {
            throw new CloudViewException('Too many filters.', 422);
        }

        $clean = [];

        foreach ($filters as $column => $value) {
            if (! is_string($column) || ! in_array($column, $names, true)) {
                throw new CloudViewException('Unknown filter column.', 422);
            }

            if ($this->masker->masks($column)) {
                throw new CloudViewException('Hidden columns cannot be filtered.', 422);
            }

            if (! is_scalar($value)) {
                throw new CloudViewException('Filter values must be text.', 422);
            }

            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            if (strlen($value) > 200) {
                throw new CloudViewException('A filter value is too long.', 422);
            }

            $clean[$column] = $value;
        }

        return $clean;
    }

    /**
     * @param  list<string>  $names
     */
    private function sortColumn(Request $request, array $names): ?string
    {
        $sort = $request->input('sort');

        if ($sort === null || $sort === '') {
            foreach ($names as $name) {
                if (! $this->masker->masks($name)) {
                    return $name;
                }
            }

            return null;
        }

        if (! is_string($sort) || ! in_array($sort, $names, true)) {
            throw new CloudViewException('Unknown sort column.', 422);
        }

        if ($this->masker->masks($sort)) {
            throw new CloudViewException('Hidden columns cannot be sorted.', 422);
        }

        $direction = $request->input('direction', 'asc');

        if (! is_string($direction) || ! in_array(strtolower($direction), ['asc', 'desc'], true)) {
            throw new CloudViewException('Sort direction must be asc or desc.', 422);
        }

        return $sort;
    }

    private function likePattern(string $value): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';
    }

    private function isBinary(string $type): bool
    {
        return str_contains($type, 'blob')
            || str_contains($type, 'binary')
            || str_contains($type, 'bytea');
    }

    private function scalar(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        if (is_array($value) || $value instanceof \JsonSerializable) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function pgsqlSchema(): string
    {
        $schema = (string) config('cloudview.pgsql_schema', 'public');

        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $schema) === 1 ? $schema : 'public';
    }
}
