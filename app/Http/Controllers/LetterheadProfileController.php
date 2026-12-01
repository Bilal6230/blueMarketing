<?php
namespace App\Http\Controllers;
use App\Services\Correspondence\PrintLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class LetterheadProfileController extends Controller {
 private function project():int{abort_unless(app()->environment('local','testing'),404);$id=(int)getSelectedTown();abort_unless($id>0&&\App\Models\Project::query()->whereKey($id)->where('is_active',1)->exists(),403);abort_unless(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id,403);return $id;}
 private function query(){return DB::table('letterhead_profiles')->where('project_id',$this->project())->whereNull('deleted_at');}
 public function index(){return response()->json($this->query()->orderBy('name')->get()->map(function($r){$r->layout=json_decode($r->layout,true,512,JSON_THROW_ON_ERROR);return $r;}));}
 private function data(Request $r):array{$v=$r->validate(['name'=>'required|string|max:150','layout'=>'required|array']);try{$layout=PrintLayout::normalize($v['layout']);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['layout'=>$e->getMessage()]);}return ['name'=>$v['name'],'layout'=>json_encode($layout,JSON_THROW_ON_ERROR),'updated_by'=>auth()->id(),'updated_at'=>now()];}
 public function store(Request $r){$id=DB::table('letterhead_profiles')->insertGetId($this->data($r)+['project_id'=>$this->project(),'created_at'=>now()]);return response()->json(['id'=>$id],201);}
 public function update(Request $r,int $id){$q=$this->query()->where('id',$id);abort_unless($q->exists(),404);$q->update($this->data($r));return response()->json(['id'=>$id]);}
 public function destroy(int $id){abort_unless($this->query()->where('id',$id)->update(['deleted_at'=>now(),'updated_at'=>now(),'updated_by'=>auth()->id()]),404);return response()->json(['ok'=>true]);}
}
