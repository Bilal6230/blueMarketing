<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class BookingProposalBladeSyntaxTest extends TestCase
{
    public function test_proposal_templates_compile_to_valid_php(): void
    {
        foreach ([
            'admin/booking/proposals.blade.php',
            'admin/booking/partials/proposal-editor.blade.php',
            'admin/booking/partials/proposal-detail.blade.php',
        ] as $path) {
            $source = file_get_contents(resource_path('views/'.$path));
            $compiled = Blade::compileString($source);
            try {
                $tokens = token_get_all($compiled, TOKEN_PARSE);
                self::assertNotEmpty($tokens, $path);
            } catch (\ParseError $error) {
                self::fail($path.': '.$error->getMessage());
            }
        }
    }
    public function test_editor_keeps_centered_shell_and_tom_select_lifecycle(): void
    {
        $directory=file_get_contents(resource_path('views/admin/booking/proposals.blade.php')).file_get_contents(resource_path('views/admin/booking/partials/workspace-proposal-script.blade.php'));
        $editor=file_get_contents(resource_path('views/admin/booking/partials/proposal-editor.blade.php'));
        $script=file_get_contents(public_path('js/booking-proposal-editor.js'));
        self::assertStringContainsString('modal-dialog-centered',$directory);
        self::assertStringContainsString('height: min(600px, calc(100dvh - 32px))',$directory);
        self::assertStringContainsString('proposal-form-head',$editor);
        self::assertStringContainsString('proposal-form-footer',$editor);
        self::assertStringContainsString('new window.TomSelect(this,',$script);
        self::assertStringContainsString('this.tomselect.destroy()',$script);
        self::assertStringContainsString('skeleton();',$script);
        self::assertStringNotContainsString('.select2(',$script);
    }
    public function test_proposal_editor_anchors_dropdown_and_validates_all_tabs(): void
    {
        $directory=file_get_contents(resource_path('views/admin/booking/proposals.blade.php')).file_get_contents(resource_path('views/admin/booking/partials/workspace-proposal-script.blade.php'));
        $editor=file_get_contents(resource_path('views/admin/booking/partials/proposal-editor.blade.php'));
        $script=file_get_contents(public_path('js/booking-proposal-editor.js'));
        self::assertStringContainsString('.ts-wrapper{position:relative;', $directory);
        self::assertStringContainsString('top:100%;left:0;width:100%', $directory);
        self::assertStringNotContainsString('dropdownParent:', $script);
        self::assertStringContainsString('shown.bs.tab', $script);
        self::assertStringContainsString('form novalidate', $editor);
        self::assertStringContainsString('$.blueUiFeedback.validate($f)', $script);
        self::assertStringContainsString('if(!validate($f))return;', $script);
    }
    public function test_proposal_mutations_use_shared_confirmation_and_validation_feedback(): void
    {
        $directory=file_get_contents(resource_path('views/admin/booking/proposals.blade.php')).file_get_contents(resource_path('views/admin/booking/partials/workspace-proposal-script.blade.php'));
        $script=file_get_contents(public_path('js/booking-proposal-editor.js'));
        self::assertStringContainsString("$.blueUiFeedback.confirm({title:title,text:detail",$directory);
        self::assertStringContainsString('$.blueValidationFeedback.showErrors($form,errors)',$directory);
        self::assertStringContainsString("$.blueUiFeedback.confirm({title:editing?'Update proposal?'",$script);
        self::assertStringContainsString('$.blueValidationFeedback.showErrors($f,errors)',$script);
        self::assertStringContainsString("$.blueUiFeedback.notify('success'",$script);
        self::assertStringNotContainsString('toastr.',$directory.$script);
    }
    public function test_picker_search_and_preview_are_bounded():void
    {
        $script=file_get_contents(public_path('js/booking-proposal-editor.js'));
        self::assertStringContainsString("settings.preload='focus'",$script);
        self::assertStringContainsString('settings.loadThrottle=250',$script);
        self::assertStringNotContainsString("'form :input'",$script);
        self::assertStringContainsString('if(!batch){renumber($f);preview($f);}',$script);
    }
}
