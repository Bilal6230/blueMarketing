<?php

namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancellation letters describe an already recorded cancellation only; no financial action. */
final class CancellationNotice
{
    public function booking(int $project,int $id,bool $lock=false): object
    {
        $q=DB::table('bookings as b')->join('plots as p','p.id','=','b.plot_id')
            ->join('leads as c','c.id','=','b.customer_id')->where('b.project_id',$project)
            ->where('p.project_id',$project)->where('c.project_id',$project)
            ->where('b.id',$id)->where('b.cancel_status','1')->whereNotNull('b.cancel_posted_at')
            ->whereNull('b.deleted_at')->whereNull('p.deleted_at')->whereNull('c.deleted_at');
        if($lock)$q->lockForUpdate();
        $row=$q->first(['b.id','b.plot_id','b.customer_id','b.cancel_type','b.cancel_posted_at','b.reason','b.buyer_snapshot','p.name as plot_no','c.first_name','c.last_name','c.mobile_number','c.phone_number','c.email']);
        abort_unless($row&&in_array($row->cancel_type,['payment_not_received','plot_purchase','resale','re_sale'],true),404,'Recorded cancellation not found.');
        $snapshot=RegisterMetadata::decode($row->buyer_snapshot);
        $row->customer_name=trim((string)($snapshot['buyer_name']??($row->first_name.' '.$row->last_name)));
        $row->recipient_phone=trim((string)(trim((string)($snapshot['mobile']??''))!==''?$snapshot['mobile']:(trim((string)($snapshot['phone']??''))!==''?$snapshot['phone']:($row->mobile_number?:$row->phone_number))));
        $row->recipient_email=trim((string)($snapshot['email']??$row->email));
        abort_unless($row->customer_name!==''&&trim((string)$row->plot_no)!=='',409,'Cancellation recipient identity needs review.');
        return $row;
    }

    public function html(object $row,string $language,string $serial): string
    {
        $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $date=$e(substr($row->cancel_posted_at,0,10));
        $name=$e($row->customer_name);$plot=$e($row->plot_no);$serial=$e($serial);
        if($language==='ur')return '<div dir="rtl" lang="ur"><p>حوالہ: '.$serial.'</p><p>محترم '.$name.'</p><h3>بکنگ کی منسوخی کی اطلاع</h3><p>پلاٹ '.$plot.' کی بکنگ کی منسوخی مورخہ '.$date.' کو ریکارڈ ہو چکی ہے۔ منظور شدہ حساب اور مزید معلومات کے لیے دفتر سے رابطہ کریں۔</p></div>';
        return '<div dir="ltr" lang="en"><p>Reference: '.$serial.'</p><p>Dear '.$name.',</p><h3>Booking cancellation confirmation</h3><p>The cancellation of your booking for plot '.$plot.' was recorded on '.$date.'. Please contact the project office for the authorized settlement statement and further information.</p></div>';
    }

    public function generate(int $project,int $id,string $language,int $actor): int
    {
        return DB::transaction(function()use($project,$id,$language,$actor){
            NoticeRequest::lockSequence();
            $row=$this->booking($project,$id,true);
            $prior=NoticeDispatch::query($project)->where('notice_booking_id',$id)->where('category','Cancellation Notice')->where('notice_data->language',$language)->lockForUpdate()->first();
            if($prior)return (int)$prior->id;
            $today=now()->toDateString();$year=(int)substr($today,0,4);
            $seq=NoticeRequest::lastSequence($year)+1;$serial='NTC-'.substr(LetterRules::serial($year,$seq),4);
            $metadata=['mode'=>'cancellation','language'=>$language,'variables'=>['Notice_No'=>$serial,'Current_Date'=>$today,'Customer_Name'=>$row->customer_name,'Plot_No'=>$row->plot_no],
                'financial'=>['booking_id'=>$id,'plot_id'=>(int)$row->plot_id],
                'recipient_identity'=>['customer_id'=>(int)$row->customer_id,'booking_id'=>$id,'plot_id'=>(int)$row->plot_id],
                'recipient_email'=>$row->recipient_email,'cancellation_date'=>substr($row->cancel_posted_at,0,10)];
            return DB::table('correspondence_letters')->insertGetId(['project_id'=>$project,'notice_booking_id'=>$id,
                'notice_data'=>json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                'category'=>'Cancellation Notice','recipient'=>$row->customer_name,'contact'=>$row->recipient_phone,'subject'=>'Booking cancellation confirmation',
                'issue_date'=>$today,'body_html'=>TemplateContent::sanitize($this->html($row,$language,$serial)),
                'layout'=>json_encode(PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20,'serial'=>true,'date'=>true])),
                'serial'=>$serial,'serial_year'=>$year,'serial_sequence'=>$seq,'status'=>'Generated',
                'events'=>json_encode([['action'=>'Generated','user_id'=>$actor,'created_at'=>now()->toDateTimeString()]]),
                'created_by'=>$actor,'updated_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        });
    }
}
