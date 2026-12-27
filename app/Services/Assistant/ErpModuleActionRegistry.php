<?php

namespace App\Services\Assistant;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Declarative registry of verified existing create forms. This is not an HTTP
 * action dispatcher. It can only describe an authorized UI form; the existing
 * form controller still enforces every rule, role, and project boundary.
 */
final class ErpModuleActionRegistry
{
    public function __construct(private ErpModuleCatalog $modules)
    {
    }

    public function entries(): array
    {
        $result=[];
        foreach ([DefinitionActionCatalog::class,BusinessActionCatalog::class] as $catalog) {
            if (!class_exists($catalog)) continue;
            foreach ($catalog::entries() as $key=>$entry) {
                if (isset($result[$key])) throw new \LogicException('Duplicate ERP assistant action: '.$key);
                $result[$key]=$entry;
            }
        }

        // Current-edit adapters never open/select records or submit changes.
        // The operator first opens the exact existing editor. These definitions
        // reuse the real form and update permission, with a native reviewed save.
        $editors=[
            'edit-current-lead'=>['create-lead','Update the currently open CRM lead','update lead','crm.lead.update','#lead-edit-form','id','PUT',null,['first_name','last_name','relation','father_name','gender','phone','mobile','sector','area','business','designation','home_address','office_address','source','business_type','category','product','campaign','priority','email','whatsapp','city','expected_value','notes']],
            'edit-current-plot'=>['create-plot','Update the currently open plot','update plot','project.plot.update','#modal-edit form','id','PUT',null,['plot_type','plot_number','size','unit','rate','corner','sector','block','road_size','front_facing','description']],
            'edit-current-staff'=>['create-employee','Update the currently open employee profile','update employee','staff.save','#staff-form','employee_id','POST',null,['joining_date','department','designation','category']],
            'edit-current-sector'=>['create-sector','Update the currently open sector','update sector','project.zone.update','#sectorForm','id','PUT','project.zone.store',['name']],
            'edit-current-area'=>['create-area','Update the currently open area','update area','area.update','#areaForm','id','PUT','area.store',['name']],
            'edit-current-main-account'=>['create-main-account','Update the currently open main account','update accounting','accounting.head_update','#modal-edit form','id','PUT',null,['name']],
            'edit-current-party-account'=>['create-party-account','Update the currently open party account','update accounting','accounting.subhead_update','#modal-edit form','id','PUT',null,['name','urdu_name','phone']],
        ];
        foreach($editors as $key=>[$create,$label,$permission,$route,$form,$identity,$method,$formAction,$fieldKeys]){
            $original=$result[$create];
            $fields=array_intersect_key($original['fields'],array_flip($fieldKeys));
            if($key==='edit-current-staff') {
                $fields += [
                    'phone'=>['label'=>'Phone','name'=>'phone','type'=>'text'],
                    'email'=>['label'=>'Email','name'=>'email','type'=>'email'],
                    'cnic'=>['label'=>'CNIC','name'=>'cnic','type'=>'text'],
                    'emergency_contact'=>['label'=>'Emergency phone','name'=>'emergency_contact','type'=>'text'],
                    'address'=>['label'=>'Home address','name'=>'address','type'=>'textarea'],
                ];
            }
            foreach($fields as &$f)$f['required']=false;
            unset($f);
            $result[$key]=['module'=>$original['module'],'label'=>$label,'permissions'=>[$permission],
                'route'=>$route,'request_method'=>$method,'form'=>$form,'mode'=>'edit_current',
                'identity_name'=>$identity,'form_action_route'=>$formAction,'prepare_only'=>true,
                'fields'=>$fields];
        }

        return $result;
    }

    /** Model receives labels and field semantics; never routes, selectors or record IDs. */
    public function modelLabels(): array
    {
        $labels=[];
        foreach ($this->entries() as $key=>$entry) {
            $labels[$key]=['label'=>$entry['label'],'module'=>$entry['module'],'aliases'=>$entry['aliases']??[],'fields'=>[]];
            foreach ($entry['fields']??[] as $name=>$field) {
                $labels[$key]['fields'][$name]=[
                    'label'=>$field['label'],
                    'type'=>$field['type'],
                    'required'=>(bool)($field['required']??false),
                ];
            }
        }

        return $labels;
    }

