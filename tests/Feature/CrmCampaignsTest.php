<?php
namespace Tests\Feature;
use App\Support\Crm\Campaigns;
use Tests\TestCase;
final class CrmCampaignsTest extends TestCase
{
 public function test_dynamic_segment_combines_fields_and_alternatives(): void
 {
  $record=['city'=>'Lahore','crm_source'=>'phone','crm_stage'=>'closed_won'];
  self::assertTrue(Campaigns::matches($record,['city'=>['Lahore','Karachi'],'crm_source'=>['phone']]));
  self::assertFalse(Campaigns::matches($record,['city'=>['Lahore'],'crm_source'=>['website']]));
  self::assertTrue(Campaigns::matches($record,[]));
  self::assertFalse(Campaigns::matches($record,['project_id'=>['1']]));
  self::assertFalse(Campaigns::matches($record,['city'=>'Lahore']));
  self::assertFalse(Campaigns::matches($record,['crm_product'=>['website']]));
 }
}
