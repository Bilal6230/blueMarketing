<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class BookingCustomFieldsUiContractTest extends TestCase {
 public function test_custom_columns_use_shared_ajax_feedback(): void {
 $view=file_get_contents(__DIR__.'/../../resources/views/admin/booking/index.blade.php');
 $view.=file_get_contents(__DIR__.'/../../resources/views/admin/booking/partials/workspace-sale-script.blade.php');
 $modal=file_get_contents(__DIR__.'/../../resources/views/admin/booking/partials/custom-columns-modal.blade.php');
 $this->assertStringContainsString("submit.bmPlotWorkspace','#bookingCustomColumns form",$view);
 $this->assertStringContainsString('$.blueUiFeedback.failure(form,xhr',$view);
 $this->assertStringContainsString('refreshBookingRows(true)',$view);
 $this->assertStringContainsString('$.blueUiFeedback.confirm',$view);
 $this->assertStringContainsString('Saved Columns',$modal);
 $this->assertStringNotContainsString("draggable:'true'",$view);
 $this->assertStringContainsString("->attr('draggable'",str_replace('.attr(', '->attr(', $view));
 $this->assertStringContainsString('modal-dialog-centered modal-dialog-scrollable',$modal);
 $this->assertStringContainsString('bm-custom-default-control',$modal);
 $this->assertStringContainsString('function syncCustomOptions(form, suppliedDefault)',$view);
 $this->assertStringContainsString('bm-custom-edit',$modal);
 $this->assertStringContainsString('Add custom column?',$view);
 $this->assertStringContainsString('Update custom value?',$view);
 $this->assertStringNotContainsString('onsubmit="return confirm',$modal);
 $this->assertStringNotContainsString('.done(()=>location.reload())',$view);
 }
}
