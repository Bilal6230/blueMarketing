<?php
namespace App\Http\Controllers;

use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\CaptureSettings;
use App\Support\Crm\CaptureRetry;
use App\Support\Crm\LeadCatalog;
use Illuminate\Http\Request;

final class CrmCaptureSettingsController extends Controller
{
    private function project(Request $r): int
    {
        $project=(int)getSelectedTown();
        CaptureSettings::manage($r->user(),$project);
        return $project;
    }

    public function index(Request $r)
    {
        $project=$this->project($r);
        $connectors=[];
        foreach(CaptureSettings::all() as $key=>$c){
            if((int)$c['project_id']!==$project)continue;
            $connectors[]=['key'=>$key,'credential_configured'=>!empty($c['secret'])||!empty($c['access_token']),
                'read_only'=>isset(config('crm_capture.connectors',[])[$key])]+
                \Illuminate\Support\Arr::only($c,['kind','enabled','owner_id','page_id','form_id','instagram_id','ad_account_id','campaign_id','gender','lead_type','area_id','office_address','business_type','mapping']);
        }
        $events=PendingUpdate::where('record_id',$project)->whereIn('table_name',[CaptureRetry::TYPE,\App\Support\Crm\ExternalLeadCapture::TYPE])
            ->latest('id')->paginate(25)->through(fn($row)=>['id'=>$row->id,'status'=>$row->status,'type'=>$row->table_name,
                'details'=>\Illuminate\Support\Arr::only($row->new_values,['connector','kind','source','event','event_id','attempts','error','outcome','lead_id','review_id','metadata']),
                'created_at'=>$row->created_at->toDateTimeString()]);
        return response()->json(['enabled'=>config('crm_capture.enabled')===true,'connectors'=>$connectors,'events'=>$events,
            'employees'=>User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')->get(['id','name']),
            'areas'=>\App\Models\Area::where('is_active',1)->get(['id','name']),
            'businesses'=>array_filter(app(LeadCatalog::class)->all()['business_type'],fn($b)=>$b['active'])])->header('Cache-Control','no-store');
    }

    public function save(Request $r)
    {
        app(CaptureSettings::class)->save($r->user(),$this->project($r),$r->all());
        return response()->json(['success'=>true,'message'=>'Connector settings saved.']);
    }

    public function discover(Request $r)
    {
        $project=$this->project($r);
        $v=$r->validate(['key'=>'required|string','resource'=>'required|in:pages,instagram,accounts,campaigns,forms,fields',
            'page_id'=>'nullable|regex:/^[0-9]{1,32}$/D','form_id'=>'nullable|regex:/^[0-9]{1,32}$/D','ad_account_id'=>'nullable|regex:/^(act_)?[0-9]{1,32}$/D']);
        $c=CaptureSettings::all()[$v['key']]??null;
        abort_unless($c && (int)$c['project_id']===$project && $c['kind']==='meta',404);
        $c=array_replace($c,array_filter(\Illuminate\Support\Arr::only($v,['page_id','form_id','ad_account_id'])));
        return response()->json(['items'=>app(CaptureSettings::class)->discover($c,$v['resource'])])->header('Cache-Control','no-store');
    }

    public function preview(Request $r)
    {
        $project=$this->project($r);
        $v=$r->validate(['key'=>'required|string','fields'=>'required|array|max:50','fields.*'=>'nullable|string|max:1000']);
        $c=CaptureSettings::all()[$v['key']]??null;
        abort_unless($c&&(int)$c['project_id']===$project,404);
        $mapped=[];
        foreach($c['mapping'] as $dest=>$source){
            if(in_array($dest,CaptureSettings::FIELDS,true)&&is_string($source))$mapped[$dest]=$v['fields'][$source]??null;
        }
        return response()->json(['mapped'=>$mapped,'missing'=>array_values(array_filter(['first_name','last_name','phone_number'],fn($k)=>empty($mapped[$k]))),
            'message'=>'Mapping preview only; no lead, receipt, provider request or notification created.'])->header('Cache-Control','no-store');
    }

    public function retry(Request $r,int $id)
    {
        $project=$this->project($r);
        $ok=app(CaptureRetry::class)->attempt($id,$project);
        return response()->json(['success'=>$ok,'message'=>$ok?'Capture processed.':'Capture still pending. Check connector settings.'],$ok?200:422);
    }
}
