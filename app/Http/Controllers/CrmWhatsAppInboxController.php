<?php
namespace App\Http\Controllers;

use App\Services\Communication\CrmWhatsAppInbox;
use App\Services\Communication\LeadApprovalNotifications;
use App\Models\PendingUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class CrmWhatsAppInboxController extends Controller
{
    private function project(Request $request): int
    {
        $project=(int)getSelectedTown();
        abort_unless(LeadApprovalNotifications::projectAccess($request->user(),$project)&&$request->user()->can('read lead'),403);
        return $project;
    }

    public function history(Request $request,int $lead,CrmWhatsAppInbox $inbox)
    {
        $data=$request->validate(['page'=>'nullable|integer|min:1|max:100000']);
        return response()->json($inbox->history($request->user(),$this->project($request),$lead,(int)($data['page']??1)))
            ->header('Cache-Control','private, no-store');
    }

    public function note(Request $request,int $lead,CrmWhatsAppInbox $inbox)
    {
        $data=$request->validate(['body'=>'required|string|max:2000','key'=>'required|uuid']);
        $inbox->note($request->user(),$this->project($request),$lead,$data['body'],$data['key']);
        return response()->json(['success'=>true]);
    }

    public function media(Request $request,int $receipt)
    {
        return app(\App\Services\Communication\CrmWhatsAppMedia::class)->download($request->user(),$this->project($request),$receipt);
    }

    public function resolve(Request $request,int $receipt)
    {
        $data=$request->validate(['decision'=>'required|in:link,create','lead_id'=>'required_if:decision,link|nullable|integer|min:1',
            'first_name'=>'nullable|string|max:25','last_name'=>'nullable|string|max:25','gender'=>'nullable|integer',
            'type'=>'nullable|integer','area_id'=>'nullable|integer','office_address'=>'nullable|string|max:1000','owner_id'=>'nullable|integer']);
        $id=app(\App\Services\Communication\CrmWhatsAppReview::class)->resolve($request->user(),$this->project($request),$receipt,$data);
        return response()->json(['lead_id'=>$id])->header('Cache-Control','private, no-store');
    }

    public function review(Request $request)
    {
        $project=$this->project($request);
        abort_unless($request->user()->hasRole('superadmin'),403);
        if(!$request->expectsJson())return view('admin.crm.whatsapp_review',['title'=>'WhatsApp Reviews']);
        $rows=PendingUpdate::where('table_name',CrmWhatsAppInbox::TYPE)->where('record_id',$project)->where('status','pending')
            ->latest('id')->paginate(25)->through(function($row){
                $v=$row->new_values;$p=json_decode(Crypt::decryptString($v['payload']),true,32,JSON_THROW_ON_ERROR);
                return ['id'=>(int)$row->id,'from'=>$p['from'],'body'=>$p['body'],'type'=>$v['type'],'at'=>gmdate('Y-m-d H:i:s',$v['received_at'])];
            });
        return response()->json($rows)->header('Cache-Control','private, no-store');
    }
}