    /** Whole known create-form requests only. No fields, negations, or guessed targets. */
    public function matchDirect(string $message, bool $explicitOnly=false): ?string
    {
        if (mb_strlen($message)>300 || (str_contains($message,'\\') || preg_match('~[?=/:;#\d]~u',$message))
            || preg_match('/\b(?:not|never|don.t|dont|nahi|nhi|nai|mat|without|except|then|and|or|if|unless|save|submit|approve|delete|remove|edit|update|cancel|reject)\b/iu',$message)) return null;
        $needle=$this->normalized($message);
        $name=preg_quote($this->normalized(app(AssistantSettings::class)->displayName()),'/');
        $needle=preg_replace('/^(?:(?:hi|hello|hey|salam) +)?(?:'.$name.'|robin)[ ,!]+/u','',$needle)??$needle;
        $needle=preg_replace('/^(?:(?:please|kindly|mujhe|mujhy|mujhay) +)+/u','',$needle)??$needle;
        $needle=preg_replace('/^(?:i (?:want|need|would like) to |can you |could you |would you |let me |please )/u','',$needle)??$needle;
        $needle=preg_replace('/^(add|create|register|define|prepare) (?:a |an |the )?(?:new )?/u','$1 ',$needle)??$needle;
        $needle=preg_replace('/ (?:please|kindly)$/u','',$needle)??$needle;
        $roman=null;
        if (preg_match('/^(.+?) (?:add|create|register|bana|bna) (?:kar(?:o|u| do)|kr(?:o|u| do)|do)$/uD',$needle,$m)) {
            $roman=preg_replace('/^(?:(?:aik|ek|ak|new|naya|nayi) +)+/u','',$m[1])??$m[1];
        }
        $candidates=[$needle];
        if ($roman!==null) $candidates[]='add '.$roman;
        if ($explicitOnly && $roman===null && !preg_match('/^(?:add|create|register|define|prepare) /u',$needle)) return null;
        $matched=[];
        foreach ($this->entries() as $key=>$entry) {
            foreach ([$entry['label'],...($entry['aliases']??[])] as $alias) {
                if (in_array($this->normalized($alias),$candidates,true)) {
                    $matched[]=$key;
                    break;
                }
            }
        }

        return count($matched)===1?$matched[0]:null;
    }

    public function pendingFields(string $key,array $fields): array
    {
        $entry=$this->entries()[$key]??null;
        if (!$entry) return [];
        $missing=[];
        foreach ($entry['fields']??[] as $name=>$field) {
            if (($field['required']??false)&&(!isset($fields[$name])||$fields[$name]==='')) $missing[]=$field['label'];
        }

        return $missing;
    }

    /**
     * Validate model/user draft data independently. Only descriptor fields and
     * primitive values are accepted. Select strings are exact visible labels,
     * never internal identifiers. Null means omitted, not clear the form.
     */
    public function validateFields(string $key,array $input): array
    {
        $entry=$this->entries()[$key]??null;
        abort_unless($entry,422,'This ERP form is not supported by the assistant yet.');

        return $this->validateDefinitionFields($entry['fields']??[],$input);
    }

    /** @internal shared by fixture tests */
    public function validateDefinitionFields(array $definitions,array $input): array
    {
        $errors=[];
        $fields=[];
        foreach ($input as $key=>$value) {
            if (!is_string($key)||!array_key_exists($key,$definitions)||in_array($key,['__proto__','constructor','prototype'],true)) {
                $errors['fields'][]='The form includes an unsupported field. Nothing was changed.';
                continue;
            }
            if ($value===null) continue;
            $definition=$definitions[$key];
            $type=$definition['type']??'';
            $label=$definition['label']??$key;
            $valid=false;
            switch ($type) {
                case 'checkbox':
                    if (is_bool($value)) {$valid=true; break;}
                    if (!is_scalar($value)) break;
                    $boolean=filter_var($value,FILTER_VALIDATE_BOOL,FILTER_NULL_ON_FAILURE);
                    if (is_scalar($value)&&$boolean!==null) {$value=$boolean;$valid=true;}
                    break;
                case 'number':
                    // Never use float coercion for exact financial/quantity text.
                    if ((is_string($value)||is_int($value)||is_float($value))
                        &&preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/D',(string)$value)
                        &&strlen((string)$value)<=32) {
                        $value=(string)$value;
                        $valid=true;
                    }
                    break;
                case 'date':
                case 'datetime-local':
                    if (is_string($value)&&preg_match($type==='date'?'/^\d{4}-\d{2}-\d{2}$/D':'/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$value)) {
                        $format=$type==='date'?'Y-m-d':'Y-m-d\\TH:i';
                        $parsed=\DateTimeImmutable::createFromFormat('!'.$format,$value);
                        $valid=$parsed!==false&&$parsed->format($format)===$value;
                    }
                    break;
                case 'text':
                case 'textarea':
                case 'select':
                case 'email':
                case 'tel':
                    if (is_string($value)) {
                        $limit=min(5000,max(1,(int)($definition['max']??($type==='textarea'?2000:255))));
                        $valid=mb_strlen($value)<=$limit&&!preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value);
                        if ($valid&&$type==='email'&&$value!=='') $valid=filter_var($value,FILTER_VALIDATE_EMAIL)!==false;
                        if ($valid&&$type!=='textarea'&&preg_match('/[\r\n]/',$value)) $valid=false;
                        // Empty select values would mean selecting placeholders; ask instead.
                        if ($type==='select'&&trim($value)==='') $valid=false;
                    }
                    break;
            }
            if (!$valid) {$errors['fields.'.$key][]='Please provide a valid '.$label.'.';continue;}
            $fields[$key]=$value;
        }
        if ($errors) throw ValidationException::withMessages($errors);

        return $fields;
    }

