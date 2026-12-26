<?php

namespace App\Http\Controllers;

use App\Services\Assistant\{AssistantProvider,AssistantSettings,TaskAssistant};
use App\Services\Configuration\ServiceIntegrations;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ErpAssistantController extends Controller
{
    public function __construct(private AssistantSettings $settings,private TaskAssistant $tasks,private AssistantProvider $provider) {}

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
        $v=$this->settings->active();
        if (!$v) return $this->json(['enabled'=>false]);
        $project=$this->tasks->project($request->user());
        $plan=null;
        $token=$request->query('handoff');
        if (is_string($token) && Str::isUuid($token)) {
            $saved=$request->session()->pull('erp.assistant.handoff.'.$token);
            if (is_array($saved)&&($saved['actor']??0)===(int)$request->user()->id
                &&($saved['project']??0)===$project&&($saved['expires']??0)>=time()) {
                // Re-resolve the draft against current permissions and identities after navigation.
                $plan=$this->tasks->plan($request->user(),$project,$saved['draft']);
            }
        }
        return $this->json(['enabled'=>true,'name'=>$v['name'],'mode'=>$v['mode'],
            'speech'=>$v['mode']==='mock'?'browser':$v['speech'],'remaining'=>$this->settings->remaining($v),
            'project'=>$project,'plan'=>$plan]);
    }

    public function command(Request $request)
    {
        $v=$this->settings->active();abort_unless($v,403,'Assistant is disabled.');
        $project=$this->tasks->project($request->user());
        $data=$request->validate(['message'=>['required','string','max:2000'],'project'=>['required','integer','in:'.$project],'review_draft'=>['nullable','uuid']]);
        $key='erp.assistant.draft';
        $saved=$request->session()->get($key,[]);
        $previous=($saved['actor']??0)===(int)$request->user()->id&&($saved['project']??0)===$project
            &&($saved['expires']??0)>=time()?($saved['draft']??[]):[];
        $message=trim($data['message']);
        if (preg_match('/^(reset|cancel|start over|clear chat)$/iD',$message)) {
            $request->session()->forget(['erp.assistant.draft','erp.assistant.handoff']);
            return $this->json(['message'=>'Draft cleared. No task was submitted.','reset'=>true,'remaining'=>$this->settings->remaining($v)]);
        }
        $reviewed=isset($data['review_draft'],$previous['id'])&&$data['review_draft']===$previous['id'];
        // Direct unambiguous affirmations are inexpensive; all natural paraphrases
        // go through the configured language model, with review state in context.
        $affirmation=preg_match('/^(yes|confirm|submit|save|haan|han|ji|ok|theek hai|ہاں|تصدیق|ٹھیک ہے)[.!۔]*$/iuD',$message);
        $answer=$affirmation?['intent'=>'submit_current','fields'=>[]]:
            $this->provider->interpret($v,$message,array_intersect_key($previous,array_flip(['intent','fields'])),$reviewed);
        if (($answer['intent']??null)==='cancel_submission') {
            return $this->json(['message'=>'Submission cancelled. No task was saved.','cancel_review'=>true,'remaining'=>$this->settings->remaining($v)]);
        }
        if (($answer['intent']??null)==='submit_current') {
            // The AI is only classifying the actual user's reply. Never let a model
            // submit modified fields, a different target, or a negative/question.
            if (!is_array($answer['fields']??null)||$answer['fields']!==[]
                ||preg_match('/[?؟]|\b(?:not|never|don[’\']?t|do not|nahi|nahin|nhi|mat|agar|if|cancel|stop|wait|ruk|abhi nahi|na\s+(?:kar|kr|karo|karna|karen))\b/iu',$message)) {
                return $this->json(['message'=>'No submission made. Please review the current form or tell me what to change.','cancel_review'=>true,'remaining'=>$this->settings->remaining($v)]);
            }
            if (!$previous) return $this->json(['message'=>'Open and review a task form first. Nothing submitted.','remaining'=>$this->settings->remaining($v)]);
            $plan=$this->tasks->plan($request->user(),$project,$previous);
            if (!in_array($plan['operation'],['create_task','create_schedule','edit_task','edit_schedule','status_task','timer_task'],true)) {
                return $this->json(['message'=>'Use the existing Review & Apply control for this action. Nothing submitted.','remaining'=>$this->settings->remaining($v)]);
            }
            // The browser holds the exact visible form snapshot; the normal
            // authorized ERP route still validates and performs the only write.
            return $this->json(['message'=>$reviewed?'Applying your approval to the reviewed form.':'Review the visible form before submitting.',
                $reviewed?'submit_draft_id':'review_draft_id'=>$previous['id'],'remaining'=>$this->settings->remaining($v)]);
        }
        $draft=$this->tasks->draft($answer,$previous);
        $plan=$this->tasks->plan($request->user(),$project,$draft);
        if ($draft['intent']!=='unsupported') {
            $state=['actor'=>(int)$request->user()->id,'project'=>$project,'expires'=>time()+900,'draft'=>$draft];
            $request->session()->put($key,$state);
            if ($plan['navigate']) {
                // Keep only one pending handoff; a new command supersedes it.
                $token=(string)Str::uuid();
                $request->session()->put('erp.assistant.handoff',[$token=>$state]);
                $plan['handoff']=$token;
            }
        }
        return $this->json(['message'=>$plan['message'],'plan'=>$plan,'remaining'=>$this->settings->remaining($v)]);
    }

    public function audio(Request $request)
    {
        $v=$this->settings->active();abort_unless($v,403,'Assistant is disabled.');
        $project=$this->tasks->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],
            'audio'=>['required','file','max:4096','mimetypes:audio/webm,video/webm,audio/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/mpeg,audio/wav,audio/x-wav']]);
        return $this->json(['text'=>$this->provider->transcribe($v,$data['audio']),'remaining'=>$this->settings->remaining($v)]);
    }

    public function normalize(Request $request)
    {
        $v=$this->settings->active();abort_unless($v,403,'Assistant is disabled.');
        $project=$this->tasks->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],'text'=>['required','string','max:2000']]);
        abort_unless($v['mode']==='mock'||$v['speech']==='browser',422,'Use the selected voice provider.');
        return $this->json(['text'=>$this->provider->normalizeTranscript($v,$data['text']),'remaining'=>$this->settings->remaining($v)]);
    }

    private function json(array $body,int $status=200)
    {
        return response()->json($body,$status)->header('Cache-Control','private, no-store');
    }
}
