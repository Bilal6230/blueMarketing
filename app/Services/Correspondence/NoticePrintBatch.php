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
  $rows=DB::table('correspondence_letters')->where('project_id',$project)->whereNotNull('notice_booking_id')->whereIn('id',$ids)->get()->keyBy('id');
  if($rows->count()!==count($ids))abort(404);
  return array_map(function($id)use($rows){$row=$rows->get($id);abort_unless($row->serial&&in_array($row->status,['Generated','Printed','Dispatched','Delivered'],true),409,'Notice unavailable for printing.');return $row;},$ids);
 }
 public static function documents(int $project,array $rows,array $layout,?callable $qr=null):array
 {
  $docs=[];
  foreach($rows as $row){
   $image=null;
   if($layout['qr']){
    $data=json_decode($row->notice_data,true,512,JSON_THROW_ON_ERROR);
    $plot=(int)($data['financial']['plot_id']??0);
    $booking=DB::table('bookings')->where('id',$row->notice_booking_id)->where('project_id',$project)->where('plot_id',$plot)->first();
    abort_unless($plot>0&&$booking&&DB::table('plots')->where('id',$plot)->where('project_id',$project)->whereNull('deleted_at')->exists(),409,'Plot QR is unavailable for this notice.');
    $image=($qr??fn($url)=>PrintQr::png($url))(route('correspondence.print.plot',['id'=>$plot]));
   }
   $docs[]=['html'=>$row->body_html,'serial'=>$row->serial,'date'=>$row->issue_date,'qr_png'=>$image];
  }
  return $docs;
 }
}
