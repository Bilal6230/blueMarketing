<?php
namespace Tests\Feature;

use App\Services\Correspondence\{NoticeVariables,TemplateContent};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class NoticeVariablesTest extends TestCase
{
    public function test_all_fifteen_actual_tags_and_financial_formatting():void
    {
        $row=['plot_no'=>'A-51','block_name'=>'A','plot_size'=>'5.14 Marla','evidence_status'=>'Verified','sale_cents'=>436900000,'paid_cents'=>100000000,'short_cents'=>118399400,'fine_outstanding_cents'=>12345];
        $lead=['first_name'=>'Test','last_name'=>'Customer','father_name'=>'Test Father','nic_number'=>'00000-0000000-0','mobile_number'=>'03000000000','home_address'=>'Test Address'];
        $v=NoticeVariables::values($row,$lead,'all','2026-12-02','2026-12-15');
        $this->assertSame(TemplateContent::TAGS,array_keys($v));
        $this->assertNull($v['Notice_No']);
        $this->assertSame('Test Customer',$v['Customer_Name']);
        $this->assertSame('4,369,000.00',$v['Total_Amount']);
        $this->assertSame('1,000,000.00',$v['Paid_Amount']);
        $this->assertSame('1,183,994.00',$v['Short_Amount']);
        $this->assertSame('123.45',$v['Total_Fine']);
        $this->assertSame('2026-12-15',$v['Due_Date']);
    }
    public function test_verified_general_preview_and_unverified_balances():void
    {
        $row=['evidence_status'=>'Verified','paid_cents'=>0];
        $lead=['mobile_number'=>' ','phone_number'=>'123','office_address'=>'Office'];
        $v=NoticeVariables::values($row,$lead,'general','2026-12-02');
        $this->assertSame('0.00',$v['Paid_Amount']);
        foreach(['Total_Amount','Short_Amount','Total_Fine'] as $tag)$this->assertNull($v[$tag]);
        $this->assertSame('123',$v['Phone_No']);
        $this->assertSame('Office',$v['Address']);
        $this->assertNull($v['Block_Name']);
        $this->assertNull($v['Due_Date']);
        $this->assertSame('0.00',NoticeVariables::values($row,$lead,'all','2026-12-02')['Paid_Amount']);
        $row['evidence_status']='Review required';
        $this->assertNull(NoticeVariables::values($row,$lead,'all','2026-12-02')['Paid_Amount']);
    }
    public function test_due_date_defaults_to_oldest_unpaid_then_next_due():void
    {
        $row=['evidence_status'=>'Verified','oldest_unpaid_date'=>'2026-11-05','next_due_date'=>'2026-12-05'];
        $this->assertSame('2026-11-05',NoticeVariables::values($row,[],'all','2026-12-02')['Due_Date']);
        $this->assertSame('2026-12-15',NoticeVariables::values($row,[],'all','2026-12-02','2026-12-15')['Due_Date']);
        unset($row['oldest_unpaid_date']);
        $this->assertSame('2026-12-05',NoticeVariables::values($row,[],'all','2026-12-02')['Due_Date']);
    }
    public function test_render_escapes_recipient_values_and_marks_preview():void
    {
        $html=NoticeVariables::render('<p>{Notice_No} {Customer_Name}</p>',['Customer_Name'=>'<img src=x onerror=alert(1)>'],true);
        $this->assertStringContainsString('PREVIEW',$html);
        $this->assertStringContainsString('&lt;img',$html);
        $this->assertStringNotContainsString('<img',$html);
    }
    public function test_only_referenced_missing_tags_block_rendering():void
    {
        $this->assertStringContainsString('Test',NoticeVariables::render('<p>{Customer_Name}</p>',['Customer_Name'=>'Test']));
        $this->expectException(ValidationException::class);
        NoticeVariables::render('<p>{Block_Name}</p>',['Block_Name'=>null]);
    }
}
