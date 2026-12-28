<?php
namespace App\Http\Controllers;
use App\Services\Attendance\ProjectPayrollPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class ProjectPayrollPolicyController extends Controller
{
    public static function canManage($actor,int $project):bool
    {return $actor&&(int)$actor->status_id===1&&$actor->deleted_at===null&&$actor->hasAnyRole(['admin','superadmin'])&&$actor->can('read payroll')&&$actor->can('read setting')&&$actor->can('update setting')&&$project>0&&($actor->hasRole('superadmin')||(int)$actor->project_id===$project);}
    public function save(Request $request)
    {
        $actor=$request->user();$project=(int)getSelectedTown();abort_unless(self::canManage($actor,$project),403);
        abort_unless(Schema::hasTable('settings')&&DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->exists(),409,'Select an active project first.');
        $rules=['project_id'=>'required|integer|in:'.$project,'effective_from'=>'required|date_format:Y-m-d|after_or_equal:today','auto_prepare'=>'required|boolean','reason'=>'required|string|max:500',
            'absence_method'=>'required|in:employee,fixed,daily_salary','absence_amount'=>['nullable','required_if:absence_method,fixed','regex:/^\d{1,8}(?:\.\d{1,2})?$/D']];
        foreach(['late','early','task']as $k){$rules[$k.'_method']='required|in:none,fixed'.($k==='task'?'':',per_minute');$rules[$k.'_amount']=['nullable','required_unless:'.$k.'_method,none','regex:/^\d{1,8}(?:\.\d{1,2})?$/D'];}
        $data=$request->validate($rules);if($data['auto_prepare'])abort_unless($actor->can('create payroll'),403,'Payroll Create permission is required for automatic preparation.');
        try{ProjectPayrollPolicy::create($project,(int)$actor->id,$data);}catch(\DomainException $e){abort(409,$e->getMessage());}
        $message='Project payroll rules saved for the effective date.';
        return $request->expectsJson()?response()->json(['success'=>true,'message'=>$message]):back()->with('success',$message);
    }
}
