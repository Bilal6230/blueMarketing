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
        abort_unless(DB::table('projects')->where('id',$id)->where('is_active',1)->exists(),404);
        return $id;
    }
    public function index(Request $r,DealerAccountService $accounts){
        $project=$this->project();
        $f=$r->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:active,inactive']);
        $dealers=Dealer::where('project_id',$project)->with(['account.subheadAccounting','lead'])
            ->when($f['q']??null,fn($q,$s)=>$q->where(fn($x)=>$x->where('name','like','%'.$s.'%')->orWhere('agency_name','like','%'.$s.'%')->orWhere('phone','like','%'.$s.'%')->orWhere('id',ctype_digit(preg_replace('/^DLR-/i','',$s))?(int)preg_replace('/^DLR-/i','',$s):0)))
            ->when($f['status']??null,fn($q,$s)=>$q->where('is_active',$s==='active'))->latest('id')->paginate(25)->withQueryString();
        $mayCreate=$r->user()->can('create dealer')&&$r->user()->can('dealer link');
        return view('admin.dealers.index',['dealers'=>$dealers,'mayCreate'=>$mayCreate,
            'accounts'=>$mayCreate?$accounts->accounts($project)->whereNotIn('p.id',DB::table('dealers')->select('project_head_subhead_id'))->orderBy('s.name')->get(['p.id','h.name as head','s.name']):collect(),
            'leads'=>$mayCreate?DB::table('leads')->where('project_id',$project)->where('is_active',1)->whereNotIn('id',DB::table('dealers')->where('project_id',$project)->select('lead_id'))->orderBy('first_name')->get(['id','first_name','last_name','mobile_number']):collect()]);
    }
    private function save(Request $r,DealerAccountService $accounts,?int $id=null){
        $project=$this->project();
        $rules=['name'=>'required|string|max:160','agency_name'=>'nullable|string|max:160','phone'=>'required|string|max:40|regex:/^[+0-9 ()-]+$/','whatsapp'=>'nullable|string|max:40|regex:/^[+0-9 ()-]+$/','address'=>'nullable|string|max:5000','ntn_available'=>'required|boolean','ntn_number'=>'nullable|required_if:ntn_available,1|string|max:40','cnic'=>'nullable|regex:/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/','remarks'=>'nullable|string|max:5000','visiting_card'=>'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120','photograph'=>'nullable|image|mimes:jpg,jpeg,png|max:5120','agreement'=>'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240'];
        // Regex alternation must use array syntax in Laravel validation.
        $rules['cnic']=['nullable','regex:/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/'];
        if($id===null)$rules+=['lead_id'=>'required|integer','account_mode'=>'required|in:existing,new','account_id'=>'nullable|required_if:account_mode,existing|integer'];
        $data=$r->validate($rules);$data['name']=trim($data['name']);$data['phone_key']=preg_replace('/\D/','',$data['phone']);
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
                    if(!DB::table('leads')->where('id',$data['lead_id'])->where('project_id',$project)->where('is_active',1)->lockForUpdate()->exists()||Dealer::where('project_id',$project)->where('lead_id',$data['lead_id'])->exists())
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
        return redirect()->route('dealers.index')->with('success',$id?'Dealer updated.':'Dealer registered.');
    }
    public function store(Request $r,DealerAccountService $a){return $this->save($r,$a);}
    public function update(Request $r,int $dealer,DealerAccountService $a){return $this->save($r,$a,$dealer);}
    public function status(Request $r,int $dealer){
        $data=$r->validate(['is_active'=>'required|boolean']);$project=$this->project();
        DB::transaction(function()use($r,$dealer,$data,$project){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            Dealer::where('project_id',$project)->lockForUpdate()->findOrFail($dealer)->update(['is_active'=>$data['is_active'],'changed_by'=>$r->user()->id]);
        });
        return redirect()->route('dealers.index')->with('success','Dealer status updated.');
    }
    public function document(int $dealer,string $field){
        abort_unless(in_array($field,['visiting_card','photograph','agreement'],true),404);
        $record=Dealer::where('project_id',$this->project())->findOrFail($dealer);$path=$record->{$field};
        abort_unless($path&&str_starts_with($path,'dealers/'.$record->project_id.'/')&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path);
    }
}
