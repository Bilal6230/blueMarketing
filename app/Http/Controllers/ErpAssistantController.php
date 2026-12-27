<?php

namespace App\Http\Controllers;

use App\Services\Assistant\{AssistantProvider,AssistantSettings,TaskAssistant,SubmissionLanguage,ErpModuleCatalog,ErpModuleActionRegistry,ErpReportCatalog,ErpDirectoryQueryCatalog,ErpConversationContext,AssistantDocuments,AssistantChatHistory,AssistantKnowledge};
use App\Services\Configuration\ServiceIntegrations;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ErpAssistantController extends Controller
{
    public function __construct(private AssistantSettings $settings,private TaskAssistant $tasks,private AssistantProvider $provider,private ErpModuleCatalog $modules,private ErpModuleActionRegistry $actions,private ErpReportCatalog $reports,private ErpDirectoryQueryCatalog $queries,private ErpConversationContext $context,private AssistantDocuments $documents,private AssistantChatHistory $history) {}

    public function configuration(Request $request)
    {
        ServiceIntegrations::authorize($request->user());
        return $this->json($this->settings->publicValues());
    }

    public function save(Request $request)
    {
        try {
            $this->settings->save($request->user(),$request->all());
            return $this->json(['success'=>true,'message'=>'Assistant settings saved.']);
        } catch (ValidationException $e) {
            return $this->json(['message'=>'Check the assistant settings.','errors'=>$e->errors()],422);
        }
    }

    public function status(Request $request)
    {
        $v=$this->access($request);
        if (!$v) return $this->json(['enabled'=>false]);
        $project=$this->modules->project($request->user());
        $chat=$this->history->current($request,$project,false);
        $plan=null;
        $token=$request->query('handoff');
        if (is_string($token) && Str::isUuid($token)) {
            $saved=$request->session()->pull('erp.assistant.handoff.'.$token);
            if (is_array($saved)&&($saved['actor']??0)===(int)$request->user()->id
                &&($saved['project']??0)===$project&&($saved['expires']??0)>=time()) {
                // Re-resolve the draft against current permissions and identities after navigation.
                $plan=$this->plan($request->user(),$project,$saved['draft']);
            }
        }
        $limits=$v['user_limits'][(string)$request->user()->id]??[];
        $audioLimit=($v['daily_audio_seconds_limit']??null)!==null||($limits['daily_audio_seconds_limit']??$v['default_user_daily_audio_seconds_limit']??null)!==null;
        $tokenLimit=($v['daily_token_limit']??null)!==null||($limits['daily_token_limit']??$v['default_user_daily_token_limit']??null)!==null;
        $measurableAudio=$v['mode']==='live'&&in_array($v['speech'],['groq','openai'],true)&&($audioLimit||($v['speech']==='openai'&&$tokenLimit));
        return $this->json(['history_enabled'=>AssistantChatHistory::ready(),'chat'=>$this->history->describe($chat),'retain_raw_audio'=>($v['retain_raw_audio']??false)===true,'measurable_audio_required'=>$measurableAudio,'enabled'=>true,'name'=>$v['name'],'mode'=>$v['mode'],
            'speech'=>$v['mode']==='mock'?'browser':$v['speech'],'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v),
            'project'=>$project,'plan'=>$plan,'task_access'=>$request->user()->can('read employee task'),
            'documents'=>$this->documents->list($request,$project)]);
    }

    public function uploadDocument(Request $request)
    {
        $v=$this->access($request);abort_unless($v,403,'Assistant is disabled or your access is inactive.');
        $project=$this->modules->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],
            'document'=>['required','file','max:10240']]);
        $chat=$this->history->current($request,$project,true);
        $permission=$chat?$this->history->fingerprint($request,$project):null;
        $document=$this->documents->upload($request,$project,$data['document']);
        if (($this->access($request)['_access_stamp']??null)!==$v['_access_stamp']||($permission!==null&&$permission!==$this->history->fingerprint($request,$project,true))) {
            $this->documents->remove($request,$project,$document['id']);
            abort(403,'Assistant is disabled or settings changed. Reopen the assistant.');
        }
        return $this->json(['document'=>$document,'documents'=>$this->documents->list($request,$project),
            'message'=>'Document text extracted. Choose a part and type instructions. No business record was changed.','chat'=>$this->history->describe($chat)]);
    }

    public function previewDocument(Request $request)
    {
        abort_unless($this->access($request),403,'Assistant is disabled or your access is inactive.');
        $project=$this->modules->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],'id'=>['required','uuid'],'part'=>['required','integer','min:1','max:30']]);
        $this->history->current($request,$project,false);
        return $this->json($this->documents->preview($request,$project,$data['id'],(int)$data['part']));
    }

    public function removeDocument(Request $request)
    {
        abort_unless($this->access($request),403,'Assistant is disabled or your access is inactive.');
        $project=$this->modules->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],'id'=>['required','uuid']]);
        $this->history->current($request,$project,false);
        return $this->json(['documents'=>$this->documents->remove($request,$project,$data['id'])]);
    }

    public function command(Request $request)
    {
        $v=$this->access($request);abort_unless($v,403,'Assistant is disabled or your access is inactive.');
        $project=$this->modules->project($request->user());
        $data=$request->validate(['message'=>['required','string','max:2000'],'project'=>['required','integer','in:'.$project],'review_draft'=>['nullable','uuid'],'page_context'=>['nullable','string','max:2048'],'voice_active'=>['nullable','boolean'],'conversation_language'=>['nullable','in:en,ur'],
            'document_refs'=>['nullable','array','max:3'],
            'document_refs.*'=>['required','array:id,part'],
            'document_refs.*.id'=>['required','uuid','distinct'],
            'document_refs.*.part'=>['required','integer','min:1','max:30'],
            'preserve_documents'=>['nullable','boolean'],'chat_session_id'=>['nullable','uuid']]);
        $message=trim($data['message']);
        AssistantChatHistory::rejectCredentials($message,$v['api_key']??null);
        $chat=$this->history->current($request,$project,true);
        $attached=$this->documents->context($request,$project,$data['document_refs']??[]);
        if(class_exists(AssistantKnowledge::class))app(AssistantKnowledge::class)->secretGuard($message,['attached_documents'=>$attached],$v['api_key']??null);
        $this->history->begin($request,$project,$message,(bool)($data['voice_active']??false),$data['conversation_language']??null);
        try{
            if($draft=$this->history->restoreReadOnly($request,$project,$chat)){
                try{$this->plan($request->user(),$project,$draft);$request->session()->put('erp.assistant.draft',['actor'=>(int)$request->user()->id,'project'=>$project,'expires'=>time()+900,'draft'=>$draft]);}
                catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|ValidationException){$chat->forceFill(['workflow_state'=>null])->save();}
            }
            $response=$this->executeCommand($request,$v,$project,$data,$attached);
            $body=$response->getData(true);
            if(class_exists(AssistantKnowledge::class))app(AssistantKnowledge::class)->assertSafeProviderResult($body,$v['api_key']??null);
            return $this->json($this->history->finish($request,$project,$body));
        }catch(\Throwable $e){$this->history->error($request,$project,$e);throw $e;}
    }

    private function executeCommand(Request $request,array $v,int $project,array $data,array $attached)
    {
        $key='erp.assistant.draft';
        $saved=$request->session()->get($key,[]);
        $previous=($saved['actor']??0)===(int)$request->user()->id&&($saved['project']??0)===$project
            &&($saved['expires']??0)>=time()?($saved['draft']??[]):[];
        $message=trim($data['message']);
        if (preg_match('/^(reset|cancel|start over|clear chat)$/iD',$message)) {
            $request->session()->forget(['erp.assistant.draft','erp.assistant.handoff','erp.assistant.clarification']);
            if (!($data['preserve_documents']??false)) $this->documents->clear($request,$project);
            return $this->json(['message'=>'Draft cleared. No form was submitted.','reset'=>true,'documents'=>$this->documents->list($request,$project),'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        // Only user-selected, scope-bound document sections may enter AI context.
        // Upload and preview do not send data to the provider or execute ERP actions.
        $hasDocuments=$attached!==[];
        $clarification=$this->context->savedClarification($request,$request->user(),$project);
        $reviewed=!$hasDocuments&&!$clarification&&isset($data['review_draft'],$previous['id'])&&$data['review_draft']===$previous['id'];
        $voiceActive=(bool)($data['voice_active']??false);
        $isForm=in_array($previous['intent']??null,['create_task','create_schedule','edit_task','edit_schedule','status_task','timer_task','module_form'],true);
        $decision=($hasDocuments||$clarification)?null:SubmissionLanguage::direct($message,$v['name'],$reviewed);
        $pending=$this->tasks->pendingFields($previous);
        if (($previous['intent']??null)==='module_report') {
            $pending=$previous['pending']??$this->reports->pendingFields($previous['fields']??[],$previous['action']);
        }
        if (($previous['intent']??null)==='module_query') {
            $pending=$previous['pending']??$this->queries->pendingFields($previous['action'],$previous['fields']??[]);
        }
        if (($previous['intent']??null)==='module_form') {
            $pending=$this->actions->pendingFields($previous['action'],$previous['fields']??[]);
        }
        // Deterministic, authorized page/form choices avoid spending API quota
        // when the user clearly requests one of the real catalog entries.
        // Keep the existing task-specific intents and scoped filters intact.
        // A short answer to a missing report/filter/clarification belongs to
        // the active conversation, not a coincidentally named sidebar alias.
        $hasPendingContext=$clarification||($pending&&($isForm||in_array($previous['intent']??null,['module_report','module_query'],true)));
        // Explicit whole new navigation/form requests supersede stale report
        // questions. Short values (e.g. Cash in Hand) still go to the
        // context-aware interpreter rather than being treated as navigation.
        $action=$this->actions->matchDirect($message,(bool)$hasPendingContext);
        $module=$this->modules->matchDirect($message,!$hasPendingContext&&!$isForm&&!in_array($previous['intent']??null,['module_query','module_report'],true));
        $taskList=match($module){
            'employee-tasks.index'=>'list_tasks',
            'employee-task-recurrences.index'=>'list_schedules',
            default=>null,
        };
        $directModule=$taskList?['intent'=>$taskList,'fields'=>[]]:
            ($module==='crm.lead.index'?['intent'=>'module_query','action'=>'query-leads','fields'=>['scope'=>'all']]:
                ($module?['intent'=>'navigate_module','module'=>$module,'fields'=>[]]:null));
        $directTask=!$clarification&&!$isForm
            &&$this->tasks->directTaskStart($message,$v['name'])?['intent'=>'create_choice','fields'=>[]]:null;
        $providerContext=['current_module'=>$this->context->currentModule($request->user(),$project,$data['page_context']??null),
            'clarification'=>$clarification,'voice_active'=>$voiceActive,'language_hint'=>$data['conversation_language']??'en','recent_history'=>$this->history->memory($request,$project)];
        if ($hasDocuments) $providerContext['attached_documents']=$attached;
        $interpret=fn()=>$this->provider->interpret($v,$message,array_intersect_key($previous,array_flip(['intent','fields','action','module'])),$reviewed,$pending,$this->modules->semanticLabels(),
            ($this->actions->modelLabels()+$this->reports->modelLabels()+$this->queries->modelLabels()),$providerContext);
        $answer=$hasDocuments?$interpret():($decision?['intent'=>$decision,'fields'=>[]]:
            ($action?['intent'=>'module_form','action'=>$action,'fields'=>[]]:
                ($directModule??$directTask??
                    (!$clarification&&$request->user()->can('read employee task')?$this->tasks->pendingEmployeeAnswer($project,$previous,$message):null)??
                    $interpret())));
        // When the general model returns no action in the active form, ask a
        // focused semantic classifier once; ordinary clear save requests do not
        // need either provider call. The original user text remains authoritative.
        if (!$hasDocuments && !$clarification && $isForm && !SubmissionLanguage::blocksApproval($message)
            && (($answer['intent']??null)==='unsupported'||(in_array($answer['intent']??null,['continue','continue_module'],true)&&empty($answer['fields'])))) {
            $decision=$this->provider->classifySubmission($v,$message,$reviewed);
            if ($decision) $answer=['intent'=>$decision,'fields'=>[]];
        }
        abort_unless(($this->access($request)['_access_stamp']??null)===$v['_access_stamp'],403,'Assistant is disabled or settings changed. Please reopen '.$this->settings->displayName().'.');
        $this->history->assertCurrentPermissions($request,$project);
        $replyLanguage=in_array($answer['response_language']??null,['en','ur'],true)?$answer['response_language']:null;
        if ($hasDocuments && in_array($answer['intent']??null,
            ['submit_current','archive_task','toggle_schedule','timer_task','end_voice_session'],true)) {
            // File text is evidence only. It cannot trigger a destructive
            // action, a timer operation or approval even if the provider
            // returns one. Approval must be a separate user utterance.
            return $this->json(['message'=>'Document data can prepare a reviewed ERP form. Send a separate command after reviewing it; no action was submitted.',
                'cancel_review'=>true,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        if ($hasDocuments&&($answer['intent']??null)==='navigate_module'&&empty($answer['fields'])) {
            $answer=['intent'=>'clarify','question'=>'Which single record or fields should I prepare from the selected document? No file data has been applied.','fields'=>[]];
        }
        if (($answer['intent']??null)==='clarify') {
            $question=$this->context->clarification($answer);
            if (isset($answer['module'])) {
                abort_unless(is_string($answer['module'])&&strlen($answer['module'])<=150,422,'Unknown ERP module.');
                $this->modules->resolve($request->user(),$project,$answer['module']);
            }
            $this->context->rememberClarification($request,$request->user(),$project,$question,$message,$clarification);
            $request->session()->forget('erp.assistant.handoff');
            return $this->json(['message'=>$question,'language'=>$replyLanguage,'cancel_review'=>true,'needs_document_context'=>$hasDocuments,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        if (($answer['intent']??null)==='end_voice_session') {
            abort_unless($voiceActive&&is_array($answer['fields']??null)&&$answer['fields']===[],422,'Please clarify your command.');
            $request->session()->forget(['erp.assistant.clarification','erp.assistant.handoff']);
            return $this->json(['end_voice'=>true,'language'=>$replyLanguage,'cancel_review'=>true,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        if (($answer['intent']??null)==='cancel_submission') {
            $request->session()->forget('erp.assistant.clarification');
            return $this->json(['message'=>'Submission cancelled. No record was saved.','cancel_review'=>true,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        if (($answer['intent']??null)==='submit_current') {
            // The AI is only classifying the actual user's reply. Never let a model
            // submit modified fields, a different target, or a negative/question.
            if (!is_array($answer['fields']??null)||$answer['fields']!==[]
                ||SubmissionLanguage::blocksApproval($message)) {
                return $this->json(['message'=>'No submission made. Please review the current form or tell me what to change.','cancel_review'=>true,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
            }
            // An answer to a clarification can never itself approve a stale form.
            if ($clarification) return $this->json(['message'=>'Please answer the current question or reset '.$v['name'].' before reviewing a form again.','cancel_review'=>true,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
            if (!$previous) return $this->json(['message'=>'Open and review a form first. Nothing submitted.','remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
            $plan=$this->plan($request->user(),$project,$previous);
            if (!in_array($plan['operation'],['create_task','create_schedule','edit_task','edit_schedule','status_task','timer_task','module_form'],true)) {
                return $this->json(['message'=>($plan['missing']??[])?$plan['message']:'Use the existing Review & Apply control for this action. Nothing submitted.','remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
            }
            if ($plan['prepare_only']??false) return $this->json(['message'=>'This editor requires the existing ERP controls and manual confirmation. '.$v['name'].' cannot submit this particular action. No changes submitted.','cancel_review'=>true,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
            // The browser holds the exact visible form snapshot; the normal
            // authorized ERP route still validates and performs the only write.
            return $this->json(['message'=>$reviewed?'Applying your approval to the reviewed form.':'',
                $reviewed?'submit_draft_id':'review_draft_id'=>$previous['id'],'missing'=>$plan['missing']??[],'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        if ($isForm&&($answer['intent']??null)==='unsupported') {
            $current=$this->plan($request->user(),$project,$previous);
            return $this->json(['message'=>!empty($current['missing'])?$current['message']:
                'Your current form is still open. Tell me what to change, or whether you want me to submit the reviewed form. Nothing was submitted.',
                'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
        }
        if (($answer['intent']??null)==='unsupported_module_action') {
            $keyModule=$answer['module']??null;
            abort_unless(is_string($keyModule)&&strlen($keyModule)<=150,422,'Unknown ERP module.');
            $destination=$this->modules->resolve($request->user(),$project,$keyModule);
            return $this->json(['message'=>'I can open '.$destination['label'].', but that particular action is not available through '.$v['name'].' yet. Use the existing ERP controls. Nothing was changed.',
                'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v),'outcome'=>'error']);
        }
        $draft=$this->draft($request->user(),$project,$answer,$previous);
        $plan=$this->plan($request->user(),$project,$draft);
        if ($draft['intent']!=='unsupported') {
            if (in_array($draft['intent'],['module_report','module_query'],true)) $draft['pending']=$plan['missing']??[];
            $request->session()->forget(['erp.assistant.clarification','erp.assistant.handoff']);
            $state=['actor'=>(int)$request->user()->id,'project'=>$project,'expires'=>time()+900,'draft'=>$draft];
            $request->session()->put($key,$state);
            if ($plan['navigate']) {
                // Keep only one pending handoff; a new command supersedes it.
                $token=(string)Str::uuid();
                $request->session()->put('erp.assistant.handoff',[$token=>$state]);
                $plan['handoff']=$token;
            }
        }
        return $this->json(['message'=>$plan['message'],'language'=>$replyLanguage,'plan'=>$plan,'needs_document_context'=>$hasDocuments&&($plan['intent']??null)==='create_choice','remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v)]);
    }

    private function draft(User $actor,int $project,array $answer,array $previous): array
    {
        $intent=$answer['intent']??null;
        $legacyQuery=$intent==='navigate_module'&&is_string($answer['module']??null)&&!empty($answer['fields'])
            ?$this->queries->actionForModule($answer['module']):null;
        $queryAction=in_array($intent,['module_query','module_form'],true)&&is_string($answer['action']??null)
            &&$this->queries->accepts($answer['action']);
        $queryContinuation=in_array($intent,['continue','continue_module','continue_query'],true)&&($previous['intent']??null)==='module_query';
        if ($legacyQuery||$queryAction||$queryContinuation) {
            $data=validator($answer,['fields'=>['present','array','max:12']])->validate();
            $key=$queryContinuation?$previous['action']:($legacyQuery??$answer['action']);
            $fields=$data['fields'];
            if ($legacyQuery==='query-vouchers'&&preg_match('/^finance\.daily-vouchers\.index\.(CR|DR|CCR|CDR|BOR|BOP)$/D',$answer['module'],$match)) {
                abort_if(isset($fields['series'])&&$fields['series']!==$match[1],422,'The voucher series is ambiguous.');
                $fields['series']=$match[1];
            }
            if ($legacyQuery && ($report=$this->queries->operationalReport($answer['module']))) {
                abort_if(isset($fields['report'])&&$fields['report']!==$report,422,'The requested report is ambiguous.');
                $fields['report']=$report;
            }
            $prior=$queryContinuation?($previous['fields']??[]):[];
            if ($key==='query-leads') {
                if (isset($fields['name_search'])) unset($prior['name']);
                if (isset($fields['name'])) unset($prior['name_search']);
            }
            $fields=$this->queries->validateFields($key,array_replace($prior,$fields));
            return ['intent'=>'module_query','action'=>$key,'fields'=>$fields,'id'=>$queryContinuation?$previous['id']:(string)Str::uuid()];
        }
        if (in_array($intent,['module_query','continue_query'],true)) abort(422,'Open a supported ERP directory query first.');
        // A filtered report is a distinct read-only operation, not a page
        // navigation or record creation. An older model response with the
        // known report's semantic fields can be safely upgraded.
        $legacyKey=$intent==='navigate_module'&&is_string($answer['module']??null)&&!empty($answer['fields'])?$this->reports->actionForModule($answer['module']):null;
        $legacyReport=$legacyKey!==null;
        $reportAction=in_array($intent,['module_report','module_form'],true)
            && is_string($answer['action']??null)&&$this->reports->accepts($answer['action']);
        $reportContinuation=in_array($intent,['continue','continue_module','continue_report'],true)
            && ($previous['intent']??null)==='module_report';
        if ($legacyReport||$reportAction||$reportContinuation) {
            $data=validator($answer,['fields'=>['present','array','max:5']])->validate();
            $reportKey=$reportContinuation?$previous['action']:($legacyKey??$answer['action']);
            $same=$reportContinuation;
            $fields=$this->reports->merge($same?($previous['fields']??[]):[],$data['fields'],$reportKey);
            // plan() validates the report action and reauthorizes the project
            // before the draft is persisted or a handoff is issued.
            return ['intent'=>'module_report','action'=>$reportKey,
                'fields'=>$fields,'id'=>$same?$previous['id']:(string)Str::uuid()];
        }
        if (in_array($intent,['module_report','continue_report'],true)) abort(422,'Open a supported ERP report first.');
        if ($intent==='navigate_module') {
            $data=validator($answer,['module'=>['required','string','max:150'],'fields'=>['present','array','size:0']])->validate();
            $destination=$this->modules->resolve($actor,$project,$data['module']);
            return ['intent'=>'navigate_module','module'=>$destination['key'],'fields'=>[],'id'=>(string)Str::uuid()];
        }
        if ($intent==='module_form'||$intent==='continue_module'||($intent==='continue'&&($previous['intent']??null)==='module_form')) {
            $continuing=$intent!=='module_form';
            abort_if($continuing&&($previous['intent']??null)!=='module_form',422,'Open a supported ERP form first.');
            $data=validator($answer,['action'=>[$continuing?'nullable':'required','string','max:150'],'fields'=>['present','array','max:50']])->validate();
            $action=$continuing?$previous['action']:$data['action'];
            $same=($previous['intent']??null)==='module_form'&&$previous['action']===$action;
            $fields=array_replace($same?($previous['fields']??[]):[],$data['fields']);
            // Registry's second validation is the only source of allowed fields,
            // exact selector descriptors, destination and mutation permissions.
            $resolved=$this->actions->resolve($actor,$project,$action,$fields);
            return ['intent'=>'module_form','action'=>$action,'fields'=>$resolved['fields'],'id'=>$same?$previous['id']:(string)Str::uuid()];
        }
        if ($intent==='unsupported') return ['intent'=>'unsupported','fields'=>[],'id'=>(string)Str::uuid()];
        $this->tasks->project($actor);
        if (in_array($previous['intent']??null,['navigate_module','module_form','module_report','module_query'],true)) $previous=[];
        return $this->tasks->draft($answer,$previous);
    }

    private function plan(User $actor,int $project,array $draft): array
    {
        if ($draft['intent']==='navigate_module') {
            $destination=$this->modules->resolve($actor,$project,$draft['module']);
            return ['draft_id'=>$draft['id'],'intent'=>'navigate_module','url'=>$destination['url'],'page'=>'module','target'=>null,
                'fields'=>[],'operation'=>null,'ready'=>false,'missing'=>[],'navigate'=>true,'message'=>'Opening '.$destination['label'].'.'];
        }
        if ($draft['intent']==='module_query') {
            return $this->queries->resolve($actor,$project,$draft['action'],$draft['fields'])+['draft_id'=>$draft['id']];
        }
        if ($draft['intent']==='module_report') {
            return $this->reports->resolve($actor,$project,$draft['action'],$draft['fields'])+['draft_id'=>$draft['id']];
        }
        if ($draft['intent']==='module_form') {
            return $this->actions->resolve($actor,$project,$draft['action'],$draft['fields'])+['draft_id'=>$draft['id']];
        }
        if ($draft['intent']==='unsupported') {
            return ['draft_id'=>$draft['id'],'intent'=>'unsupported','page'=>'module','navigate'=>false,'operation'=>null,
                'message'=>'Please tell me which ERP module, report, filter or action you mean, so I can continue. Nothing was changed.'];
        }
        $this->tasks->project($actor);
        return $this->tasks->plan($actor,$project,$draft);
    }

    public function audio(Request $request)
    {
        $v=$this->access($request);abort_unless($v,403,'Assistant is disabled or your access is inactive.');
        $project=$this->modules->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],
            'language'=>['nullable','in:auto,en,ur'],'audio'=>['required','file','max:4096','mimetypes:audio/webm,video/webm,audio/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/mpeg,audio/wav,audio/x-wav']]);
        $chat=$this->history->current($request,$project,true);
        if($chat)$request->attributes->set('assistant_chat_permissions',$this->history->fingerprint($request,$project));
        $text=$this->provider->transcribe($v,$data['audio'],$data['language']??'auto');
        abort_unless(($this->access($request)['_access_stamp']??null)===$v['_access_stamp'],403,'Assistant is disabled or settings changed.');
        $this->history->assertCurrentPermissions($request,$project);
        AssistantChatHistory::rejectCredentials($text,$v['api_key']??null);
        $retained=method_exists($this->documents,'retainAudio')?$this->documents->retainAudio($request,$project,$data['audio']):null;
        return $this->json(['text'=>$text,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v),'chat'=>$this->history->describe($chat),'audio_attachment'=>$retained]);
    }

    public function normalize(Request $request)
    {
        $v=$this->access($request);abort_unless($v,403,'Assistant is disabled or your access is inactive.');
        $project=$this->modules->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],'text'=>['required','string','max:2000']]);
        abort_unless($v['mode']==='mock'||$v['speech']==='browser',422,'Use the selected voice provider.');
        AssistantChatHistory::rejectCredentials($data['text'],$v['api_key']??null);
        $chat=$this->history->current($request,$project,true);
        if($chat)$request->attributes->set('assistant_chat_permissions',$this->history->fingerprint($request,$project));
        $text=$this->provider->normalizeTranscript($v,$data['text']);
        abort_unless(($this->access($request)['_access_stamp']??null)===$v['_access_stamp'],403,'Assistant is disabled or settings changed.');
        $this->history->assertCurrentPermissions($request,$project);
        AssistantChatHistory::rejectCredentials($text,$v['api_key']??null);
        return $this->json(['text'=>$text,'remaining'=>$this->settings->remaining($v),'provider_limits'=>$this->provider->limits($v),'chat'=>$this->history->describe($chat)]);
    }

    private function chatProject(Request $request): int
    {
        abort_unless($this->access($request),403,'Assistant is disabled or your access is inactive.');
        abort_unless(AssistantChatHistory::ready(),503,'Run the AI chat history migrations.');
        $project=$this->modules->project($request->user());
        $request->validate(['project'=>['required','integer','in:'.$project]]);
        return $project;
    }
    public function chats(Request $request)
    {
        $project=$this->chatProject($request);
        $data=$request->validate(['page'=>['nullable','integer','between:1,1000']]);
        return $this->json($this->history->all($request,$project,(int)($data['page']??1)));
    }
    public function newChat(Request $request)
    {
        $project=$this->chatProject($request);$this->documents->clear($request,$project);
        $chat=$this->history->start($request,$project);
        return $this->json(['chat'=>$this->history->describe($chat),'documents'=>$this->documents->list($request,$project)]);
    }
    public function selectChat(Request $request)
    {
        $project=$this->chatProject($request);$data=$request->validate(['chat_session_id'=>['required','uuid']]);
        $chat=$this->history->select($request,$project,$data['chat_session_id']);
        return $this->json(['chat'=>$this->history->describe($chat),'documents'=>$this->documents->list($request,$project)]);
    }
    public function chatMessages(Request $request)
    {
        $project=$this->chatProject($request);$data=$request->validate(['chat_session_id'=>['required','uuid'],'before'=>['nullable','integer','min:1']]);
        $this->history->current($request,$project,false);
        return $this->json($this->history->messages($request,$project,$data['chat_session_id'],isset($data['before'])?(int)$data['before']:null));
    }
    public function feedback(Request $request)
    {
        $project=$this->chatProject($request);$data=$request->validate(['chat_session_id'=>['required','uuid'],'message_id'=>['required','integer','min:1'],'feedback'=>['required','in:like,dislike']]);
        $this->history->feedback($request,$project,$data['chat_session_id'],(int)$data['message_id'],$data['feedback']);return $this->json(['success'=>true]);
    }
    public function archiveChat(Request $request)
    {
        $project=$this->chatProject($request);$data=$request->validate(['chat_session_id'=>['required','uuid']]);
        $this->history->archive($request,$project,$data['chat_session_id']);return $this->json(['success'=>true]);
    }
    public function chatResult(Request $request)
    {
        $project=$this->chatProject($request);$data=$request->validate(['chat_session_id'=>['required','uuid'],'draft_id'=>['required','uuid'],'outcome'=>['required','in:success,failed,unknown']]);
        $this->history->reportedResult($request,$project,$data['draft_id'],$data['outcome']);return $this->json(['success'=>true]);
    }

    private function access(Request $request): ?array
    {
        $v = $this->settings->activeFor($request->user());
        $stamp = $v['_access_stamp'] ?? null;
        if (!$stamp || $request->session()->get('erp.assistant.access_stamp') !== $stamp) {
            $request->session()->forget(['erp.assistant.draft','erp.assistant.handoff','erp.assistant.clarification','erp.assistant.access_stamp','erp.assistant.chat_session','erp.assistant.chat_permission_stamp']);
            $this->documents->clear($request,(int)getSelectedTown());
            if ($stamp) $request->session()->put('erp.assistant.access_stamp',$stamp);
        }
        return $v;
    }

    private function json(array $body,int $status=200)
    {
        return response()->json($body,$status)->header('Cache-Control','private, no-store');
    }
}
