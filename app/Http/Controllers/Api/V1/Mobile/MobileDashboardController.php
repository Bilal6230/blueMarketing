<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Services\Communication\NotificationInbox;
use App\Support\Mobile\EmployeeScope;
use Illuminate\Http\Request;

class MobileDashboardController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    public function index(Request $request, MobileCrmController $crm, MobileTaskController $tasks, MobileAttendanceController $attendance, NotificationInbox $inbox)
    {
        $scope=$request->validate(['project_id'=>['nullable','integer','min:1'],'employee_id'=>['nullable','integer','min:1']]);
        $user=$request->user();
        $project=$this->resolveSelectedProjectId($request,$user);
        $supervision=EmployeeScope::capabilities($user);
        $employee=null;
        if (isset($scope['employee_id'])) {
            abort_unless(EmployeeScope::canBrowseEmployees($user),403,'Employee supervision is not permitted.');
            if ($project===null) $request->validate(['project_id'=>'required|integer|min:1']);
            $employee=EmployeeScope::validateMember((int)$project,(int)$scope['employee_id']);
        }
        $crmStats=$taskStats=$attendanceStats=$unread=null;
        if ($project!==null) {
            // The same authorized scopes and filters as the individual screens.
            // If a supervisor lacks a module's inspection grant, that module
            // must not present own-account statistics under another employee.
            if ($user->can('read lead') && ($employee===null || $supervision['crm'])) $crmStats=$crm->summary($request)->getData(true)['data'];
            if ($user->can('read employee task') && ($employee===null || $supervision['tasks'])) $taskStats=$tasks->summary($request)->getData(true)['data'];
            if ($employee===null || $supervision['attendance']) $attendanceStats=$attendance->staffToday($request)->getData(true)['data'];
            // Inbox remains the authenticated actor's; it is never impersonated.
            $unread=$inbox->unreadCount($user,$project);
        }
        return $this->successResponse('Dashboard loaded.',[
            'attendance'=>$attendanceStats,'tasks'=>$taskStats,'crm'=>$crmStats,
            'unread_notifications'=>$unread,'stock'=>null,'reports'=>null,'approvals'=>null,
        ],['selected_project_id'=>$project,'employee_id'=>$employee,'supervision'=>$supervision])->header('Cache-Control','private, no-store');
    }
}
