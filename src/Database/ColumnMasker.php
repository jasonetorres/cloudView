<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Database;

class ColumnMasker
{
    public function masks(string $column): bool
    {
        if (! config('cloudview.mask_columns', true)) {
            return false;
        }

        $haystack = strtolower($column);

        foreach (config('cloudview.masked_column_fragments', []) as $fragment) {
            $fragment = strtolower(trim((string) $fragment));

            if ($fragment !== '' && str_contains($haystack, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function apply(array $row): array
    {
        $mask = (string) config('cloudview.mask', '********');

        foreach ($row as $column => $value) {
            if ($this->masks((string) $column)) {
                $row[$column] = $mask;
            }
        }

        return $row;
    }
}
