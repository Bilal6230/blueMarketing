<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Crm\ExternalLeadCapture;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Validation\ValidationException;

final class CrmCaptureController extends Controller
{
    public function verify(Request $r)
    {
        abort_unless(config('crm_capture.enabled')===true,404);
        $q=$r->query();$token=config('crm_capture.meta_verify_token');
        abort_unless(is_string($token)&&strlen($token)>=16
            && ($q['hub_mode']??$q['hub.mode']??null)==='subscribe'
            && is_string($given=$q['hub_verify_token']??$q['hub.verify_token']??null)
            && hash_equals($token,$given),403);
        $challenge=$q['hub_challenge']??$q['hub.challenge']??null;
        abort_unless(is_string($challenge)&&preg_match('/^[0-9]{1,128}$/D',$challenge),400);
        return response($challenge)->header('Content-Type','text/plain')->header('Cache-Control','no-store');
    }

    public function website(Request $r,string $connector,ExternalLeadCapture $capture)
    {
        $c=ExternalLeadCapture::connector($connector,'website');$body=$r->getContent();
        abort_if(strlen($body)>65536,413);
        $timestamp=$r->header('X-CRM-Timestamp');
        abort_unless(is_string($timestamp)&&preg_match('/^[0-9]{10}$/D',$timestamp)
            && abs(time()-(int)$timestamp)<=300
            && ExternalLeadCapture::signed($timestamp.'.'.$body,$r->header('X-CRM-Signature'),$c['secret']??null),403);
        try{
            $payload=json_decode($body,true,16,JSON_THROW_ON_ERROR);
            $v=validator($payload,['event_id'=>'required|uuid','fields'=>'required|array|max:50','fields.*'=>'nullable|string|max:1000'])->validate();
            $capture->capture($c+['connector_key'=>$connector],$v['event_id'],$v['fields'],[]);
            return response()->json(['accepted'=>true],202);
        }catch(\JsonException|ValidationException){ExternalLeadCapture::failed('website');return response()->json(['message'=>'Invalid capture payload.'],422);}
        catch(HttpExceptionInterface $e){ExternalLeadCapture::failed('website');return response()->json(['message'=>'Capture unavailable.'],$e->getStatusCode());}
        catch(\Throwable){ExternalLeadCapture::failed('website');return response()->json(['message'=>'Capture unavailable.'],503);}
    }

    public function meta(Request $r,ExternalLeadCapture $capture)
    {
        abort_unless(config('crm_capture.enabled')===true,404);
        $body=$r->getContent();abort_if(strlen($body)>262144,413);
        abort_unless(ExternalLeadCapture::signed($body,$r->header('X-Hub-Signature-256'),config('crm_capture.meta_app_secret')),403);
        try{
            $payload=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            abort_unless(($payload['object']??null)==='page'&&is_array($payload['entry']??null),400);
            $events=0;
            foreach($payload['entry'] as $entry){
                foreach($entry['changes']??[] as $change){
                    if(($change['field']??null)!=='leadgen')continue;
                    abort_if(++$events>25,400);
                    $v=$change['value']??[];$id=(string)($v['leadgen_id']??'');
                    $page=(string)($v['page_id']??'');$form=(string)($v['form_id']??'');
                    abort_unless(preg_match('/^[0-9]{1,32}$/D',$id)&&$page===(string)($entry['id']??''),400);
                    $matches=array_filter(config('crm_capture.connectors',[]),fn($c)=>is_array($c)&&($c['enabled']??false)===true
                        && ($c['kind']??null)==='meta'&&(string)($c['page_id']??'')===$page&&(string)($c['form_id']??'')===$form);
                    if(!$matches)continue;
                    abort_unless(count($matches)===1,503);
                    $c=reset($matches);
                    [$fields,$metadata]=$capture->metaFields($c,$id);
                    $capture->capture($c,$id,$fields,$metadata+['page_id'=>$page]);
                }
            }
            return response('',200);
        }catch(\JsonException){return response('',400);}
        catch(\Throwable){ExternalLeadCapture::failed('meta');return response('',503);}
    }
}
