<?php
namespace App\Http\Controllers;
use App\Models\Dealer;
use App\Services\Booking\DealerAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DealerController extends Controller
{
    private function project(): int{
        $id=(int)getSelectedTown();
        abort_unless(auth()->user() && (auth()->user()->hasRole('superadmin') || (int)auth()->user()->project_id===$id),403);
        abort_unless(DB::table('projects')->where('id',$id)->where('is_active',1)->whereNull('deleted_at')->exists(),404);
        return $id;
    }
    public function index(Request $r,DealerAccountService $accounts){
        $project=$this->project();
        $f=$r->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:active,inactive']);
        $dealers=Dealer::where('project_id',$project)->with(['account.subheadAccounting','lead'])
            ->when($f['q']??null,fn($q,$s)=>$q->where(fn($x)=>$x->where('name','like','%'.$s.'%')->orWhere('agency_name','like','%'.$s.'%')->orWhere('phone','like','%'.$s.'%')->orWhere('dealer_code','like','%'.$s.'%')->orWhere('id',ctype_digit(preg_replace('/^DLR-/i','',$s))?(int)preg_replace('/^DLR-/i','',$s):0)))
            ->when($f['status']??null,fn($q,$s)=>$q->where('is_active',$s==='active'))->orderBy('id')->get();
        $mayCreate=$r->user()->can('create dealer')&&$r->user()->can('dealer link');
        return view('admin.dealers.index',['dealers'=>$dealers,'mayCreate'=>$mayCreate]);
    }

    private function eligibleLeads(int $project)
    {
        return DB::table('leads')->where('project_id',$project)->where('is_active',1)
            ->whereNull('deleted_at')->whereNotIn('id',DB::table('dealers')->where('project_id',$project)->select('lead_id'));
    }

    public function options(Request $r, DealerAccountService $accounts)
    {
        $project=$this->project();
        $data=$r->validate(['kind'=>'required|in:account,crm','q'=>'nullable|string|max:100','id'=>'nullable|integer|min:1']);
        $term=trim($data['q']??'');
        if($data['kind']==='account'){
            $rows=$accounts->accounts($project)->whereNotIn('p.id',DB::table('dealers')->select('project_head_subhead_id'))
                ->when($data['id']??null,fn($q,$id)=>$q->where('p.id',$id))
                ->when($term!=='',fn($q)=>$q->where(fn($x)=>$x->where('s.name','like','%'.$term.'%')->orWhere('h.name','like','%'.$term.'%')))
                ->orderBy('s.name')->orderBy('p.id')->limit(30)->get(['p.id','h.name as head','s.name']);
            return response()->json(['items'=>$rows->map(fn($x)=>['value'=>(string)$x->id,'text'=>$x->head.' / '.$x->name.' (#'.$x->id.')'])]);
        }
        $rows=$this->eligibleLeads($project)
            ->when($data['id']??null,fn($q,$id)=>$q->where('id',$id))
            ->when($term!=='',function($q)use($term){
                foreach (preg_split('/\s+/u',$term,-1,PREG_SPLIT_NO_EMPTY) as $token) {
                    $q->where(fn($x)=>$x->where('first_name','like','%'.$token.'%')
                        ->orWhere('last_name','like','%'.$token.'%')->orWhere('mobile_number','like','%'.$token.'%')
                        ->orWhere('phone_number','like','%'.$token.'%')->orWhere('nic_number','like','%'.$token.'%')
                        ->orWhere('id',ctype_digit($token)?(int)$token:0));
                }
            })
            ->orderBy('first_name')->orderBy('id')->limit(30)->get(['id','first_name','last_name','mobile_number']);
        return response()->json(['items'=>$rows->map(fn($x)=>['value'=>(string)$x->id,'text'=>'#'.$x->id.' — '.trim($x->first_name.' '.$x->last_name).' — '.$x->mobile_number])]);
    }

    private function save(Request $r,DealerAccountService $accounts,?int $id=null){
        $project=$this->project();
        $rules=['name'=>'required|string|max:160','agency_name'=>'nullable|string|max:160','phone'=>'required|string|max:40|regex:/^[+0-9 ()-]+$/','whatsapp'=>'nullable|string|max:40|regex:/^[+0-9 ()-]+$/','address'=>'nullable|string|max:5000','ntn_available'=>'required|boolean','ntn_number'=>'nullable|required_if:ntn_available,1|string|max:40','cnic'=>'nullable|regex:/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/','remarks'=>'nullable|string|max:5000','visiting_card'=>'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120','photograph'=>'nullable|image|mimes:jpg,jpeg,png|max:5120','agreement'=>'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240'];
        // Regex alternation must use array syntax in Laravel validation.
        $rules['cnic']=['nullable','regex:/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/'];
        if($id===null)$rules+=['lead_id'=>'required|integer','account_mode'=>'required|in:existing,new','account_id'=>'nullable|required_if:account_mode,existing|integer'];
        $data=$r->validate($rules);$data['name']=trim($data['name']);
        if($data['name']==='')throw ValidationException::withMessages(['name'=>'Enter a dealer name.']);
        foreach(['agency_name','whatsapp','address','cnic','remarks'] as $optional)$data[$optional]=$data[$optional]??null;$data['phone_key']=preg_replace('/\D/','',$data['phone']);
        if(str_starts_with($data['phone_key'],'92')&&strlen($data['phone_key'])===12)$data['phone_key']='0'.substr($data['phone_key'],2);
        if(strlen($data['phone_key'])<7||strlen($data['phone_key'])>15)throw ValidationException::withMessages(['phone'=>'Enter a valid phone number.']);
        $data['cnic_key']=empty($data['cnic'])?null:preg_replace('/\D/','',$data['cnic']);
        $data['ntn_number']=$data['ntn_available']?($data['ntn_number']??null):null;
        foreach(['visiting_card','photograph','agreement'] as $field)unset($data[$field]);
        $stored=[];
        try{
            DB::transaction(function()use($r,$accounts,$id,$project,$data,&$stored){
                DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
                $dealer=$id===null?new Dealer():Dealer::where('project_id',$project)->lockForUpdate()->findOrFail($id);
                if(Dealer::where('project_id',$project)->when($id,fn($q)=>$q->where('id','<>',$id))->where(fn($q)=>$q->where('phone_key',$data['phone_key'])->when($data['cnic_key'],fn($x,$key)=>$x->orWhere('cnic_key',$key)))->exists())
                    throw ValidationException::withMessages(['phone'=>'Phone or CNIC already registered in this project.']);
                if($id===null){
                    abort_unless($r->user()->can('dealer link'),403);
                    if(!$this->eligibleLeads($project)->where('id',$data['lead_id'])->lockForUpdate()->first())
                        throw ValidationException::withMessages(['lead_id'=>'Select an unused active CRM account in this project.']);
                    $dealer->dealer_code=app(\App\Services\Numbering\ProjectDocumentSequence::class)->next($project,'dealer');
                    $dealer->fill(['project_id'=>$project,'lead_id'=>$data['lead_id'],'project_head_subhead_id'=>$accounts->resolve($project,$data,(int)$r->user()->id),'is_active'=>true]);
                }
                unset($data['lead_id'],$data['account_mode'],$data['account_id']);
                foreach(['visiting_card','photograph','agreement'] as $field)if($r->hasFile($field)){
                    $path=$r->file($field)->store('dealers/'.$project,'local');
                    if(!$path)throw new \RuntimeException('Could not store dealer document.');
                    $stored[]=$path;$data[$field]=$path;
                }
                $dealer->fill($data+['changed_by'=>$r->user()->id])->save();
            });
        }catch(\Throwable $e){foreach($stored as $path)Storage::disk('local')->delete($path);throw $e;}
        $message=$id?'Dealer updated.':'Dealer registered.';
        if($r->expectsJson())return response()->json(['success'=>true,'message'=>$message]);
        return redirect()->route('dealers.index')->with('success',$message);
    }
    public function store(Request $r,DealerAccountService $a){return $this->save($r,$a);}
    public function update(Request $r,int $dealer,DealerAccountService $a){return $this->save($r,$a,$dealer);}
    public function status(Request $r,int $dealer){
        $data=$r->validate(['is_active'=>'required|boolean']);$project=$this->project();
        DB::transaction(function()use($r,$dealer,$data,$project){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            Dealer::where('project_id',$project)->lockForUpdate()->findOrFail($dealer)->update(['is_active'=>$data['is_active'],'changed_by'=>$r->user()->id]);
        });
        if($r->expectsJson())return response()->json(['success'=>true,'message'=>'Dealer status updated.']);
        return redirect()->route('dealers.index')->with('success','Dealer status updated.');
    }
    public function history(Request $request,int $dealer)
    {
        $project=$this->project();
        $record=Dealer::where('project_id',$project)->with('account.subheadAccounting')->findOrFail($dealer);
        // Existing permanent account is authoritative; never infer a commission
        // from a generic CV or an old broker name. Show actual active ledger legs.
        $ledgerQuery=DB::table('ledgers as l')->join('project_head_subheads as p','p.id','=','l.project_head_subheads_id')
            ->where('p.project_id',$project)->where('p.id',$record->project_head_subhead_id)->where('l.is_active',1);
        [$debit,$credit]=array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions('l'));
        $totals=DB::table('ledgers as l')->join('project_head_subheads as p','p.id','=','l.project_head_subheads_id')
            ->where('p.project_id',$project)->where('p.id',$record->project_head_subhead_id)->where('l.is_active',1)
            ->selectRaw("COALESCE(SUM($debit),0) as debit, COALESCE(SUM($credit),0) as credit")->first();
        // Historical broker references remain keyed by the old child account ID.
        // This is only an exact-ID informational match, not a commission agreement.
        $legacyBookings=DB::table('bookings')->where('project_id',$project)
            ->where('broker_id',$record->account?->subhead_accounting_id??0)->count();
        $audit=collect();
        if(\Illuminate\Support\Facades\Schema::hasTable('activity_audits')&&\Illuminate\Support\Facades\Schema::hasTable('activity_audit_impacts')){
            $audit=DB::table('activity_audit_impacts as i')->join('activity_audits as a','a.id','=','i.activity_audit_id')
                ->leftJoin('users as u','u.id','=','a.actor_id')->where('i.table_name','dealers')
                ->where('i.record_id',(string)$record->id)->whereIn('a.route_name',['dealers.store','dealers.update','dealers.status'])
                ->orderByDesc('a.id')->limit(50)->get(['a.created_at','a.route_name','a.actor_id','u.name as actor','i.operation','i.before_values','i.after_values']);
        }
        $filters=$request->validate([
            'tab'=>'nullable|in:overview,credits,payments,ledger,activity',
            'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d',
            'payment_status'=>'nullable|in:posted,pending,held,rejected,released,voided',
            'size'=>'nullable|integer|in:10,25,50,100','page'=>'nullable|integer|min:1|max:1000000',
            'column_filters'=>'nullable|array|max:8','column_filters.*'=>'nullable|string|max:100',
            'sort'=>'nullable|string|max:30','direction'=>'nullable|in:asc,desc',
        ]);
        $historyTab=$filters['tab']??'overview';
        $size=(int)($filters['size']??25);
        $page=(int)($filters['page']??1);
        $columnFilters=$filters['column_filters']??[];
        $direction=$filters['direction']??'desc';
        $columns=[
            'credits'=>['date','number','credit','posted','outstanding','pending','held','available'],
            'payments'=>['date','number','detail_id','amount','status','release_reason'],
            'ledger'=>['date','number','detail','debit','credit'],
            'activity'=>['created_at','action','actor','changed_fields'],
        ];
        $allowed=$columns[$historyTab]??[];
        $columnFilters=array_intersect_key($columnFilters,array_flip($allowed));
        $sort=in_array($filters['sort']??null,$allowed,true)?$filters['sort']:null;
        $commission=app(\App\Services\Finance\DealerCommissionLedger::class)->report($project,$dealer);
        $dateMatches=fn($value)=>(empty($filters['from'])||($value&&substr((string)$value,0,10)>=$filters['from']))
            &&(empty($filters['to'])||($value&&substr((string)$value,0,10)<=$filters['to']));
        $normalize=static function($value){
            return trim(preg_replace('/\s+/u',' ',(string)$value)??'');
        };
        $paginate=function($rows)use($request,$size,$page){
            $page=min($page,max(1,(int)ceil($rows->count()/$size)));
            return (new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page,$size)->values(),
                $rows->count(),$size,$page,['path'=>$request->url(),'pageName'=>'page']))->withQueryString();
        };
        $filterRows=function($rows,$dateKey,$value)use($dateMatches,$columnFilters,$sort,$direction,$normalize){
            $rows=$rows->filter(function($row)use($dateKey,$value,$dateMatches,$columnFilters,$normalize){
                if(!$dateMatches($value($row,$dateKey)))return false;
                foreach($columnFilters as $key=>$term){
                    if($term===null||$term==='')continue;
                    $actual=$normalize($value($row,$key));
                    if($key==='status' ? strcasecmp($actual,$term)!==0 : mb_stripos($actual,$normalize($term))===false)return false;
                }
                return true;
            });
            if($sort)$rows=$rows->sort(function($a,$b)use($sort,$direction,$value){
                $x=$value($a,$sort);$y=$value($b,$sort);
                $cmp=is_numeric($x)&&is_numeric($y)?bccomp((string)$x,(string)$y,2):strnatcasecmp((string)$x,(string)$y);
                return $direction==='asc'?$cmp:-$cmp;
            });
            return $rows->values();
        };
        $creditRows=$paymentRows=$entries=$activityRows=null;
        if($historyTab==='credits'){
            $creditRows=$paginate($filterRows(collect($commission['credits']),'date',fn($r,$k)=>$k==='number'?$r['number'].' / #'.$r['id']:($r[$k]??'')));
        }elseif($historyTab==='payments'){
            $paymentRows=$paginate($filterRows(collect($commission['payments']),'date',function($r,$k){
                if($k==='status')return $r['status']==='released'&&$r['release_action']==='posted_void_release'?'Voided':ucfirst($r['status']);
                if($k==='detail_id')return '#'.$r['detail_id'];
                return $r[$k]??'';
            })->filter(fn($r)=>empty($filters['payment_status'])||($filters['payment_status']==='voided'
                ?$r['status']==='released'&&$r['release_action']==='posted_void_release':$r['status']===$filters['payment_status']))->values());
        }elseif($historyTab==='ledger'){
            // Query the complete scoped ledger, never filter only the current page.
            $ledgerQuery->when($filters['from']??null,fn($q,$v)=>$q->whereDate('l.date','>=',$v))
                ->when($filters['to']??null,fn($q,$v)=>$q->whereDate('l.date','<=',$v));
            $fields=['date'=>'l.date','detail'=>'l.detail','debit'=>$debit,'credit'=>$credit];
            foreach($columnFilters as $key=>$term){
                if($term===null||$term==='')continue;
                if($key==='number'){
                    $ledgerQuery->whereRaw("LOWER(CONCAT(l.type,'-',l.voucher_number)) LIKE ?",['%'.mb_strtolower($term).'%']);
                }elseif(isset($fields[$key])){
                    if(in_array($key,['debit','credit'],true)) $ledgerQuery->whereRaw('CAST(('.$fields[$key].') AS CHAR) LIKE ?',['%'.$term.'%']);
                    else $ledgerQuery->where($fields[$key],'like','%'.$term.'%');
                }
            }
            if($sort==='number')$ledgerQuery->orderBy('l.type',$direction)->orderBy('l.voucher_number',$direction);
            elseif(isset($fields[$sort])) {
                if(in_array($sort,['debit','credit'],true)) $ledgerQuery->orderByRaw($fields[$sort].' '.($direction==='asc'?'asc':'desc'));
                else $ledgerQuery->orderBy($fields[$sort],$direction);
            }
            else $ledgerQuery->orderByDesc('l.date');
            $entries=$ledgerQuery->orderByDesc('l.id')->select('l.id','l.date','l.type','l.voucher_number','l.detail')->selectRaw("$debit AS debit, $credit AS credit")->paginate($size,['*'],'page',$page)->withQueryString();
        }elseif($historyTab==='activity'){
            $activityRows=$paginate($filterRows($audit,'created_at',function($r,$k){
                return match($k){
                    'action'=>str_replace('dealers.','',$r->route_name),
                    'actor'=>$r->actor??'#'.$r->actor_id,
                    'changed_fields'=>implode(', ',array_keys(json_decode($r->after_values??'{}',true)??[]))?:'Recorded change',
                    default=>$r->created_at,
                };
            }));
        }
        $view=$request->ajax()?'admin.dealers.history-content':'admin.dealers.history';
        return view($view,compact('record','entries','totals','legacyBookings','audit','commission','filters','creditRows','paymentRows','historyTab','activityRows','size','columnFilters','sort','direction'));
    }
    public function document(int $dealer,string $field){
        abort_unless(in_array($field,['visiting_card','photograph','agreement'],true),404);
        $record=Dealer::where('project_id',$this->project())->findOrFail($dealer);$path=$record->{$field};
        abort_unless($path&&str_starts_with($path,'dealers/'.$record->project_id.'/')&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path);
    }
}
