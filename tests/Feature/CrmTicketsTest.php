<?php
namespace Tests\Feature;
use App\Support\Crm\Tickets;
use Tests\TestCase;
final class CrmTicketsTest extends TestCase
{
 public function test_ticket_lifecycle(): void {
  self::assertTrue(Tickets::allowed('open','in_progress',false));
  self::assertTrue(Tickets::allowed('in_progress','resolved',false));
  self::assertFalse(Tickets::allowed('resolved','closed',false));
  self::assertTrue(Tickets::allowed('resolved','closed',true));
  self::assertFalse(Tickets::allowed('closed','reopened',false));
  self::assertTrue(Tickets::allowed('closed','reopened',true));
  self::assertFalse(Tickets::allowed('open','closed',true));
 }
 public function test_customer_projection_excludes_private_notes_and_audit_metadata(): void {
  $history=[
   ['event'=>'note','visibility'=>'internal','at'=>'2026-12-16','body'=>'Private'],
   ['event'=>'note','visibility'=>'customer','at'=>'2026-12-16','body'=>'Public draft','actor_id'=>2,'request_key'=>'internal'],
   ['event'=>'assign','at'=>'2026-12-16','body'=>'Private assignment'],
  ];
  self::assertSame([['at'=>'2026-12-16','body'=>'Public draft']],Tickets::customerNotes($history));
 }
}
