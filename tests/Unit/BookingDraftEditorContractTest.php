<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BookingDraftEditorContractTest extends TestCase
{
    public function test_draft_editor_preserves_guarded_inputs_and_seven_tabs(): void
    {
        $root=dirname(__DIR__,2);
        $editor=file_get_contents($root.'/resources/views/admin/booking/partials/draft-editor.blade.php');
        foreach(['buyer','property','price','schedule','dealers','office','declaration'] as $tab){
            self::assertStringContainsString('id="draft-'.$tab.'-',$editor);
        }
        foreach(['expected_version','schedule_version','replace_pricing','replace_schedule','replace_dealers','buyer_edit','reason'] as $name){
            self::assertStringContainsString('name="'.$name.'"',$editor);
        }
        foreach(['project_id','plot_id','customer_id','total_price','crm_sync'] as $name){
            self::assertStringNotContainsString('name="'.$name.'"',$editor);
        }
        self::assertStringContainsString("route('booking.drafts.update',",$editor);
        self::assertStringContainsString("@method('PUT')",$editor);
    }

    public function test_directory_keeps_modal_ajax_and_validation_tab_routing(): void
    {
        $view=file_get_contents(dirname(__DIR__,2).'/resources/views/admin/booking/drafts.blade.php');
        foreach(["@include('admin.booking.partials.draft-editor')","draftPreview(","revealDraftField(",".tab('show')","bm:account-refresh","booking_modal","message.source!=="] as $fragment){
            self::assertStringContainsString($fragment,$view);
        }
    }
}