    /**
     * Resolve permission and project checks BEFORE returning a route or
     * selector. The registry only accepts explicitly allowlisted create forms.
     */
    public function resolve(User $actor,int $project,string $key,array $fields=[]): array
    {
        $entry=$this->entries()[$key]??null;
        abort_unless($entry,422,'This ERP form is not supported by the assistant yet.');
        $destination=$this->modules->resolve($actor,$project,$entry['module']);
        $permissions=$entry['permissions']??[];
        $guard=$entry['guard']??null;
        $deny='You do not have permission to '.$entry['label'].'.';
        abort_unless(is_array($permissions)&&($permissions||is_callable($guard)),403,$deny);
        foreach ($permissions as $permission) {
            abort_unless(is_string($permission)&&$permission!==''&&$actor->can($permission),403,$deny);
        }
        if ($guard!==null) abort_unless(is_callable($guard)&&$guard($actor,$project),403,$deny);

        $fields=$this->validateDefinitionFields($entry['fields']??[],$fields);
        $submitUrl=null;$mode=$entry['mode']??'create';$method=$entry['request_method']??'POST';
        $formActionUrl=null;
        if (!empty($entry['route'])) {
            $route=Route::getRoutes()->getByName($entry['route']);
            abort_unless($route&&in_array($method,['POST','PUT'],true)&&in_array($method,$route->methods(),true)&&!in_array('DELETE',$route->methods(),true),422,'This form is not available for assistant preparation.');
            $params=$entry['route_params']??[];
            abort_unless(is_array($params)&&!array_diff($route->parameterNames(),array_keys($params)),422,'This form needs an existing record selection.');
            $submitUrl=route($entry['route'],$params,false);
            $this->modules->authorizeActionRoute($actor,$route,$submitUrl,$entry['label'],$method);
            if (!empty($entry['form_action_route'])) $formActionUrl=route($entry['form_action_route'],[],false);
        }
        $schema=[];
        foreach ($entry['fields']??[] as $fieldKey=>$definition) {
            $name=$definition['name']??null;
            // Never populate server-controlled identity, authority, upload, URL,
            // token or method fields. Only verified actual editable form names.
            abort_unless(is_string($name)&&preg_match('/^[A-Za-z][A-Za-z0-9_.\[\]-]{0,127}$/D',$name)
                &&!preg_match('/^(?:_token|_method|id|project_id|password|password_confirmation|role_id|permission|csrf|url|action)$/iD',$name),
                422,'This form contains an unsupported assistant field.');
            abort_if(strtolower($name)==='user_id'&&$definition['type']!=='select',422,'Choose an existing authorized user from the form.');
            $schema[$fieldKey]=[
                'name'=>$name,
                'label'=>$definition['label'],
                'type'=>$definition['type'],
                'required'=>(bool)($definition['required']??false),
            ];
        }
        $missing=$this->pendingFields($key,$fields);

        return [
            'intent'=>'module_form',
            'page'=>'module',
            'operation'=>'module_form',
            'target'=>null,
            'action_key'=>$key,
            'module_key'=>$entry['module'],
            'label'=>$entry['label'],
            'url'=>$destination['url'],
            'navigate'=>true,
            'ready'=>!$missing,
            'missing'=>$missing,
            'prepare_only'=>(bool)($entry['prepare_only']??false),
            'message'=>$mode==='edit_current'
                ? 'Preparing the existing selected editor only. Open the exact record in Edit, verify its identity and save with the native ERP controls.'
                : 'Opening the authorized '.$entry['label'].' form.'.($missing?' Please provide: '.implode(', ',$missing).'.':' Review the actual fields before submitting.'),
            'adapter'=>[
                'open'=>$entry['open']??null,
                'form'=>$entry['form'],
                'submit'=>$entry['submit']??null,
                'submit_url'=>$submitUrl,
                'fields'=>$schema,
                'mode'=>$mode,
                'identity_name'=>$entry['identity_name']??null,
                'request_method'=>$method,
                'form_action_url'=>$formActionUrl,
                'prepare_only'=>(bool)($entry['prepare_only']??false),
            ],
            'fields'=>$fields,
        ];
    }

    private function normalized(string $message): string
    {
        $text=mb_strtolower(trim($message));
        $text=preg_replace('/[.!،,۔]+$/u','',$text)??$text;
        return preg_replace('/\s+/u',' ',trim($text))??$text;
    }
}
