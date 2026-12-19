<?php
namespace App\Http\Controllers;
use App\Models\Booking;
use App\Services\Booking\CustomFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class BookingCustomFieldController extends Controller {
 public function reorder(Request $r){
 $p=(int)getSelectedTown();$ids=$r->validate(['ids'=>'required|array','ids.*'=>'required|integer|distinct'])['ids'];
 DB::transaction(function()use($p,$ids){
 DB::table('projects')->where('id',$p)->lockForUpdate()->firstOrFail();
 $q=DB::table('booking_custom_fields')->where('project_id',$p)->whereNull('deleted_at');
 $actual=(clone $q)->pluck('id')->map(fn($id)=>(int)$id)->sort()->values()->all();
 $given=collect($ids)->map(fn($id)=>(int)$id)->sort()->values()->all();
 abort_unless($actual===$given,422,'Column list changed. Reopen the modal and try again.');
 foreach($ids as $position=>$id)(clone $q)->where('id',$id)->update(['position'=>$position,'updated_at'=>now()]);
 });return response()->json(['success'=>true,'message'=>'Column order saved.']);
 }
 public function store(Request $r){return $this->write($r,null);}
 public function update(Request $r,int $id){return $this->write($r,$id);}
 private function write(Request $r,?int $id){
 $p=(int)getSelectedTown();
 $d=$r->validate(['name'=>'required|string|max:100','type'=>['required',Rule::in(CustomFields::TYPES)],'options'=>'nullable|string|max:10000','placeholder'=>'nullable|string|max:200','default'=>'nullable|string|max:1000','position'=>'nullable|integer|min:0|max:10000']);
 $options=array_values(array_unique(array_filter(array_map('trim',explode(',',$d['options']??'')),fn($x)=>$x!=='')));
 if(in_array($d['type'],['select','radio','multi_select'],true)&&!$options)throw \Illuminate\Validation\ValidationException::withMessages(['options'=>'Enter at least one option.']);
 if(in_array($d['type'],['select','radio'],true)&&isset($d['default'])&&$d['default']!==''&&!in_array($d['default'],$options,true))throw \Illuminate\Validation\ValidationException::withMessages(['default'=>'Select a valid default option.']);
 $s=['options'=>$options,'placeholder'=>$d['placeholder']??'','default'=>$d['type']==='password'?null:($d['default']??null)];
 foreach(['required','inline','list','create','edit'] as $key)$s[$key]=$r->boolean($key);
 DB::transaction(function()use($p,$id,$d,$s){
 DB::table('projects')->where('id',$p)->lockForUpdate()->firstOrFail();
 $q=DB::table('booking_custom_fields')->where('project_id',$p)->whereNull('deleted_at');
 abort_if((clone $q)->where('name',$d['name'])->when($id,fn($q)=>$q->where('id','<>',$id))->exists(),422,'Column name already exists.');
 $data=['name'=>$d['name'],'type'=>$d['type'],'settings'=>json_encode($s),'position'=>$d['position']??0,'updated_at'=>now()];
 if($id){$old=(clone $q)->where('id',$id)->firstOrFail();abort_if($old->type!==$d['type']&&DB::table('booking_custom_field_values')->where('field_id',$id)->exists(),422,'Cannot change the type of a field containing values.');$q->where('id',$id)->update($data);}
 else DB::table('booking_custom_fields')->insert($data+['project_id'=>$p,'created_at'=>now()]);
 });return $r->expectsJson()?response()->json(['success'=>true,'message'=>'Custom column saved.']):back()->with('success','Custom column saved.');
 }
 public function destroy(Request $r,int $id){DB::table('booking_custom_fields')->where('project_id',(int)getSelectedTown())->where('id',$id)->whereNull('deleted_at')->update(['deleted_at'=>now()]);return $r->expectsJson()?response()->json(['success'=>true,'message'=>'Custom column deleted.']):back();}
 public function value(Request $r,int $id,int $field){
 $p=(int)getSelectedTown();
 DB::transaction(function()use($r,$id,$field,$p){
 DB::table('projects')->where('id',$p)->lockForUpdate()->firstOrFail();
 $b=Booking::where('project_id',$p)->where('cancel_status','0')->lockForUpdate()->findOrFail($id);
 $f=CustomFields::fields($p)->firstWhere('id',$field);abort_unless($f&&!empty($f->settings['inline'])&&!empty($f->settings['list'])&&$f->type!=='password',403);
 CustomFields::save($b,[$field=>$r->input('value')],(int)$r->user()->id);
 });return response()->json(['success'=>true,'message'=>'Custom value saved.']);
 }
}
