<?php

namespace Tests\Unit;

use App\Support\PrintColumns;
use PHPUnit\Framework\TestCase;

class PrintColumnsTest extends TestCase
{
    public function test_columns_that_fit_stay_one_part(): void
    {
        $this->assertSame([[]], PrintColumns::split([], 12));
        $this->assertSame([range(1, 12)], PrintColumns::split(range(1, 12), 12));
    }

    public function test_more_columns_are_divided_evenly_with_their_own_keys(): void
    {
        $parts = PrintColumns::split(range(1, 27), 12);

        $this->assertSame([9, 9, 9], array_map(count(...), $parts));
        $this->assertSame([0, 9, 18], array_map(array_key_first(...), $parts));
        $this->assertSame(range(1, 27), array_merge(...$parts));

        // 13 columns: 7 and 6, not 12 and a single one.
        $this->assertSame([7, 6], array_map(count(...), PrintColumns::split(range(1, 13), 12)));
    }
}
