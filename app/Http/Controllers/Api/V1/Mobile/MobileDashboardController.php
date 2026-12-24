<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Services\Communication\NotificationInbox;
use Illuminate\Http\Request;

class MobileDashboardController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    public function index(Request $request, MobileCrmController $crm, MobileTaskController $tasks, MobileAttendanceController $attendance, NotificationInbox $inbox)
    {
        $request->validate(['project_id'=>['nullable','integer','min:1']]);
        $user=$request->user();
        $project=$this->resolveSelectedProjectId($request,$user);
        $crmStats=$taskStats=$attendanceStats=$unread=null;
        if ($project!==null) {
            // Consume the same scoped employee read models as the actual mobile
            // screens; do not count another employee's leads in the dashboard.
            if ($user->can('read lead')) $crmStats=$crm->summary($request)->getData(true)['data'];
            if ($user->can('read employee task')) $taskStats=$tasks->summary($request)->getData(true)['data'];
            $attendanceStats=$attendance->staffToday($request)->getData(true)['data'];
            $unread=$inbox->unreadCount($user,$project);
        }
        return $this->successResponse('Dashboard loaded.',[
            'attendance'=>$attendanceStats,'tasks'=>$taskStats,'crm'=>$crmStats,
            'unread_notifications'=>$unread,'stock'=>null,'reports'=>null,'approvals'=>null,
        ],['selected_project_id'=>$project])->header('Cache-Control','private, no-store');
    }
}
