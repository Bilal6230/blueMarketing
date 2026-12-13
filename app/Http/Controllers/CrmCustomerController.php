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
        return response()->json($profile->profile($request->user(),(int)getSelectedTown(),$id,$input['tab']??'overview',(int)($input['page']??1)))
            ->header('Cache-Control','private, no-store');
    }
}
