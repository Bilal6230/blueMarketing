<?php

namespace Tests\Unit;

use App\Support\Crm\LegacyIdentity;
use PHPUnit\Framework\TestCase;

final class CrmLegacyIdentityTest extends TestCase
{
    public function test_equivalent_pakistani_mobile_formats(): void
    {
        foreach (['03001234567','3001234567','+92 300 1234567','0092-300-1234567','923001234567'] as $number) {
            self::assertSame('+923001234567',LegacyIdentity::mobile($number));
        }
    }

    public function test_unsupported_values_do_not_become_identity_keys(): void
    {
        foreach ([null,'','123','abc03001234567','030012345678','+44 7700 900123'] as $number) {
            self::assertNull(LegacyIdentity::mobile($number));
        }
    }

    public function test_cnic_format_and_placeholders(): void
    {
        self::assertSame('3520212345671',LegacyIdentity::cnic('35202-1234567-1'));
        self::assertSame('3520212345671',LegacyIdentity::cnic('3520212345671'));
        self::assertNull(LegacyIdentity::cnic('00000-0000000-0'));
        self::assertNull(LegacyIdentity::cnic('1234'));
    }
}
