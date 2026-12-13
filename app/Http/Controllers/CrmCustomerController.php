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
            'lead_dir'=>'nullable|in:asc,desc','lead_filters'=>'nullable|json|max:4000']);
        $filters=Validator::make(['filters'=>json_decode($input['lead_filters']??'{}',true)],[
            'filters'=>'array:0,1,2,3,4,5,6','filters.*'=>'nullable|string|max:120'])->validate()['filters'];
        $result=$profile->directory($actor,$project,['q'=>$input['q']??'','filters'=>array_filter($filters,'is_string'),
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
