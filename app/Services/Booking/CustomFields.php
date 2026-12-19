<?php
namespace App\Services\Booking;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
final class CustomFields {
 public const TYPES=['text','textarea','number','decimal','email','tel','password','select','radio','multi_select','checkbox','toggle','date','time','datetime-local','url','currency','percentage','color'];
 public static function fields(int $project) {
 if(!Schema::hasTable('booking_custom_fields')) return collect();
 return DB::table('booking_custom_fields')->where('project_id',$project)->whereNull('deleted_at')->orderBy('position')->orderBy('id')->get()->map(function($f){$f->settings=json_decode($f->settings,true,512,JSON_THROW_ON_ERROR);return $f;});
 }
 public static function values(array $ids) {
 if(!Schema::hasTable('booking_custom_field_values'))return collect();
 return DB::table('booking_custom_field_values')->whereIn('booking_id',$ids)->get()->groupBy('booking_id')->map(fn($rows)=>$rows->keyBy('field_id'));
 }
 public static function save(Booking $booking,array $input,int $actor,bool $creating=false): void {
 foreach(self::fields((int)$booking->project_id) as $f){
 $s=$f->settings;$key=(string)$f->id;
 if(!array_key_exists($key,$input)){if(!$creating)continue;$v=$s['default']??null;}else $v=$input[$key];
 if($f->type==='password' && !$creating && ($v===null||$v===''))continue;
 $rules=[!empty($s['required'])?'required':'nullable'];
 $rules=array_merge($rules,match($f->type){
 'number'=>['integer'],'decimal','currency','percentage'=>['numeric'],'email'=>['email','max:254'],'url'=>['url','max:2048'],'date'=>['date_format:Y-m-d'],'time'=>['date_format:H:i'],'datetime-local'=>['date_format:Y-m-d\TH:i'],'toggle','checkbox'=>['in:0,1'],'select','radio'=>[\Illuminate\Validation\Rule::in($s['options']??[])],'multi_select'=>['array'], 'color'=>['regex:/^#[0-9a-fA-F]{6}$/'],default=>['string','max:10000']});
 validator(['value'=>$v],['value'=>$rules],[],['value'=>$f->name])->validate();
 if($f->type==='multi_select'){foreach($v??[] as $option)if(!in_array($option,$s['options']??[],true))throw ValidationException::withMessages(['custom_fields'=>'Invalid option for '.$f->name]);$v=json_encode($v??[]);}
 if($f->type==='password' && $v!==null && $v!=='')$v=Crypt::encryptString($v);
 DB::table('booking_custom_field_values')->updateOrInsert(['booking_id'=>$booking->id,'field_id'=>$f->id],['value'=>$v,'updated_by'=>$actor,'updated_at'=>now(),'created_at'=>now()]);
 }
 }
}
