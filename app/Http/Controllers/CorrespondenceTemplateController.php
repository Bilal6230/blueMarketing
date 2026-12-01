<?php
namespace App\Http\Controllers;
use App\Services\Correspondence\TemplateContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class CorrespondenceTemplateController extends Controller
{
 private function project():int {
  abort_unless(app()->environment('local','testing'),404);
  $id=(int)getSelectedTown();abort_unless($id>0&&\App\Models\Project::query()->whereKey($id)->where('is_active',1)->exists(),403);
  abort_unless(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id,403);return $id;
 }
 private function query(){return DB::table('correspondence_templates')->where('project_id',$this->project())->whereNull('deleted_at');}
 public function index(Request $r){
  $q=$this->query();$search=trim((string)$r->query('search',''));if($search!=='')$q->where(fn($x)=>$x->where('name','like','%'.$search.'%')->orWhere('category','like','%'.$search.'%'));
  return response()->json($q->orderBy('name')->paginate(20,['id','name','category','language','updated_at']));
 }
 public function show(int $id){$row=$this->query()->where('id',$id)->first();abort_unless($row,404);$row->body_html=TemplateContent::sanitize($row->body_html);return response()->json($row);}
 private function payload(Request $r):array {
  $data=$r->validate(['name'=>'required|string|max:150','category'=>'required|string|max:100','language'=>'required|in:ur,en,mixed','body_html'=>'required|string|max:250000']);
  try{$data['body_html']=TemplateContent::sanitize($data['body_html']);TemplateContent::validateTags($data['body_html']);if(trim(strip_tags($data['body_html']))==='')throw new \InvalidArgumentException('Template body is empty.');}
  catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['body_html'=>$e->getMessage()]);}
  return $data+['updated_by'=>auth()->id(),'updated_at'=>now()];
 }
 public function store(Request $r){$project=$this->project();$id=DB::table('correspondence_templates')->insertGetId($this->payload($r)+['project_id'=>$project,'created_at'=>now()]);return response()->json(['id'=>$id],201);}
 public function update(Request $r,int $id){$q=$this->query()->where('id',$id);abort_unless($q->exists(),404);$q->update($this->payload($r));return response()->json(['id'=>$id]);}
 public function destroy(int $id){abort_unless($this->query()->where('id',$id)->update(['deleted_at'=>now(),'updated_at'=>now(),'updated_by'=>auth()->id()]),404);return response()->json(['ok'=>true]);}
 public function defaults(){ $project=$this->project();foreach(TemplateContent::defaults() as $key=>$row){DB::table('correspondence_templates')->insertOrIgnore(array_replace($row,['body_html'=>TemplateContent::sanitize($row['body_html'])])+['project_id'=>$project,'default_key'=>$key,'language'=>'ur','created_at'=>now(),'updated_at'=>now(),'updated_by'=>auth()->id()]);}return response()->json(['ok'=>true]);}
 public function preview(Request $r){$this->project();$data=$r->validate(['body_html'=>'required|string|max:250000']);try{return response()->json(['html'=>TemplateContent::preview($data['body_html'])]);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['body_html'=>$e->getMessage()]);}}
}
