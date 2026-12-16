<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Crm\IntegrationContract;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class CrmIntegrationController extends Controller
{
    private function scope(Request $r,int $project,string $adapter): void
    {
        $actor=$r->user();$token=$actor->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken
            && in_array('crm:integration:'.$project.':'.$adapter,$token->abilities??[],true),403);
        IntegrationContract::authorize($actor,$project);
    }

    private function result(array $data,int $status=200)
    {
        return response()->json($data,$status)->header('Cache-Control','private, no-store');
    }

    public function map(Request $r,int $project,string $adapter,IntegrationContract $service)
    {
        $this->scope($r,$project,$adapter);
        return $this->result($service->map($r->user(),$project,$adapter,$r->all()));
    }

    public function references(Request $r,int $project,string $adapter,IntegrationContract $service)
    {
        $this->scope($r,$project,$adapter);
        $d=$r->validate(['external_customer'=>'required|string|max:100|regex:/^[A-Za-z0-9_.:-]+$/D','kind'=>'required|in:lead,ticket,activity,sale,recovery','after'=>'nullable|integer|min:0']);
        return $this->result($service->references($r->user(),$project,$adapter,$d['external_customer'],$d['kind'],(int)($d['after']??0)));
    }

    public function webhook(Request $r,int $project,string $adapter,IntegrationContract $service)
    {
        $this->scope($r,$project,$adapter);
        abort_if(strlen($r->getContent())>16384,413);
        $v=$service->event($r->user(),$project,$adapter,$r->all());
        return $this->result($v,$v['state']==='accepted'?200:503);
    }

    public function logs(Request $r,int $project,string $adapter,IntegrationContract $service)
    {
        $this->scope($r,$project,$adapter);
        $d=$r->validate(['after'=>'nullable|integer|min:0']);
        return $this->result($service->logs($r->user(),$project,$adapter,(int)($d['after']??0)));
    }
}
