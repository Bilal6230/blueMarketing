<?php
namespace App\Http\Controllers;

use App\Services\Correspondence\NoticeAudience;
use App\Services\Correspondence\NoticeFinancialAudience;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CorrespondenceNoticeController extends Controller
{
    private function project():int
    {
        abort_unless(app()->environment('local','testing'),404);
        $id=(int)getSelectedTown();
        abort_unless($id>0&&Project::query()->whereKey($id)->where('is_active',1)->exists(),403);
        abort_unless(auth()->user()&&(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id),403);
        return $id;
    }
    public function page()
    {
        $this->project();
        return view('admin.correspondence.notices');
    }
    private function filters(Request $request):array
    {
        $filters=$request->validate([
            'booking_id'=>'nullable|integer|min:1','plot_no'=>'nullable|string|max:100',
            'customer_name'=>'nullable|string|max:150','phone'=>'nullable|string|max:50',
            'plot_size'=>'nullable|string|max:30','from'=>'nullable|date_format:Y-m-d',
            'to'=>'nullable|date_format:Y-m-d','sort'=>['nullable',Rule::in(array_merge(array_keys(NoticeAudience::SORTS),NoticeFinancialAudience::FIELDS))],
            'direction'=>'nullable|in:asc,desc','page'=>'nullable|integer|min:1',
            'per_page'=>'nullable|integer|in:10,25,50,100',
            'min_overdue_days'=>'nullable|integer|min:1|max:36500',
            'mode'=>'nullable|in:all,upcoming,general',
            'upcoming_days'=>'nullable|integer|min:1|max:365',
            'block_name'=>'nullable|string|max:100',
            'evidence_status'=>'nullable|in:Verified,Review required',
            'due_from'=>'nullable|date_format:Y-m-d','due_to'=>'nullable|date_format:Y-m-d',
            ...array_fill_keys(NoticeFinancialAudience::MONEY,'nullable|regex:/^[0-9]{1,12}(\\.[0-9]{1,2})?$/D'),
        ]);
        if(!empty($filters['from'])&&!empty($filters['to'])&&$filters['from']>$filters['to'])
            throw \Illuminate\Validation\ValidationException::withMessages(['to'=>'End date must not precede start date.']);
        if(!empty($filters['due_from'])&&!empty($filters['due_to'])&&$filters['due_from']>$filters['due_to'])
            throw \Illuminate\Validation\ValidationException::withMessages(['due_to'=>'Invalid due date range.']);
        if(($filters['mode']??'all')==='general'){
            foreach(array_merge(NoticeFinancialAudience::MONEY,['min_overdue_days','evidence_status','due_from','due_to']) as $key)if(isset($filters[$key]))throw \Illuminate\Validation\ValidationException::withMessages([$key=>'Financial filters are not applicable to general circulars.']);
        }
        return $filters;
    }
    public function selection(Request $request)
    {
        $project=$this->project();
        $filters=$this->filters($request);
        $input=$request->validate(['booking_ids'=>'required|array|min:1|max:2000','booking_ids.*'=>'required|integer|min:1|distinct']);
        $all=(new NoticeFinancialAudience)->read($project,$filters,now()->toDateString());
        $selected=\App\Services\Correspondence\NoticeRecipientSelection::validate($all,$input['booking_ids'],$filters['mode']??'all');
        return response()->json(['booking_ids'=>array_column($selected,'booking_id'),'count'=>count($selected)])->header('Cache-Control','private, no-store');
    }
    public function variables(Request $request)
    {
        $project=$this->project();$filters=$this->filters($request);
        $input=$request->validate(['booking_ids'=>'required|array|size:1','booking_ids.*'=>'required|integer|min:1','deadline'=>'nullable|date_format:Y-m-d|after_or_equal:today']);
        $today=now()->toDateString();$mode=$filters['mode']??'all';
        $all=(new NoticeFinancialAudience)->read($project,$filters,$today);
        $row=\App\Services\Correspondence\NoticeRecipientSelection::validate($all,$input['booking_ids'],$mode)[0];
        if($mode==='general'){
            $financial=(new NoticeFinancialAudience)->read($project,['booking_id'=>$row['booking_id']],$today);
            if(isset($financial[0]))$row=$financial[0];
        }
        $values=(new \App\Services\Correspondence\NoticeVariables)->read($project,$row,$mode,$today,$input['deadline']??null);
        // Report-only comparison: never pass these values to issuance or verified selection.
        $comparison=null;
        if($row['evidence_status']!=='Verified'){
            $booking=\Illuminate\Support\Facades\DB::table('bookings')->where('project_id',$project)->where('id',$row['booking_id'])->first();
            $ledger=\Illuminate\Support\Facades\DB::table('customer_ledger')->where('project_id',$project)->where('customer_id',$booking->customer_id)->where('plot_id',$booking->plot_id)->where('transaction_type','PPR')->where('is_active',1)->whereDate('date','<=',$today);
            $paid=bcsub((string)(clone $ledger)->sum('amount_out'),(string)(clone $ledger)->sum('amount_in'),2);
            $schedule=\Illuminate\Support\Facades\DB::table('booking_details')->where('booking_id',$booking->id)->whereNull('deleted_at');
            $due=(string)(clone $schedule)->whereDate('due_date','<=',$today)->sum('amount');
            $next=(clone $schedule)->whereDate('due_date','>',$today)->orderBy('due_date')->value('due_date');
            $fmt=fn($v)=>number_format((float)$v,2,'.',',');
            $comparison=['Total_Amount'=>$fmt($booking->total_price),'Paid_Amount'=>$fmt($paid),'Short_Amount'=>$fmt(max(0,(float)bcsub($due,$paid,2))),'Due_Date'=>$input['deadline']??($next?substr((string)$next,0,10):null)];
        }
        return response()->json(['report_only'=>$comparison,'values'=>$values,'evidence_status'=>$row['evidence_status'],'evidence_reason'=>$row['evidence_reason']??null,'missing'=>array_keys(array_filter($values,fn($v)=>$v===null))])->header('Cache-Control','private, no-store');
    }
    public function audience(Request $request,NoticeAudience $audience)
    {
        $project=$this->project();$filters=$this->filters($request);
        $today=now()->toDateString();
        $all=(new NoticeFinancialAudience)->read($project,$filters,$today);
        $page=(int)($filters['page']??1);$per=(int)($filters['per_page']??25);
        $rows=new LengthAwarePaginator(array_slice($all,($page-1)*$per,$per),count($all),$per,$page);
        $result=$rows->toArray()+['selectable_ids'=>\App\Services\Correspondence\NoticeRecipientSelection::ids($all,$filters['mode']??'all'),'as_of'=>$today,'blocks'=>array_values(array_unique(\App\Services\Correspondence\NoticeBlockMap::read($project))),'upcoming_days'=>(int)($filters['upcoming_days']??7)];
        return response()->json($result)->header('Cache-Control','private, no-store');
    }
}
