<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class DealerDirectoryUiContractTest extends TestCase
{
    public function test_dealer_reuses_shared_directory_and_ajax_forms(): void
    {
        $root=__DIR__.'/../..';
        $view=file_get_contents($root.'/resources/views/admin/dealers/index.blade.php');
        foreach(['content-wrapper bm-modern-accounts','content-header','bm-account-card','bmAccountDirectory','bm-cell-skeleton-row','bm-account-footer-placeholder','modern-account-directory.js','modern-user-directory.css','new FormData(this)','$.ajax(','blue-actions-cell','bm:account-refresh'] as $token)
            self::assertStringContainsString($token,$view);
        self::assertStringNotContainsString('document.addEventListener',$view);
        self::assertStringNotContainsString('fetch(url',$view);
        self::assertStringNotContainsString('class="form-inline"',$view);
    }
    public function test_ajax_responses_and_refresh_preserve_permissions(): void
    {
        $root=__DIR__.'/../..';
        $controller=file_get_contents($root.'/app/Http/Controllers/DealerController.php');
        self::assertStringContainsString('expectsJson()',$controller);
        self::assertStringContainsString("can('create dealer')",$controller);
        self::assertStringContainsString("can('dealer link')",$controller);
        $shared=file_get_contents($root.'/public/js/modern-account-directory.js');
        self::assertStringContainsString("kind==='dealer'",$shared);
        self::assertStringContainsString("find('#dealer-modals')",$shared);
    }
    public function test_enhanced_dealer_selects_do_not_inherit_double_input_border(): void
    {
        $root=__DIR__.'/../..';
        $form=file_get_contents($root.'/resources/views/admin/dealers/form.blade.php');
        $view=file_get_contents($root.'/resources/views/admin/dealers/index.blade.php');
        self::assertStringContainsString('class="bm-dealer-select" data-dealer-options="account"',$form);
        self::assertStringContainsString('class="bm-dealer-select" data-dealer-options="crm"',$form);
        self::assertStringNotContainsString('Existing Liability Account',$form);
        self::assertStringContainsString('.ts-wrapper .ts-control input',$view);
    }
    public function test_add_and_edit_share_wide_responsive_three_column_editor(): void
    {
        $root=__DIR__.'/../..';
        $form=file_get_contents($root.'/resources/views/admin/dealers/form.blade.php');
        $view=file_get_contents($root.'/resources/views/admin/dealers/index.blade.php');
        self::assertStringContainsString('bm-dealer-editor',$form);
        self::assertStringContainsString('bm-dealer-fields',$form);
        self::assertStringContainsString('col-12 col-md-6 col-lg-4',$form);
        self::assertStringNotContainsString('max-height:65vh',$form);
        self::assertStringContainsString('max-width:1140px!important',$view);
        self::assertStringContainsString('max-height:none;overflow:auto',$view);
    }
    public function test_history_modal_and_exact_dealer_status_filter(): void
    {
        $root=__DIR__.'/../..';
        $view=file_get_contents($root.'/resources/views/admin/dealers/index.blade.php');
        $controller=file_get_contents($root.'/app/Http/Controllers/DealerController.php');
        $js=file_get_contents($root.'/public/js/modern-account-directory.js');
        self::assertStringContainsString('id="dealer-history-modal"',$view);
        self::assertStringContainsString('dealer-history-retry',$view);
        self::assertStringContainsString("request->ajax()?'admin.dealers.history-content'",$controller);
        self::assertStringContainsString('return value===wanted;',$js);
        self::assertStringContainsString("kind==='dealer'",$js);
    }
}
