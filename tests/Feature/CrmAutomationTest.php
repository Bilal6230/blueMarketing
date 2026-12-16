<?php
namespace Tests\Feature;

use App\Support\Crm\Automation;
use Tests\TestCase;

final class CrmAutomationTest extends TestCase
{
    public function test_conditions_match_only_explicit_supported_fields(): void
    {
        $record=['crm_source'=>'phone','crm_business_type'=>'real_estate','crm_priority'=>'high'];
        self::assertTrue(Automation::conditionMatches($record,'any',null));
        self::assertTrue(Automation::conditionMatches($record,'source','phone'));
        self::assertTrue(Automation::conditionMatches($record,'business_type','real_estate'));
        self::assertTrue(Automation::conditionMatches($record,'priority','high'));
        self::assertFalse(Automation::conditionMatches($record,'source','website'));
        self::assertFalse(Automation::conditionMatches($record,'source',null));
        self::assertFalse(Automation::conditionMatches($record,'project_id','1'));
    }

    public function test_unknown_or_external_delivery_trigger_is_not_exposed(): void
    {
        self::assertArrayNotHasKey('whatsapp_send',Automation::TRIGGERS);
        self::assertArrayNotHasKey('payment_confirmed',Automation::TRIGGERS);
        self::assertArrayHasKey('closed_won',Automation::TRIGGERS);
        self::assertArrayHasKey('commitment_missed',Automation::TRIGGERS);
    }
}
