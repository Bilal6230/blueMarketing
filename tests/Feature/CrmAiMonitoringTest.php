<?php
namespace Tests\Feature;

use App\Support\Crm\AiMonitoring;
use App\Services\Configuration\{AiProvider,ServiceIntegrations};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CrmAiMonitoringTest extends TestCase
{
    public function test_previous_complete_calendar_windows(): void
    {
        $now=CarbonImmutable::parse('2026-12-16 10:00:00','Asia/Karachi');
        foreach(['daily'=>['2026-12-15','2026-12-15'],'weekly'=>['2026-12-07','2026-12-13'],'monthly'=>['2026-11-01','2026-11-30']] as $frequency=>$expected){
            self::assertSame($expected,array_map(fn($date)=>$date->toDateString(),AiMonitoring::window($frequency,$now)));
        }
    }
    public function test_repeated_note_requires_substantive_normalized_duplicate(): void
    {
        self::assertFalse(AiMonitoring::repeated(['OK','ok','Different note text here']));
        self::assertTrue(AiMonitoring::repeated(['Customer requested another call tomorrow',' CUSTOMER requested   another call tomorrow ']));
    }
    public function test_provider_contract_uses_only_allowlisted_aggregate_fields(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/v1/chat/completions'=>Http::response(['choices'=>[['message'=>['content'=>'Review only.']]]])]);
        $answer=app(AiProvider::class)->complete(['provider'=>'openai','model'=>'test-model','api_key'=>'fake-key'],['eligible_leads'=>2,'activities'=>3,'customer_name'=>'Private name','notes'=>'Private notes']);
        self::assertSame('Review only.',$answer);
        Http::assertSent(fn($request)=>$request->url()==='https://api.openai.com/v1/chat/completions'&&!str_contains($request->body(),'Private')&&str_contains($request->body(),'eligible_leads'));
    }
    public function test_provider_failure_is_not_returned_as_success(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.anthropic.com/v1/messages'=>Http::response(['error'=>'fake failure'],503)]);
        $this->expectException(\Illuminate\Http\Client\RequestException::class);
        app(AiProvider::class)->complete(['provider'=>'anthropic','model'=>'test-model','api_key'=>'fake-key'],[]);
    }
    public function test_integration_secret_is_marked_sensitive(): void
    {
        self::assertTrue(ServiceIntegrations::fields()['ai']['api_key'][2]);
        self::assertCount(7,AiProvider::PROVIDERS);
    }
}
