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
            ->when($f['q']??null,fn($q,$s)=>$q->where(fn($x)=>$x->where('name','like','%'.$s.'%')->orWhere('agency_name','like','%'.$s.'%')->orWhere('phone','like','%'.$s.'%')->orWhere('id',ctype_digit(preg_replace('/^DLR-/i','',$s))?(int)preg_replace('/^DLR-/i','',$s):0)))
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
            ->when($term!=='',fn($q)=>$q->where(fn($x)=>$x->where('first_name','like','%'.$term.'%')
                ->orWhere('last_name','like','%'.$term.'%')->orWhere('mobile_number','like','%'.$term.'%')
                ->orWhere('phone_number','like','%'.$term.'%')->orWhere('nic_number','like','%'.$term.'%')
                ->orWhere('id',ctype_digit($term)?(int)$term:0)))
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
        $entries=DB::table('ledgers as l')->join('project_head_subheads as p','p.id','=','l.project_head_subheads_id')
            ->where('p.project_id',$project)->where('p.id',$record->project_head_subhead_id)
            ->where('l.is_active',1)->orderByDesc('l.date')->orderByDesc('l.id')
            ->paginate(25,['l.id','l.date','l.type','l.voucher_number','l.detail','l.amount_in','l.amount_out']);
        $totals=DB::table('ledgers as l')->join('project_head_subheads as p','p.id','=','l.project_head_subheads_id')
            ->where('p.project_id',$project)->where('p.id',$record->project_head_subhead_id)->where('l.is_active',1)
            ->selectRaw('COALESCE(SUM(l.amount_in),0) as debit, COALESCE(SUM(l.amount_out),0) as credit')->first();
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
        $filters=$request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','payment_status'=>'nullable|in:posted,pending,held,rejected,released','tab'=>'nullable|in:overview,credits,payments,ledger,activity']);
        if(!empty($filters['from'])&&!empty($filters['to'])&&$filters['from']>$filters['to'])
            throw ValidationException::withMessages(['to'=>'End date must be on or after start date.']);
        $historyTab=$filters['tab']??'overview';
        $commission=app(\App\Services\Finance\DealerCommissionLedger::class)->report($project,$dealer);
        $matchesDate=fn($row)=>(empty($filters['from'])||($row['date']&&substr($row['date'],0,10)>=$filters['from']))
            &&(empty($filters['to'])||($row['date']&&substr($row['date'],0,10)<=$filters['to']));
        $creditRows=collect($commission['credits'])->filter($matchesDate)->values();
        $paymentRows=collect($commission['payments'])->filter($matchesDate)
            ->filter(fn($row)=>empty($filters['payment_status'])||$row['status']===$filters['payment_status'])->values();
        $paginate=function($rows,$name)use($request){
            $page=max(1,(int)$request->query($name,1));
            return (new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page,25)->values(),
                $rows->count(),25,$page,['path'=>$request->url(),'pageName'=>$name]))->withQueryString();
        };
        $creditRows=$paginate($creditRows,'credit_page')->appends(['tab'=>'credits']);
        $paymentRows=$paginate($paymentRows,'payment_page')->appends(['tab'=>'payments']);
        $entries->withQueryString()->appends(['tab'=>'ledger']);
        $view=$request->ajax()?'admin.dealers.history-content':'admin.dealers.history';
        return view($view,compact('record','entries','totals','legacyBookings','audit','commission','filters','creditRows','paymentRows','historyTab'));
    }
    public function document(int $dealer,string $field){
        abort_unless(in_array($field,['visiting_card','photograph','agreement'],true),404);
        $record=Dealer::where('project_id',$this->project())->findOrFail($dealer);$path=$record->{$field};
        abort_unless($path&&str_starts_with($path,'dealers/'.$record->project_id.'/')&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path);
    }
}
