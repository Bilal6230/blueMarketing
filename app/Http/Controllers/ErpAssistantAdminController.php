<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Assistant\{AssistantKnowledge, AssistantQuota, AssistantSettings, ErpModuleCatalog};
use App\Services\Configuration\ServiceIntegrations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

/** Explicit Super Admin administration. No chat text, attachments or keys leave these endpoints. */
final class ErpAssistantAdminController extends Controller
{
    public function __construct(private AssistantSettings $settings, private AssistantQuota $quota,
        private ErpModuleCatalog $modules) {}

    private function project(Request $request, bool $write = false): int
    {
        $actor = $request->user();
        ServiceIntegrations::authorize($actor, $write);
        abort_unless($actor->can('read user') && (!$write || $actor->can('update user')), 403);
        abort_unless(ServiceIntegrations::ready() && Schema::hasTable('ai_chat_sessions')
            && Schema::hasTable('ai_chat_messages'), 503, 'Run the assistant chat history migration.');
        return $this->modules->project($actor);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function usage(Request $request): JsonResponse
    {
        $project = $this->project($request);
        $today = now('Asia/Karachi');
        $data = $request->validate([
            'date' => ['nullable','date_format:Y-m-d','before_or_equal:'.$today->format('Y-m-d'),
                'after_or_equal:'.$today->copy()->subDays(365)->format('Y-m-d')],
            'page' => ['nullable','integer','between:1,10000'],
            'per_page' => ['nullable','integer','in:10,25,50'],
        ]);
        $date = $data['date'] ?? $today->format('Y-m-d');
        $page = (int)($data['page'] ?? 1);
        $perPage = (int)($data['per_page'] ?? 25);
        // Installation-wide totals are aggregate-only. Per-user actuals are scoped
        // to the selected project; remaining account allowance is shared globally.
        $row = $this->settings->row();
        $values = $this->settings->values($row);
        $global = $this->quota->summary($values, null, $date)['global'];
        $users = $this->quota->byUser($values, $date, $page, $perPage, $project);
        $userRows = [];
        foreach ($users['data'] as $user) {
            $limit = $this->safeBudget($user['limits'] ?? []);
            $remaining = $this->safeBudget($user['remaining'] ?? []);
            foreach ($remaining as $unit=>$amount) {
                $shared = $global['remaining'][$unit] ?? null;
                if ($shared !== null) $remaining[$unit] = $amount === null ? $shared : min($amount,$shared);
                if (($global['limits'][$unit] ?? null) !== null) $limit[$unit] = $limit[$unit] === null ? $global['limits'][$unit] : min($limit[$unit],$global['limits'][$unit]);
            }
            $userRows[] = [
                'user_id'=>(int)$user['user_id'], 'name'=>(string)$user['name'], 'status_id'=>(int)$user['status_id'],
                'usage'=>$this->safeMetrics($user['project_used'] ?? [], $user['project_actual'] ?? []),
                'limits'=>$this->safeBudget($user['limits'] ?? []),
                'effective_limits'=>$limit,
                'remaining'=>$remaining,
                'override'=>array_intersect_key($user['override'] ?? [],array_flip(['daily_limit','daily_token_limit','daily_audio_seconds_limit'])),
            ];
        }
        return $this->json([
            'project_id' => $project,
            'date' => $date,
            'revision' => (int)($row?->revision ?? 0),
            'global' => ['usage'=>$this->safeMetrics($global['used'] ?? [],$global['actual'] ?? []),
                'limits'=>$this->safeBudget($global['limits'] ?? []),'remaining'=>$this->safeBudget($global['remaining'] ?? [])],
            'users' => ['data'=>$userRows,'pagination'=>['page'=>(int)$users['current_page'],
                'per_page'=>(int)$users['per_page'],'last_page'=>(int)$users['last_page'],'total'=>(int)$users['total']]],
        ]);
    }

    private function safeBudget(array $values): array
    {
        return array_map(fn($value)=>is_numeric($value)?$value+0:null,
            array_replace(['requests'=>null,'tokens'=>null,'audio_seconds'=>null],
                array_intersect_key($values,array_flip(['requests','tokens','audio_seconds']))));
    }

    private function safeMetrics(array $used, array $actual): array
    {
        $allowed = array_fill_keys(['input_tokens','output_tokens','cached_tokens','audio_seconds',
            'successful_requests','failed_requests','pending_requests','unknown_calls','estimated_cost'],null);
        return ['used'=>$this->safeBudget($used),'actual'=>array_map(fn($value)=>is_numeric($value)?$value+0:null,
            array_replace($allowed,array_intersect_key($actual,$allowed)))];
    }

    public function saveUserLimits(Request $request): JsonResponse
    {
        $project = $this->project($request, true);
        $data = $request->validate([
            'user_id'=>['required','integer','min:1'],
            'project_id'=>['required','integer','in:'.$project],
            'revision'=>['required','integer','min:0'],
            'daily_limit'=>['present','nullable','integer','between:0,10000'],
            'daily_token_limit'=>['present','nullable','integer','between:0,1000000000'],
            'daily_audio_seconds_limit'=>['present','nullable','integer','between:0,8640000'],
        ]);
        $target = User::query()->where('project_id',$project)->whereNull('deleted_at')->whereKey($data['user_id'])->firstOrFail();
        $result = $this->settings->saveUserLimits($request->user(), (int)$target->id,
            array_intersect_key($data, array_flip(['daily_limit','daily_token_limit','daily_audio_seconds_limit'])), (int)$data['revision']);
        return $this->json(['success'=>true,'revision'=>(int)$result['revision'],
            'message'=>'Individual usage limits saved.']);
    }

    public function audit(Request $request): JsonResponse
    {
        $project = $this->project($request);
        $data = $request->validate(['page'=>['nullable','integer','between:1,10000'],
            'per_page'=>['nullable','integer','in:10,25,50']]);
        // No raw chat content, titles, documents, arbitrary metadata, keys or
        // full user objects. Latest action is a safe server-side identifier.
        $query = DB::table('ai_chat_sessions as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.project_id',$project)->where('u.project_id',$project)->whereNull('u.deleted_at')
            ->orderByDesc('s.last_message_at')->orderByDesc('s.id');
        $latestAction=DB::table('ai_chat_messages as a')->select('a.action')
            ->whereColumn('a.session_id','s.id')->whereColumn('a.user_id','s.user_id')->whereColumn('a.project_id','s.project_id')
            ->where('a.type','action')->whereNotNull('a.action')->orderByDesc('a.id')->limit(1);
        $query->addSelect(['s.id','u.name as user_name','s.status','s.created_at','s.last_message_at'])->selectSub($latestAction,'last_action');
        $page = $query->paginate((int)($data['per_page'] ?? 25),['*'],'page',(int)($data['page'] ?? 1));
        $sessions = $page->getCollection();
        $counts = DB::table('ai_chat_messages')->where('project_id',$project)
            ->whereIn('session_id',$sessions->pluck('id'))
            ->whereExists(fn($q)=>$q->selectRaw('1')->from('ai_chat_sessions as m_scope')
                ->whereColumn('m_scope.id','ai_chat_messages.session_id')
                ->whereColumn('m_scope.project_id','ai_chat_messages.project_id')
                ->whereColumn('m_scope.user_id','ai_chat_messages.user_id'))
            ->whereIn('type',['user','assistant','action','provider_call','file'])
            ->groupBy('session_id','type','status')
            ->selectRaw('session_id,type,status,count(*) as count,
                SUM(CASE WHEN type = ? AND feedback = ? THEN 1 ELSE 0 END) as likes,
                SUM(CASE WHEN type = ? AND feedback = ? THEN 1 ELSE 0 END) as dislikes',
                ['assistant','like','assistant','dislike'])->get()->groupBy('session_id');
        $rows = $sessions->map(function ($session) use ($counts) {
            $summary = ['user'=>0,'assistant'=>0,'action'=>0,'provider_call'=>0,'file'=>0];
            $outcomes = array_fill_keys(['success','failed','pending','cancelled','prepared','reported_success','reported_failed','reported_unknown','native_http_success','native_http_failed'],0);
            $feedback = ['likes'=>0,'dislikes'=>0];
            foreach ($counts->get($session->id,[]) as $record) {
                $feedback['likes'] += (int)$record->likes;
                $feedback['dislikes'] += (int)$record->dislikes;
                $summary[$record->type] += (int)$record->count;
                if ($record->type==='action' && array_key_exists($record->status,$outcomes)) $outcomes[$record->status] += (int)$record->count;
            }
            return ['user_name'=>$session->user_name,'status'=>in_array($session->status,['active','archived'],true)?$session->status:'unknown',
                'created_at'=>$session->created_at,'last_message_at'=>$session->last_message_at,
                'counts'=>$summary,'action_outcomes'=>$outcomes,'feedback'=>$feedback,
                'last_action'=>is_string($session->last_action)&&preg_match('/^[a-zA-Z0-9_.-]{1,150}$/D',$session->last_action)&&!AssistantKnowledge::containsCredential($session->last_action)?$session->last_action:null];
        });
        return $this->json(['project_id'=>$project,'data'=>$rows->values()->all(),
            'pagination'=>['page'=>$page->currentPage(),'per_page'=>$page->perPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
}
