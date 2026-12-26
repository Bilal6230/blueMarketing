<?php

namespace Tests\Unit;

use App\Services\Assistant\BusinessActionCatalog;
use App\Models\User;
use Mockery;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__,2).'/app/Services/Assistant/BusinessActionCatalog.php';

final class AssistantBusinessActionCatalogTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__,2).'/'.$path);
    }

    public function test_all_existing_forms_have_fixed_editor_and_real_control_fields(): void
    {
        $entries=BusinessActionCatalog::entries();
        $screens=[
            'create-lead'=>['crm/lead.blade.php','id="lead-create-form"','data-target="#modal-tambah"','crm/profile_fields.blade.php'],
            'create-crm-ticket'=>['crm/tickets.blade.php','id="crm-ticket-create"','id="crm-ticket-new"'],
            'create-crm-campaign'=>['crm/campaigns.blade.php','id="crm-campaign-editor"','data-new-kind="{{ $kind }}"'],
            'create-crm-automation-rule'=>['crm/automation.blade.php','id="crm-automation-editor"','id="automation-new"'],
            'create-crm-billing-schedule'=>['crm/recurring_billing.blade.php','id="crm-billing-editor"','id="billing-new"'],
            'create-crm-internal-note'=>['crm/management.blade.php','id="qa-note-editor"','data-target="#qa-note-editor"'],
            'create-booking'=>['booking/sale.blade.php','id="bm-booking-create-form"','id="bm-booking-create-form"'],
            'create-booking-proposal'=>['booking/proposals.blade.php','id="proposal-editor-modal"','btn-success btn-sm bm-proposal-edit','booking/partials/proposal-editor.blade.php'],
            'create-stock-item'=>['stock/index.blade.php','id="itemForm"','id="stockNewItem"'],
            'create-stock-party'=>['stock/index.blade.php','id="partyForm"','id="stockNewParty"'],
            'create-stock-entry'=>['stock/index.blade.php','id="entryForm"','id="stockNewEntry"'],
            'create-stock-bill'=>['stock/index.blade.php','id="billForm"','id="stockNewBill"'],
            'create-letter-category'=>['correspondence/letters.blade.php','id="letterCategoryForm"','id="letterCategoryAdd"'],
            'create-letter-draft'=>['correspondence/letters.blade.php','id="letterForm"','id="letterNew"'],
            'create-bank-deposit'=>['finance/voucher/bank_transfer_workspace.blade.php','id="bankTransferCreateForm"','id="openTransferCreate"'],
            'create-bank-withdrawal'=>['finance/voucher/bank_transfer_workspace.blade.php','id="bankTransferCreateForm"','id="openTransferCreate"'],
            'create-plot-receipt'=>['finance/voucher/plot_receipt_workspace.blade.php','id="prNewVoucher"','id="prNewVoucher"','finance/voucher/original_ppr_create_modal.blade.php'],
        ];
        self::assertSame(array_keys($screens),array_keys($entries));
        foreach($screens as $key=>[$view,$formMarker,$openMarker]) {
            $source=$this->source('resources/views/admin/'.$view);
            self::assertStringContainsString($formMarker,$source,$key);
            self::assertStringContainsString($openMarker,$source,$key);
            if(isset($screens[$key][3])) $source.="\n".$this->source('resources/views/admin/'.$screens[$key][3]);
            $entry=$entries[$key];
            if($key==='create-booking') self::assertNull($entry['open']);
            else self::assertNotEmpty($entry['open'],$key);
            self::assertNotEmpty($entry['form'],$key);
            self::assertNotEmpty($entry['fields'],$key);
            self::assertTrue((bool)$entry['permissions']||is_callable($entry['guard']??null),$key);
            foreach($entry['fields'] as $field) {
                $actual=$field['name'];
                // Some actual controls expand static Blade arrays instead of literal name attrs.
                self::assertTrue(str_contains($source,'name="'.$actual.'"')
                    || str_contains($source,"'".$actual."'=>"),$key.': '.$actual);
                self::assertContains($field['type'],['text','textarea','number','date','datetime-local','select','checkbox','email','tel']);
                self::assertNotContains($actual,['_token','_method','password','id','request_key','version','reference_id','passed_source_id','action','counter_account_id','cash_account_id','bank_account_id','lead_id','project_id'],$key);
            }
            if($entry['route']!==null) self::assertStringContainsString("route('".$entry['route']."'",$source,$key);
        }
    }

    public function test_business_write_permissions_match_routes_and_sensitive_editors_are_prepare_only(): void
    {
        $e=BusinessActionCatalog::entries();
        $routes=$this->source('routes/web.php');
        $expected=[
            'create-lead'=>['create lead','crm.lead.store'],
            'create-crm-ticket'=>['update lead','crm.tickets.store'],
            'create-crm-campaign'=>['update setting','crm.campaigns.store'],
            'create-crm-automation-rule'=>['update setting','crm.automation.store'],
            'create-crm-billing-schedule'=>['update setting','crm.billing.store'],
            'create-crm-internal-note'=>['read lead','crm.management.note'],
            'create-booking'=>['create booking','bookings.store'],
            'create-booking-proposal'=>['create booking proposal','booking.proposals.store'],
        ];
        foreach($expected as $key=>[$permission,$route]) {
            self::assertContains($permission,$e[$key]['permissions']);
            self::assertSame($route,$e[$key]['route']);
            self::assertMatchesRegularExpression("/Route::post\([^;]+permission:".preg_quote($permission,'/')."[^;]+name\('".preg_quote($route,'/')."'\)/s",$routes);
        }
        foreach(['create-crm-campaign','create-crm-automation-rule','create-crm-billing-schedule',
            'create-crm-internal-note','create-booking','create-booking-proposal','create-stock-party','create-stock-entry','create-stock-bill',
            'create-letter-draft','create-bank-deposit','create-bank-withdrawal','create-plot-receipt'] as $key) {
            self::assertTrue($e[$key]['prepare_only'],$key);
        }
        self::assertSame(['finance bank-deposit create'],$e['create-bank-deposit']['permissions']);
        self::assertSame(['finance bank-withdrawal create'],$e['create-bank-withdrawal']['permissions']);
        self::assertSame(['finance plot-receipt create'],$e['create-plot-receipt']['permissions']);
        self::assertSame(['correspondence category manage'],$e['create-letter-category']['permissions']);
        self::assertSame(['correspondence letter create'],$e['create-letter-draft']['permissions']);
        foreach($e as $key=>$entry) {
            self::assertDoesNotMatchRegularExpression('/attendance|delete|archive|approve|reverse|post-voucher|transfer-owner|dispatch-letter|issue-letter/',$key);
        }
    }

    public function test_stock_guards_require_view_and_create_and_deep_links_only_pick_rendered_tabs(): void
    {
        try {
            $entries=BusinessActionCatalog::entries();
            foreach(['items'=>'create-stock-item','parties'=>'create-stock-party','entries'=>'create-stock-entry','billing'=>'create-stock-bill'] as $module=>$key) {
                $guard=$entries[$key]['guard'];
                $denied=Mockery::mock(User::class);
                $denied->shouldReceive('hasAnyRole')->andReturn(false);
                $denied->shouldReceive('can')->with('stock '.$module.' view')->andReturn(true);
                $denied->shouldReceive('can')->with('stock '.$module.' create')->andReturn(false);
                self::assertFalse($guard($denied,1),$key);
                $allowed=Mockery::mock(User::class);
                $allowed->shouldReceive('hasAnyRole')->andReturn(false);
                $allowed->shouldReceive('can')->with('stock '.$module.' view')->andReturn(true);
                $allowed->shouldReceive('can')->with('stock '.$module.' create')->andReturn(true);
                self::assertTrue($guard($allowed,1),$key);
            }
        } finally {
            Mockery::close();
        }
        $source=$this->source('resources/views/admin/stock/index.blade.php');
        self::assertStringContainsString("get('definition')",$source);
        self::assertStringContainsString("tabBtns.find(b=>b.dataset.view===requested",$source);
        self::assertStringContainsString("['entry','billing','stock','items','parties'].includes(requested)",$source);
        self::assertStringContainsString("setView(permitted ? permitted.dataset.view :",$source);
    }
}
