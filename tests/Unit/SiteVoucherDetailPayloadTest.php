<?php

namespace Tests\Unit;

use App\Http\Controllers\LabourController;
use PHPUnit\Framework\TestCase;

final class SiteVoucherDetailPayloadTest extends TestCase
{
    public function test_formatted_report_values_become_numeric_voucher_detail_list(): void
    {
        $report = [7 => [
            'name' => 'Example Worker', 'rate' => '1,800', 'days' => '1',
            'overtime' => '0', 'amount' => '1,800', 'attendance_ids' => [42],
        ], 12 => [
            'name' => 'Another Worker', 'rate' => '900', 'days' => '2',
            'overtime' => '0', 'amount' => '1,800', 'attendance_ids' => [43, 44],
        ]];
        $method = new \ReflectionMethod(LabourController::class, 'siteVoucherDetailPayload');
        $payload = $method->invoke(null, $report);
        self::assertTrue(array_is_list($payload));
        self::assertSame('1800', $payload[0]['rate']);
        self::assertSame('1800', $payload[0]['amount']);
        self::assertSame('900', $payload[1]['rate']);
        self::assertSame([42], $payload[0]['attendance_ids']);
        self::assertSame('1,800', $report[7]['rate']);
        foreach ($payload as $row) {
            self::assertTrue(is_numeric($row['rate']));
            self::assertTrue(is_numeric($row['days']));
        }
        self::assertTrue(array_is_list(json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)));
    }
}
