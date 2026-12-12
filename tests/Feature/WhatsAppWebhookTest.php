<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    private const URL = '/api/v1/whatsapp/webhook';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['communication.whatsapp.webhook_enabled'=>true,
            'communication.whatsapp.api'=>['business_account_id'=>'123','phone_number_id'=>'456',
                'app_secret'=>'fixture-secret','webhook_verify_token'=>'fixture-verify'],
            'communication.whatsapp.api_delivery_enabled'=>false]);
        Schema::create('projects', function (Blueprint $t) { $t->id(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); });
        (require database_path('migrations/2026_12_09_171000_create_whatsapp_outbox_table.php'))->up();
        DB::table('projects')->insert([['id'=>1],['id'=>2]]);
        foreach ([1,2] as $id) {
            DB::table('whatsapp_outbox')->insert(['id'=>$id,'project_id'=>$id,'source_type'=>'correspondence_notice',
                'source_id'=>$id,'recipient_phone'=>'+923001234567','message'=>'Fixture','mode'=>'api','status'=>'accepted',
                'provider_account_id'=>'123','provider_message_id'=>'wamid.fixture'.$id,'idempotency_key'=>str_repeat((string)$id,64),
                'attempts'=>1,'metadata'=>json_encode(['api_phone_number_id'=>'456','request_started_at'=>'2000-01-01 00:00:00'])]);
        }
    }

    private function payload(string $status, string $id='wamid.fixture1', string $account='123', string $sender='456', string $recipient='923001234567', ?string $at=null): array
    {
        return ['object'=>'whatsapp_business_account','entry'=>[['id'=>$account,'changes'=>[['field'=>'messages','value'=>[
            'messaging_product'=>'whatsapp','metadata'=>['phone_number_id'=>$sender],
            'statuses'=>[['id'=>$id,'status'=>$status,'recipient_id'=>$recipient,'timestamp'=>$at ?? (string)now('UTC')->timestamp,
                'errors'=>[['message'=>'private provider text']]]]
        ]]]]]];
    }

    private function send(array $payload, bool $valid=true)
    {
        $body=json_encode($payload, JSON_THROW_ON_ERROR);
        return $this->call('POST',self::URL,[],[],[],['CONTENT_TYPE'=>'application/json',
            'HTTP_X_HUB_SIGNATURE_256'=>'sha256='.hash_hmac('sha256',$body,$valid?'fixture-secret':'wrong')],$body);
    }

    private function row(int $id=1): object { return DB::table('whatsapp_outbox')->where('id',$id)->first(); }

    public function test_w08_verification_and_disabled_switch(): void
    {
        $this->get(self::URL.'?hub.mode=subscribe&hub.verify_token=fixture-verify&hub.challenge=12345')->assertOk()->assertSeeText('12345');
        $this->get(self::URL.'?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')->assertForbidden();
        config(['communication.whatsapp.webhook_enabled'=>false]);
        $this->send($this->payload('sent'))->assertNotFound();
        $this->assertSame('accepted',$this->row()->status);
    }

    public function test_w08_signature_is_required_and_raw_body_is_verified(): void
    {
        $this->send($this->payload('sent'),false)->assertForbidden();
        $this->postJson(self::URL,$this->payload('sent'))->assertForbidden();
        $this->assertSame('accepted',$this->row()->status);
        $this->send($this->payload('sent'))->assertOk();
        $this->assertSame('sent',$this->row()->status);
    }

    public function test_w08_monotonic_status_and_duplicate_replay(): void
    {
        $this->send($this->payload('sent'))->assertOk();
        $this->send($this->payload('delivered'))->assertOk();
        $this->send($this->payload('read'))->assertOk();
        $before=$this->row();
        $this->send($this->payload('read'))->assertOk();
        $this->send($this->payload('failed'))->assertOk();
        $this->send($this->payload('sent'))->assertOk();
        $this->assertEquals($before,$this->row());
        $this->assertSame('read',$before->status);
        $this->assertNotNull($before->sent_at);
        $this->assertNotNull($before->delivered_at);
        $this->assertNotNull($before->read_at);
        $this->assertSame('accepted',$this->row(2)->status);
    }

    public function test_w08_failure_is_sanitized_and_not_requeued(): void
    {
        $this->send($this->payload('failed'))->assertOk();
        $row=$this->row();
        $this->assertSame('failed',$row->status);
        $this->assertSame('PROVIDER_DELIVERY_FAILED',$row->last_error);
        $this->assertNull($row->next_attempt_at);
        $this->assertStringNotContainsString('private provider text',$row->metadata);
        $this->send($this->payload('delivered'))->assertOk();
        $this->assertSame('delivered',$this->row()->status);
        $this->assertNull($this->row()->last_error);
    }

    public function test_w08_wrong_account_sender_recipient_and_unknown_message_are_ignored(): void
    {
        foreach ([$this->payload('read','wamid.fixture1','999'),$this->payload('read','wamid.fixture1','123','999'),
            $this->payload('read','wamid.fixture1','123','456','923001234568'),$this->payload('read','wamid.unknown')] as $payload) {
            $this->send($payload)->assertOk();
        }
        $this->assertSame('accepted',$this->row()->status);
        $this->assertSame('accepted',$this->row(2)->status);
    }

    public function test_w08_early_callback_retries_without_guessing_provider_identity(): void
    {
        DB::table('whatsapp_outbox')->where('id',1)->update(['status'=>'sending','provider_message_id'=>null]);
        $this->send($this->payload('sent'))->assertStatus(503);
        $this->assertNull($this->row()->provider_message_id);
        DB::table('whatsapp_outbox')->where('id',1)->update(['status'=>'accepted','provider_message_id'=>'wamid.fixture1']);
        $this->send($this->payload('sent'))->assertOk();
        $this->assertSame('sent',$this->row()->status);
    }

    public function test_w08_out_of_order_and_stale_evidence_does_not_invent_timestamps(): void
    {
        $this->send($this->payload('read'))->assertOk();
        $this->send($this->payload('delivered'))->assertOk();
        $this->assertSame('read',$this->row()->status);
        $this->assertNull($this->row()->sent_at);
        $this->assertNull($this->row()->delivered_at);
        $this->send($this->payload('sent','wamid.fixture2','123','456','923001234567','1000000000'))->assertOk();
        // This timestamp is after the fixture request boundary, so it is valid delayed evidence.
        $this->assertSame('sent',$this->row(2)->status);
    }

    public function test_w08_free_and_uncertain_rows_are_not_promoted(): void
    {
        DB::table('whatsapp_outbox')->where('id',1)->update(['mode'=>'free','status'=>'manual_confirmed']);
        DB::table('whatsapp_outbox')->where('id',2)->update(['status'=>'uncertain']);
        $this->send($this->payload('read'))->assertOk();
        $this->send($this->payload('read','wamid.fixture2'))->assertOk();
        $this->assertSame('manual_confirmed',$this->row()->status);
        $this->assertSame('uncertain',$this->row(2)->status);
    }
}
