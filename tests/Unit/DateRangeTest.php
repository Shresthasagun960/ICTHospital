<?php

namespace Tests\Unit;

use App\Support\CsvExport;
use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class DateRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-21 15:30:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_presets_cover_today_week_month_and_last_thirty_days(): void
    {
        $this->assertSame(['2026-10-21', '2026-10-21'], [DateRange::preset('today')->fromDate(), DateRange::preset('today')->toDate()]);
        $this->assertSame('2026-10-19', DateRange::preset('week')->fromDate());
        $this->assertSame('2026-10-01', DateRange::preset('month')->fromDate());
        $this->assertSame('2026-09-22', DateRange::preset('last30')->fromDate());
        $this->assertSame(30, DateRange::preset('last30')->days());
    }

    public function test_custom_ranges_are_parsed_ordered_and_capped(): void
    {
        $swapped = DateRange::fromRequest(new Request(['range' => 'custom', 'from' => '2026-10-10', 'to' => '2026-10-01']));
        $this->assertSame(['2026-10-01', '2026-10-10'], [$swapped->fromDate(), $swapped->toDate()]);
        $this->assertSame('00:00:00', $swapped->from->format('H:i:s'));
        $this->assertSame('23:59:59', $swapped->to->format('H:i:s'));

        $junk = DateRange::fromRequest(new Request(['range' => 'custom', 'from' => "2026-01-01' OR 1=1", 'to' => 'tomorrow']));
        $this->assertSame('2026-10-01', $junk->fromDate());

        $huge = DateRange::fromRequest(new Request(['range' => 'custom', 'from' => '2010-01-01', 'to' => '2026-10-21']));
        $this->assertLessThanOrEqual(732, $huge->days());

        $this->assertSame('month', DateRange::fromRequest(new Request(['range' => 'decade']))->preset);
    }

    public function test_csv_cells_that_look_like_formulas_are_neutralised(): void
    {
        $this->assertSame("'=SUM(A1)", CsvExport::safe('=SUM(A1)'));
        $this->assertSame("'@cmd", CsvExport::safe('@cmd'));
        $this->assertSame('-12.5', CsvExport::safe('-12.5'));
        $this->assertSame('-', CsvExport::safe('-'));
        $this->assertSame(42, CsvExport::safe(42));
    }
}
