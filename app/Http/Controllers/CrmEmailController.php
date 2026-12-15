<?php
namespace App\Http\Controllers;

use App\Services\Communication\CrmEmail;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Http\Request;

final class CrmEmailController extends Controller
{
    private function project(Request $r): int
    {
        $p=(int)getSelectedTown();
        abort_unless(LeadApprovalNotifications::projectAccess($r->user(),$p)&&$r->user()->can('read lead'),403);
        return $p;
    }

    public function receive(Request $r,CrmEmail $service)
    {
        abort_unless(CrmEmail::enabled(),404);
        $raw=$r->getContent();abort_if(strlen($raw)>1600000,413);
        $secret=config('crm_email.inbound_secret');$signature=$r->header('X-CRM-Signature');
        abort_unless(is_string($secret)&&strlen($secret)>=32&&is_string($signature)
            &&hash_equals('sha256='.hash_hmac('sha256',$raw,$secret),$signature),403);
        try{
            $data=validator(json_decode($raw,true,32,JSON_THROW_ON_ERROR),[
                'message_id'=>'required|string|max:191','in_reply_to'=>'nullable|string|max:191',
                'from'=>'required|email:rfc|max:254','to'=>'required|email:rfc|max:254',
                'subject'=>'required|string|max:200','body'=>'required|string|max:16000',
                'attachments'=>'nullable|array|max:3','attachments.*.content'=>'required|string|max:699052',
            ])->validate();
            $service->inbound($data);
        }catch(\JsonException|\TypeError){return response('',400);}
        catch(\Illuminate\Validation\ValidationException){return response('',422);}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){return response('',$e->getStatusCode());}
        catch(\Throwable){return response('',503);}
        return response('',200)->header('Cache-Control','no-store');
    }

    public function history(Request $r,int $lead,CrmEmail $service)
    {
        $v=$r->validate(['page'=>'nullable|integer|min:1|max:100000']);
        return response()->json($service->history($r->user(),$this->project($r),$lead,(int)($v['page']??1)))->header('Cache-Control','private, no-store');
    }
    public function prepare(Request $r,int $lead,CrmEmail $service)
    {
        $v=$r->validate(['key'=>'required|uuid','subject'=>'required|string|max:200','template'=>'required|in:custom,follow_up',
            'body'=>'required_if:template,custom|nullable|string|max:16000','reply_to'=>'nullable|integer|min:1',
            'attachments'=>'nullable|array|max:3','attachments.*'=>'file|mimes:pdf,jpg,jpeg,png|max:512']);
        $v['attachments']=array_map(fn($file)=>['content'=>base64_encode($file->get())],$r->file('attachments',[]));
        return response()->json(['id'=>$service->prepare($r->user(),$this->project($r),$lead,$v)])->header('Cache-Control','private, no-store');
    }
    public function send(Request $r,int $message,CrmEmail $service)
    {
        $data=$r->validate(['transport'=>'required|in:array,smtp']);
        $service->send($r->user(),$this->project($r),$message,$data['transport']);
        return response()->json(['success'=>true]);
    }
    public function download(Request $r,int $message,int $index,CrmEmail $service)
    {
        return $service->download($r->user(),$this->project($r),$message,$index);
    }
    public function review(Request $r,CrmEmail $service)
    {
        return response()->json($service->review($r->user(),$this->project($r)))->header('Cache-Control','private, no-store');
    }
}
