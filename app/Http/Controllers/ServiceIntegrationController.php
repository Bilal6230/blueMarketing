<?php
namespace App\Http\Controllers;

use App\Services\Configuration\ServiceIntegrations;
use App\Services\Assistant\AssistantSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ServiceIntegrationController extends Controller
{
    public function index(Request $request,ServiceIntegrations $service)
    {
        ServiceIntegrations::authorize($request->user());
        return $this->safe(function()use($service){
            $services=$service->summary();
            try {
                $assistant=app(AssistantSettings::class)->publicValues();
                $assistant=array_intersect_key($assistant,array_flip(['name','mode','enabled','provider','model','has_key','revision']));
            } catch (\Throwable) {
                // Robin is a separate profile. An unreadable profile must not
                // prevent the user from configuring Pusher or other services.
                $assistant=['unavailable'=>true];
            }
            return ['services'=>$services,'assistant'=>$assistant];
        });
    }

    public function save(Request $request,string $key,ServiceIntegrations $service)
    {
        ServiceIntegrations::authorize($request->user(),true);
        return $this->safe(function()use($request,$key,$service){
            $data=$request->validate(['revision'=>'required|integer|min:0','values'=>'required|array']);
            $service->save($request->user(),$key,(int)$data['revision'],$data['values']);
            return ['success'=>true,'message'=>'Configuration saved.'];
        });
    }

    public function test(Request $request,string $key,ServiceIntegrations $service)
    {
        ServiceIntegrations::authorize($request->user(),true);
        return $this->safe(function()use($request,$key,$service){
            $data=$request->validate(['revision'=>'required|integer|min:1']);
            return ['success'=>true,'message'=>$service->test($request->user(),$key,(int)$data['revision'])];
        });
    }

    private function safe(callable $fn)
    {
        // No redirect with old inputs; no raw exceptions, config or credential values in responses.
        try{$body=$fn();$status=200;}
        catch(ValidationException $e){$body=['message'=>'Check the submitted configuration.','errors'=>$e->errors()];$status=422;}
        catch(HttpExceptionInterface $e){$body=['message'=>$e->getMessage()?:'Operation unavailable.'];$status=$e->getStatusCode();}
        catch(\Throwable){$body=['message'=>'Service configuration unavailable.'];$status=503;}
        return response()->json($body,$status)->header('Cache-Control','private, no-store');
    }
}
