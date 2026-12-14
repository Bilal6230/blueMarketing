<?php
namespace Tests\Unit\Crm;
use App\Support\Crm\SlaCalendar;
use PHPUnit\Framework\TestCase;

final class SlaCalendarTest extends TestCase
{
    private function policy(): array
    {
        return ['timezone'=>'Asia/Karachi','days'=>[1,2,3,4,5],'opens'=>'09:00','closes'=>'17:00',
            'response_minutes'=>60,'warning_minutes'=>15,'holidays'=>['2026-12-14'],'leave'=>[7=>['2026-12-15']]];
    }

    public function test_weekend_holiday_and_employee_leave_are_excluded(): void
    {
        $start=strtotime('2026-12-11 16:30:00+05:00');
        self::assertSame(strtotime('2026-12-15 09:30:00+05:00'),SlaCalendar::deadline($start,60,$this->policy(),8));
        self::assertSame(strtotime('2026-12-16 09:30:00+05:00'),SlaCalendar::deadline($start,60,$this->policy(),7));
    }

    public function test_before_hours_and_exact_shift_boundary(): void
    {
        $p=$this->policy();
        self::assertSame(strtotime('2026-12-16 10:00:00+05:00'),SlaCalendar::deadline(strtotime('2026-12-16 06:00:00+05:00'),60,$p,7));
        self::assertSame(strtotime('2026-12-16 17:00:00+05:00'),SlaCalendar::deadline(strtotime('2026-12-16 16:00:00+05:00'),60,$p,7));
    }

    public function test_timezone_offset_change(): void
    {
        $p=array_replace($this->policy(),['timezone'=>'America/New_York','holidays'=>[],'leave'=>[]]);
        self::assertSame(strtotime('2026-03-09 09:30:00-04:00'),SlaCalendar::deadline(strtotime('2026-03-06 16:30:00-05:00'),60,$p,7));
    }

    public function test_invalid_shift_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SlaCalendar::validate(array_replace($this->policy(),['closes'=>'08:00']));
    }
}
