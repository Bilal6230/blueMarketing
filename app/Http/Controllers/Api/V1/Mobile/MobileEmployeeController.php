<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Models\EmployeeProfile;
use App\Support\Mobile\EmployeeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class MobileEmployeeController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    public function index(Request $request)
    {
        $actor=$request->user();
        abort_unless(EmployeeScope::canBrowseEmployees($actor),403,'Employee supervision is not permitted.');
        $data=$request->validate([
            'project_id'=>'nullable|integer|min:1','search'=>'nullable|string|max:150',
            'page'=>'nullable|integer|min:1|max:10000','per_page'=>'nullable|integer|min:1|max:100',
        ]);
        $project=$this->resolveSelectedProjectId($request,$actor);
        if ($project===null) $request->validate(['project_id'=>'required|integer|min:1']);
        $query=EmployeeScope::directory((int)$project);
        if (!\App\Support\Crm\TaskTeamAccess::isAdmin($actor))
            $query->whereIn('id',array_merge([(int)$actor->id],\App\Support\Crm\TaskTeamAccess::teamUsers($actor,(int)$project)));
        if (!empty($data['search'])) $query->where('name','like','%'.trim($data['search']).'%');
        $users=$query->orderBy('name')->orderBy('id')->paginate((int)($data['per_page']??50),['id','name']);
        $profiles=Schema::hasTable('employee_profiles')
            ? EmployeeProfile::query()->where('project_id',(int)$project)->where('is_active',true)
                ->whereIn('user_id',collect($users->items())->pluck('id'))
                ->orderBy('id')->get(['id','user_id'])->groupBy('user_id')
            : collect();
        return $this->successResponse('Employees loaded.',collect($users->items())->map(fn($user)=>[
            'id'=>(int)$user->id,'name'=>$user->name,
            'employee_profile_id'=>$profiles->get($user->id)?->first()?->id,
        ])->all(),['selected_project_id'=>(int)$project,'current_page'=>$users->currentPage(),
            'last_page'=>$users->lastPage(),'per_page'=>$users->perPage(),'total'=>$users->total()])
            ->header('Cache-Control','private, no-store');
    }
}
