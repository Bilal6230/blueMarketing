<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NoticeVariables
{
    public const FINANCIAL=['Total_Amount','Paid_Amount','Short_Amount','Total_Fine'];

    public function read(int $project,array $row,string $mode,string $today,?string $deadline=null):array
    {
        return $this->readRecipient($project,$row,$mode,$today,$deadline)['values'];
    }

    /** Capture recipient identity from the exact row used to render the notice. */
    public function readRecipient(int $project,array $row,string $mode,string $today,?string $deadline=null,bool $lock=false):array
    {
        $query=(new NoticeAudience)->query($project)->where('b.id',$row['booking_id'])->where('p.id',$row['plot_id']);
        if($lock)$query->lockForUpdate();
        $columns=['c.id as customer_id','c.father_name','c.nic_number','c.home_address','c.office_address','c.first_name','c.last_name','c.mobile_number','c.phone_number'];
        if(\Illuminate\Support\Facades\Schema::hasColumn('leads','email'))$columns[]='c.email';
        $lead=$query->first($columns);
        if(!$lead)throw ValidationException::withMessages(['booking_id'=>'Recipient is no longer eligible.']);
        return ['customer_id'=>(int)$lead->customer_id,'email'=>$lead->email??null,'values'=>self::values($row,(array)$lead,$mode,$today,$deadline)];
    }

    public static function values(array $row,array $lead,string $mode,string $today,?string $deadline=null):array
    {
        $clean=static fn($v)=>trim((string)($v??''))!==''?trim((string)$v):null;
        $money=static fn($key)=>($row['evidence_status']??null)==='Verified'&&isset($row[$key])
            ? number_format($row[$key]/100,2,'.',','):null;
        return [
            'Notice_No'=>null, // Reserved only during issuance.
            'Current_Date'=>$today,
            'Customer_Name'=>$clean(($lead['first_name']??'').' '.($lead['last_name']??'')),
            'Father_Name'=>$clean($lead['father_name']??null),
            'CNIC'=>$clean($lead['nic_number']??null),
            'Phone_No'=>$clean($lead['mobile_number']??null)??$clean($lead['phone_number']??null),
            'Address'=>$clean($lead['home_address']??null)??$clean($lead['office_address']??null),
            'Plot_No'=>$clean($row['plot_no']??null),
            'Block_Name'=>$clean($row['block_name']??null),
            'Plot_Size'=>$clean($row['plot_size']??null),
            'Total_Amount'=>$money('sale_cents'),
            'Paid_Amount'=>$money('paid_cents'),
            'Short_Amount'=>$money('short_cents'),
            'Due_Date'=>$clean($deadline)??$clean($row['oldest_unpaid_date']??null)??$clean($row['next_due_date']??null),
            'Total_Fine'=>$money('fine_outstanding_cents'),
        ];
    }

    /** Only referenced missing fields block output. Preview serial is explicitly nonofficial. */
    public static function render(string $html,array $values,bool $preview=false):string
    {
        $html=TemplateContent::sanitize($html);
        TemplateContent::validateTags($html);
        if($preview)$values['Notice_No']='PREVIEW — NOT ISSUED';
        $replace=[];$missing=[];
        foreach(TemplateContent::TAGS as $tag){
            $token='{'.$tag.'}';
            if(!str_contains($html,$token))continue;
            if(!isset($values[$tag])||trim((string)$values[$tag])===''){$missing[]=$tag;continue;}
            $replace[$token]=htmlspecialchars((string)$values[$tag],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        }
        if($missing)throw ValidationException::withMessages(['body_html'=>'Missing required variables: '.implode(', ',$missing)]);
        return strtr($html,$replace);
    }
}
