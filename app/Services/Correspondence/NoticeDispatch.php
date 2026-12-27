<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NoticeDispatch
{
 public const STATES=['Generated','Printed','Dispatched','Delivered'];
 public static function query(int $project){return DB::table('correspondence_letters')->where('project_id',$project)->whereNotNull('notice_booking_id');}
 public static function plotQuery(int $project,int $plot)
 {
  abort_unless(DB::table('plots')->where('project_id',$project)->where('id',$plot)->whereNull('deleted_at')->exists(),404);
  // Immutable plot identity at generation, not the present owner or plot number.
  return self::query($project)->where('notice_data->financial->plot_id',$plot);
 }
 public static function next(string $status):?string {return match($status){'Generated'=>'Printed','Printed'=>'Dispatched','Dispatched'=>'Delivered',default=>null};}
 public static function change(int $project,int $id,array $input,int $actor):void
 {
  DB::transaction(function()use($project,$id,$input,$actor){
   $row=self::query($project)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
   $target=$input['status'];
   abort_unless(self::next($row->status)===$target,409,'Status has changed or transition is invalid. Refresh the register.');
   $changes=['status'=>$target,'updated_by'=>$actor,'updated_at'=>now()];
   $details=[];
   if($target==='Dispatched'){
    $method=$input['method']??null;
    if(!in_array($method,['Hand','Courier'],true))throw ValidationException::withMessages(['method'=>'Select a dispatch method.']);
    $courier=trim((string)($input['courier']??''));$tracking=trim((string)($input['tracking']??''));
    if($method==='Courier'&&($courier===''||$tracking===''))throw ValidationException::withMessages(['tracking'=>'Courier and tracking number are required.']);
    $changes['courier']=$method==='Courier'?$courier:null;$changes['tracking']=$method==='Courier'?$tracking:null;
    $details=['method'=>$method,'courier'=>$changes['courier'],'tracking'=>$changes['tracking']];
   }
   if($target==='Delivered'&&isset($input['delivery_date'])){
    if($input['delivery_date']<($row->issue_date??''))throw ValidationException::withMessages(['delivery_date'=>'Delivery cannot precede issue date.']);
    $details['delivery_date']=$input['delivery_date'];
    $details['proof']=RegisterMetadata::attachments($input['proof']??[]);
   }
   $events=json_decode($row->events??'[]',true,512,JSON_THROW_ON_ERROR);
   $events[]=['action'=>$target,'user_id'=>$actor,'created_at'=>now()->toDateTimeString(),'details'=>$details+['note'=>$input['note']??null]];
   $changes['events']=json_encode($events,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   self::query($project)->where('id',$id)->update($changes);
  });
 }
 public static function attachPdf(int $project,array $ids,string $snapshot,array $layout,int $actor):void
 {
  DB::transaction(function()use($project,$ids,$snapshot,$layout,$actor){
   $rows=self::query($project)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
   abort_unless($rows->count()===count($ids)&&$rows->every(fn($r)=>in_array($r->status,self::STATES,true)),409,'Notice batch changed.');
   foreach($rows as $row){
    $events=json_decode($row->events??'[]',true,512,JSON_THROW_ON_ERROR);
    $events[]=['action'=>'PDF created','user_id'=>$actor,'created_at'=>now()->toDateTimeString(),'details'=>['snapshot'=>$snapshot,'count'=>count($ids),'layout'=>$layout]];
    $changes=['events'=>json_encode($events,JSON_THROW_ON_ERROR),'updated_by'=>$actor,'updated_at'=>now()];
    if(count($ids)===1&&!$row->snapshot){$changes['snapshot']=$snapshot;$changes['layout']=json_encode($layout,JSON_THROW_ON_ERROR);}
    self::query($project)->where('id',$row->id)->update($changes);
   }
  });
 }
}
