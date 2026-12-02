<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NoticePrintBatch
{
 public static function rows(int $project,array $ids):array
 {
  $ids=array_map('intval',$ids);
  if(!$ids||count($ids)>150||count(array_unique($ids))!==count($ids))
   throw ValidationException::withMessages(['ids'=>'Select 1–150 distinct notices.']);
  $rows=DB::table('correspondence_letters')->where('project_id',$project)->whereNotNull('notice_booking_id')->whereIn('id',$ids)->get(['id','serial','status','issue_date','body_html','notice_booking_id','notice_data'])->keyBy('id');
  if($rows->count()!==count($ids))abort(404);
  return array_map(function($id)use($rows){$row=$rows->get($id);abort_unless($row->serial&&in_array($row->status,['Generated','Printed','Dispatched','Delivered'],true),409,'Notice unavailable for printing.');return $row;},$ids);
 }
 public static function documents(int $project,array $rows,array $layout,?callable $qr=null):array
 {
  $docs=[];$bytes=0;
  $bookings=$layout['qr']?DB::table('bookings')->where('project_id',$project)->whereIn('id',array_column($rows,'notice_booking_id'))->get(['id','plot_id'])->keyBy('id'):collect();
  $plots=$layout['qr']?DB::table('plots')->where('project_id',$project)->whereNull('deleted_at')->whereIn('id',$bookings->pluck('plot_id'))->pluck('id')->map(fn($id)=>(int)$id)->all():[];
  foreach($rows as $row){
   $image=null;
   $bytes+=strlen($row->body_html);
   if($bytes>10000000)throw ValidationException::withMessages(['ids'=>'Batch content exceeds 10 MB. Print a smaller batch.']);
   if($layout['qr']){
    $data=json_decode($row->notice_data,true,512,JSON_THROW_ON_ERROR);
    $plot=(int)($data['financial']['plot_id']??0);
    $booking=$bookings->get($row->notice_booking_id);
    abort_unless($plot>0&&$booking&&(int)$booking->plot_id===$plot&&in_array($plot,$plots,true),409,'Plot QR is unavailable for this notice.');
    $image=($qr??fn($url)=>PrintQr::png($url))(route('correspondence.print.plot',['id'=>$plot]));
   }
   $docs[]=['html'=>$row->body_html,'serial'=>$row->serial,'date'=>$row->issue_date,'qr_png'=>$image];
  }
  return $docs;
 }
}
