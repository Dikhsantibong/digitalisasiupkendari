<?php

namespace App\Support;

/**
 * Splits the columns (mesin) of a wide printed table over several tables, so
 * the sheet of a whole UL is not cut off at the edge of the paper.
 */
class PrintColumns
{
    /**
     * Parts of about the same size, with the columns' own keys kept (the NO.
     * UNIT of a sheet goes on in the next part). Columns that fit stay one part.
     *
     * @template T
     *
     * @param  array<array-key, T>  $columns
     * @return list<array<array-key, T>>
     */
    public static function split(array $columns, int $max): array
    {
        if (count($columns) <= $max) {
            return [$columns];
        }

        $size = (int) ceil(count($columns) / ceil(count($columns) / $max));

        return array_chunk($columns, $size, true);
    }
}
