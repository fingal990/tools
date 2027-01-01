<?php

namespace Tests\Unit;

use App\Support\Sales\ResponseTime;
use PHPUnit\Framework\TestCase;

class ResponseTimeTest extends TestCase
{
    public function test_the_median_of_an_odd_count_is_the_middle_value(): void
    {
        $this->assertSame(7200, ResponseTime::median([10800, 3600, 7200]));
        $this->assertSame(60, ResponseTime::median([60]));
    }

    public function test_the_median_of_an_even_count_is_the_mean_of_the_two_middle_values(): void
    {
        $this->assertSame(9000, ResponseTime::median([36000, 3600, 10800, 7200]));
        $this->assertSame(2, ResponseTime::median([1, 2]));
    }

    public function test_there_is_no_median_without_data(): void
    {
        $this->assertNull(ResponseTime::median([]));
    }

    public function test_durations_read_in_hours_and_minutes(): void
    {
        $this->assertSame('—', ResponseTime::format(null));
        $this->assertSame('不到 1 分钟', ResponseTime::format(59));
        $this->assertSame('45 分钟', ResponseTime::format(45 * 60 + 30));
        $this->assertSame('2 小时', ResponseTime::format(7200));
        $this->assertSame('2 小时 30 分钟', ResponseTime::format(9000));
        $this->assertSame('50 小时 5 分钟', ResponseTime::format(50 * 3600 + 5 * 60));
    }

    public function test_waiting_times_use_the_largest_unit(): void
    {
        $this->assertSame('不到 1 分钟', ResponseTime::short(30));
        $this->assertSame('45 分钟', ResponseTime::short(45 * 60));
        $this->assertSame('5 小时', ResponseTime::short(5 * 3600 + 50 * 60));
        $this->assertSame('30 小时', ResponseTime::short(30 * 3600));
        $this->assertSame('3 天', ResponseTime::short(3 * 86400 + 3600));
    }
}
