<?php
namespace App\Http\Controllers;
use App\Services\Attendance\LeaveRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
final class EmployeeLeaveController extends Controller
{
    private function project(Request $request):int
    {
        $project=(int)getSelectedTown();abort_unless(LeaveRequests::canRead($request->user(),$project),403);
        abort_unless(Schema::hasTable('pending_updates')&&Schema::hasColumn('pending_updates','remarks'),409,'Existing approval storage is unavailable.');
        return $project;
    }
    public function index(Request $request)
    {
        $project=$this->project($request);$actor=$request->user();$review=LeaveRequests::canApprove($actor,$project);
        $profile=LeaveRequests::ownProfile($actor,$project);
        $query=LeaveRequests::query($project)->with(['submittedBy:id,name','approvedBy:id,name']);
        if(!$review)$query->where('submitted_by',$actor->id);
        $status=$request->validate(['status'=>'nullable|in:pending,approved,rejected'])['status']??null;
        if($status)$query->where('status',$status);
        $rows=$query->orderByDesc('id')->paginate(25)->withQueryString();
        // Each record is type- and project-validated before presentation.
        $rows->setCollection($rows->getCollection()->filter(fn($row)=>LeaveRequests::source($row,$project)!==null)->values());
        return view('admin.employees.leave',['title'=>'Employee Leave Requests','projectId'=>$project,'rows'=>$rows,'canRequest'=>$profile!==null,'canReview'=>$review,'status'=>$status]);
    }
    public function store(Request $request)
    {
        $project=$this->project($request);$data=$request->validate(['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from',
            'kind'=>'required|in:full_day,half_day,short_leave','reason'=>'required|string|max:500']);
        LeaveRequests::submit($request->user(),$project,$data);
        return redirect()->route('employee-leave.index')->with('success','Leave request submitted for independent approval.');
    }
    public function decide(Request $request,int $leaveId)
    {
        $project=$this->project($request);$data=$request->validate(['decision'=>'required|in:approved,rejected','reason'=>'required|string|max:500']);
        LeaveRequests::decide($request->user(),$project,$leaveId,$data['decision'],$data['reason']);
        return redirect()->route('employee-leave.index')->with('success','Leave request '.$data['decision'].'.');
    }
}
