<?php

namespace App\Services\Assistant;

use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The current browser location is only a conversational hint, never an
 * authorization or a model-generated route. Return a static authorized label,
 * not the URL, its record IDs, arbitrary query parameters, or form data.
 */
final class ErpConversationContext
{
    public function __construct(private ErpModuleCatalog $modules) {}

    public function currentModule(User $actor,int $project,?string $location): ?array
    {
        if (!$location||strlen($location)>2048||!str_starts_with($location,'/admin/')
            ||str_contains($location,'\\')||preg_match('/[\x00-\x20\x7f]/',$location)) return null;
        $parts=parse_url($location);
        if (!$parts||isset($parts['host'])||isset($parts['scheme'])||isset($parts['fragment'])) return null;
        $path=$parts['path']??'';
        if ($path===''||str_contains($path,'//')||preg_match('~(?:^|/)\.\.?(/|$)~',$path)) return null;
        parse_str($parts['query']??'',$query);
        $catalog=$this->modules->catalog();
        try {
            // Match only the real GET route. No action, middleware or binding is executed.
            $actual=app('router')->getRoutes()->match(Request::create($path,'GET'))->getName();
        } catch (HttpExceptionInterface) {
            return null;
        }
        // Old notifications/CRM deep links redirect to the same booking
        // workspace tab. Only fixed route names may identify such a tab.
        if (in_array($actual,['booking.plot.index','booking.proposals.index','booking.drafts'],true)) {
            try {
                $destination=$this->modules->resolve($actor,$project,$actual);
                return ['key'=>$destination['key'],'label'=>$destination['label']];
            } catch (HttpExceptionInterface) {
                return null;
            }
        }
        $matches=[];
        foreach ($catalog as $key=>$entry) {
            if ($entry['route']!==$actual) continue;
            $candidate=parse_url(route($entry['route'],$entry['params'],false));
            if (($candidate['path']??null)!==$path) continue;
            parse_str($candidate['query']??'',$fixed);
            foreach ($fixed as $name=>$value) {
                if (!is_string($query[$name]??null)||$query[$name]!==$value) continue 2;
            }
            $matches[$key]=count($entry['params']);
        }
        if (!$matches) return null;
        $specific=max($matches);
        $keys=array_keys(array_filter($matches,fn($size)=>$size===$specific));
        if (count($keys)!==1) return null;
        try {
            $destination=$this->modules->resolve($actor,$project,$keys[0]);
            return ['key'=>$destination['key'],'label'=>$destination['label']];
        } catch (HttpExceptionInterface) {
            return null;
        }
    }

    public function clarification(array $answer): string
    {
        // A clarification may only ask a question, not carry executable fields.
        $data=validator($answer,[
            'question'=>['required','string','max:360'],
            'fields'=>['present','array','size:0'],
        ])->validate();
        $question=trim($data['question']);
        abort_unless($question!==''&&!preg_match('~[\x00-\x1f\x7f]|https?://~iu',$question),422,
            'Please clarify the module, action or filters you want.');
        return $question;
    }

    public function savedClarification(Request $request,User $actor,int $project): ?array
    {
        $state=$request->session()->get('erp.assistant.clarification');
        if (!is_array($state)||($state['actor']??null)!==(int)$actor->id||($state['project']??null)!==$project
            ||($state['expires']??0)<time()) {
            $request->session()->forget('erp.assistant.clarification');
            return null;
        }
        return array_intersect_key($state,array_flip(['question','request']));
    }

    public function rememberClarification(Request $request,User $actor,int $project,string $question,string $message,?array $previous): void
    {
        // Keep one original user request and the latest question, not an
        // unbounded conversation log. The answers are interpreted as data.
        $request->session()->put('erp.assistant.clarification',[
            'actor'=>(int)$actor->id,'project'=>$project,'expires'=>time()+900,
            'question'=>$question,'request'=>$previous['request']??$message,
        ]);
    }
}
