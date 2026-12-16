<?php
namespace Tests\Feature;
use App\Support\Crm\DeliveryKanban;
use Tests\TestCase;
final class CrmDeliveryKanbanTest extends TestCase
{
    public function test_stage_progression_and_revision_loop(): void
    {
        foreach(['onboarding'=>'agreement','agreement'=>'planning','planning'=>'creation','creation'=>'internal_review','internal_review'=>'client_review','client_review'=>'approval','approval'=>'scheduled','scheduled'=>'live','live'=>'completed'] as $from=>$to)
            self::assertTrue(DeliveryKanban::allowed($from,$to));
        self::assertTrue(DeliveryKanban::allowed('client_review','revision'));
        self::assertTrue(DeliveryKanban::allowed('revision','internal_review'));
    }
    public function test_skip_unknown_and_completed_are_denied(): void
    {
        self::assertFalse(DeliveryKanban::allowed('onboarding','completed'));
        self::assertFalse(DeliveryKanban::allowed('completed','creation'));
        self::assertFalse(DeliveryKanban::allowed('unknown','agreement'));
        self::assertFalse(DeliveryKanban::allowed('creation','creation'));
    }
}
