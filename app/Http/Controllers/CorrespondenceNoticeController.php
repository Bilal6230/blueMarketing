<?php
namespace App\Http\Controllers;

use App\Services\Correspondence\NoticeAudience;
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
    public function audience(Request $request,NoticeAudience $audience)
    {
        $project=$this->project();
        $filters=$request->validate([
            'booking_id'=>'nullable|integer|min:1','plot_no'=>'nullable|string|max:100',
            'customer_name'=>'nullable|string|max:150','phone'=>'nullable|string|max:50',
            'plot_size'=>'nullable|string|max:30','from'=>'nullable|date_format:Y-m-d',
            'to'=>'nullable|date_format:Y-m-d','sort'=>['nullable',Rule::in(array_keys(NoticeAudience::SORTS))],
            'direction'=>'nullable|in:asc,desc','page'=>'nullable|integer|min:1',
            'per_page'=>'nullable|integer|in:10,25,50,100',
        ]);
        if(!empty($filters['from'])&&!empty($filters['to'])&&$filters['from']>$filters['to'])
            throw \Illuminate\Validation\ValidationException::withMessages(['to'=>'End date must not precede start date.']);
        $rows=$audience->listing($project,$filters)->paginate($filters['per_page']??25);
        $rows->through(fn($row)=>$audience->present($row));
        return response()->json($rows)->header('Cache-Control','private, no-store');
    }
}
