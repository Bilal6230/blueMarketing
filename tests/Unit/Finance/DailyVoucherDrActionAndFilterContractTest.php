<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class DailyVoucherDrActionAndFilterContractTest extends TestCase
{
    public function test_dr_has_same_role_scoped_edit_delete_and_revision_paths_as_cash_payment(): void
    {
        $root=dirname(__DIR__,3);
        $directory=file_get_contents($root.'/app/Http/Controllers/Finance/DailyVoucherDirectoryController.php');
        $editor=file_get_contents($root.'/app/Http/Controllers/Finance/RejectedCashVoucherController.php');
        $destroy=file_get_contents($root.'/app/Http/Controllers/LedgerController.php');
        self::assertIsString($directory);
        self::assertIsString($editor);
        self::assertIsString($destroy);
        self::assertStringContainsString("['CR', 'DR', 'CP','CCR','CDR']", $directory);
        self::assertStringContainsString("['CR','DR','CP','CCR','CDR']", $directory);
        self::assertStringContainsString("['CR','DR','CP','CCR','CDR']", $editor);
        self::assertStringContainsString("whereIn('type', ['CR','CP','DR','CCR','CDR','BOR','BOP'])", $destroy);
        self::assertStringContainsString("assertNoPendingCorrection", $destroy);
        self::assertStringContainsString("where('voucher_id',\$source->id)->exists()", $destroy);
    }

    public function test_daily_directory_has_no_visible_initial_toolbar_filter_card(): void
    {
        $root=dirname(__DIR__,3);
        $view=file_get_contents($root.'/resources/views/admin/finance/voucher/daily_directory.blade.php');
        self::assertIsString($view);
        self::assertStringNotContainsString('<x-finance.voucher-filter-card', $view);
        self::assertStringNotContainsString('id="dv-from"', $view);
        self::assertStringNotContainsString('id="dv-account"', $view);
        self::assertStringNotContainsString('id="dv-table-search"', $view);
        self::assertStringContainsString('id="dv-page-length"', $view);
        self::assertStringContainsString('class="card-footer dv-pagination-footer"', $view);
        self::assertStringContainsString('id="dv-reset-filters"', $view);
        self::assertStringContainsString('$.blueVoucherColumnFilters.init({', $view);
        self::assertStringContainsString('immediateChoices:true', $view);
        self::assertStringNotContainsString('<x-finance.voucher-column-filters', $view);
        self::assertStringContainsString('column_empty.*', file_get_contents($root.'/app/Http/Controllers/Finance/DailyVoucherDirectoryController.php'));
        self::assertStringContainsString('id="dv-create-voucher"', $view);
        self::assertStringContainsString('id="daily-voucher-filters" class="d-none"', $view);
    }

    public function test_plot_purchase_and_receipt_top_filters_are_not_in_html(): void
    {
        $root=dirname(__DIR__,3);
        foreach ([
            'plot_purchase_workspace.blade.php'=>['ppFilterForm','ppNewVoucher'],
            'plot_receipt_workspace.blade.php'=>['prFilterForm','prNewVoucher'],
        ] as $name=>$required) {
            $view=file_get_contents($root.'/resources/views/admin/finance/voucher/'.$name);
            self::assertIsString($view);
            self::assertStringNotContainsString('<x-finance.voucher-filter-card',$view,$name);
            if(str_starts_with($name,'plot_')){
                self::assertStringContainsString('class="d-none" aria-hidden="true"></form>',$view);
            }
            foreach($required as $id)self::assertStringContainsString('id="'.$id.'"',$view,$name);
        }
    }

    public function test_jv_sv_and_cv_registers_do_not_render_top_filter_cards(): void
    {
        $root=dirname(__DIR__,3);
        foreach([
            'index.blade.php'=>['jv-directory','jv-add'],
            'commision_index.blade.php'=>['journalTable','commision.voucher.create'],
        ] as $name=>$required){
            $view=file_get_contents($root.'/resources/views/admin/reports/vouchers/'.$name);
            self::assertIsString($view);
            self::assertStringNotContainsString('<x-finance.voucher-filter-card',$view,$name);
            foreach($required as $needle)self::assertStringContainsString($needle,$view,$name);
        }
    }

    public function test_jv_reversal_uses_shared_validation_confirmation_and_outcomes(): void
    {
        $root=dirname(__DIR__,3);
        $view=file_get_contents($root.'/resources/views/admin/reports/vouchers/index.blade.php');
        self::assertIsString($view);
        self::assertStringContainsString('$.blueUiFeedback.validate($form)',$view);
        self::assertStringContainsString("$.blueUiFeedback.confirm({title:deleting?",$view);
        self::assertStringContainsString('$.blueUiFeedback.failure($form,xhr',$view);
        self::assertStringContainsString("$.blueUiFeedback.notify('success'",$view);
        self::assertStringContainsString("if(!confirmed){\$form.data('fvc-busy',false)",$view);
        self::assertStringContainsString('table.ajax.reload(null,false)',$view);
    }

    public function test_balanced_bank_and_plot_forms_name_their_existing_opposite_accounts(): void
    {
        $root=dirname(__DIR__,3);
        $bank=file_get_contents($root.'/resources/views/admin/finance/voucher/bank_transfer_workspace.blade.php');
        $ppr=file_get_contents($root.'/resources/views/admin/finance/voucher/plot_receipt_workspace.blade.php');
        $purchase=file_get_contents($root.'/resources/views/admin/finance/voucher/plot_purchase_workspace.blade.php');
        self::assertStringContainsString('Counter Account', $bank);
        self::assertStringContainsString('id="cashAccount"', $bank);
        self::assertStringContainsString("$('#cashAccount').val(String(d.cash_account_id))",$bank);
        self::assertStringContainsString('Debit Account (Cash / Bank)', $ppr);
        self::assertStringContainsString("$('#prAccount').val(String(receipt.cash_account_id))",$ppr);
        self::assertStringContainsString('Credit Account (Seller / Payable)', $purchase);
        self::assertStringContainsString("$('#ppSeller').val(String(purchase.seller_account_id))",$purchase);
    }

    public function test_bd_bw_workspaces_have_no_rendered_top_filter_toolbar(): void
    {
        $root=dirname(__DIR__,3);
        $view=file_get_contents($root.'/resources/views/admin/finance/voucher/bank_transfer_workspace.blade.php');
        self::assertIsString($view);
        self::assertStringNotContainsString('<x-finance.voucher-filter-card', $view);
        self::assertStringContainsString('id="btFilterForm" class="d-none"', $view);
        self::assertStringNotContainsString('id="transferFrom"', $view);
        self::assertStringNotContainsString('id="transferTo"', $view);
        self::assertStringContainsString('id="btResetFilters"', $view);
        self::assertStringContainsString('id="openTransferCreate"', $view);
    }
}
