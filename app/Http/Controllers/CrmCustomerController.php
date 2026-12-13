<?php
namespace App\Http\Controllers;

use App\Support\Crm\CustomerProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class CrmCustomerController extends Controller
{
    public function index(Request $request,CustomerProfile $profile)
    {
        $actor=$request->user();$project=(int)getSelectedTown();
        $profile->authorize($actor,$project);
        $input=$request->validate(['q'=>'nullable|string|max:120','lead_rows'=>'nullable|boolean',
            'lead_export'=>'nullable|boolean','lead_page'=>'nullable|integer|min:1|max:2147483647',
            'lead_length'=>'nullable|integer|in:10,25,50,100,500','lead_sort'=>'nullable|integer|min:0|max:6',
            'lead_dir'=>'nullable|in:asc,desc','lead_filters'=>'nullable|json|max:4000',
            'lead_choices'=>'nullable|integer|in:1,4,5,6','lead_choice_search'=>'nullable|string|max:120',
            'lead_choice_page'=>'nullable|integer|min:1|max:100000']);
        if (isset($input['lead_choices'])) {
            return response()->json($profile->directory($actor,$project,[
                'q'=>$input['q']??'','choice'=>(int)$input['lead_choices'],
                'choice_search'=>$input['lead_choice_search']??'','choice_page'=>(int)($input['lead_choice_page']??1),
            ]))->header('Cache-Control','private, no-store');
        }
        $rules=['filters'=>'array:0,1,2,3,4,5,6'];
        foreach ([0,2,3] as $col) $rules["filters.$col"]='nullable|string|max:120';
        foreach ([1,4,5,6] as $col) {
            $rules["filters.$col"]='array:exclude,values';
            $rules["filters.$col.exclude"]="required_with:filters.$col|boolean";
            $rules["filters.$col.values"]="present_with:filters.$col|array|max:60";
            $rules["filters.$col.values.*"]='string|max:255';
        }
        $filters=Validator::make(['filters'=>json_decode($input['lead_filters']??'{}',true)],$rules)->validate()['filters'];
        $result=$profile->directory($actor,$project,['q'=>$input['q']??'','filters'=>array_filter($filters,fn($value)=>is_string($value)||is_array($value)),
            'page'=>(int)($input['lead_page']??1),'length'=>(int)($input['lead_length']??25),
            'sort'=>(int)($input['lead_sort']??0),'dir'=>$input['lead_dir']??'asc']);
        if ($request->boolean('lead_rows')) return response()->json([
            'html'=>view('admin.crm.customer_rows',['rows'=>$result['rows']])->render(),
            'total'=>$result['total'],'page'=>$result['page'],
        ])->header('Cache-Control','private, no-store');
        return response()->view('admin.crm.customers',$result+['q'=>$input['q']??''])->header('Cache-Control','private, no-store');
    }

    public function show(Request $request,int $id,CustomerProfile $profile)
    {
        $input=$request->validate(['tab'=>'nullable|in:overview,leads,activities,calls,timeline,proposals,purchases,recovery,tickets,chat,email,projects,invoices,documents','page'=>'nullable|integer|min:1|max:100000']);
        $options=$request->validate(['length'=>'nullable|integer|in:10,25,50,100','sort'=>'nullable|string|max:40','dir'=>'nullable|in:asc,desc',
            'choice'=>'nullable|string|max:40','search'=>'nullable|string|max:120','choice_page'=>'nullable|integer|min:1|max:100000','filters'=>'nullable|json|max:4000']);
        $keys=['id','lead_id','customer_id','created_at','actor','comment','phone','name','email','business','source','city','call_status','call_duration','plot_id','booking_date','total_price','status','cancel_status','sale','received','outstanding','state','valid_until','revision','activity_type','purpose','response','activity_at','next_action','follow_up'];
        $rules=['filters'=>'array:'.implode(',',$keys)];
        $filters=json_decode($options['filters']??'{}',true);
        foreach($keys as $key){
            if(is_array($filters[$key]??null)){
                if(in_array($key,['created_at','booking_date','valid_until','activity_at','follow_up'],true)){
                    $rules["filters.$key"]='array:from,to';
                    $rules["filters.$key.from"]='nullable|date_format:Y-m-d';
                    $rules["filters.$key.to"]='nullable|date_format:Y-m-d';
                }else{
                    $rules["filters.$key"]='array:exclude,values';
                    $rules["filters.$key.exclude"]="required_with:filters.$key|boolean";
                    $rules["filters.$key.values"]="present_with:filters.$key|array|max:60";
                    $rules["filters.$key.values.*"]='string|max:255';
                }
            }else $rules["filters.$key"]='string|max:120';
        }
        $options['filters']=Validator::make(['filters'=>$filters],$rules)->validate()['filters'];
        foreach(['sort','choice'] as $key) if(isset($options[$key])&&!in_array($options[$key],$keys,true)) abort(422);
        return response()->json($profile->profile($request->user(),(int)getSelectedTown(),$id,$input['tab']??'overview',(int)($input['page']??1),$options))
            ->header('Cache-Control','private, no-store');
    }
}
