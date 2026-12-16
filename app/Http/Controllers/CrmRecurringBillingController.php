<?php
namespace App\Http\Controllers;
use App\Support\Crm\{RecurringBilling,LeadCatalog};
use Illuminate\Http\Request;

final class CrmRecurringBillingController extends Controller
{
    public function index(Request $request,RecurringBilling $billing)
    {
        $project=(int)getSelectedTown();$actor=$request->user();
        abort_unless(RecurringBilling::allowed($actor,$project),403);
        if($request->expectsJson())return response()->json($billing->listing($actor,$project))->header('Cache-Control','private, no-store');
        return view('admin.crm.recurring_billing',['title'=>'Recurring Billing','canManage'=>RecurringBilling::allowed($actor,$project,true),'services'=>app(LeadCatalog::class)->all()['product']]);
    }
    public function store(Request $request,RecurringBilling $billing)
    {
        $billing->save($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Billing schedule saved.']);
    }
    public function prepare(Request $request,RecurringBilling $billing)
    {
        $d=$request->validate(['reference'=>'required|ulid','period'=>'required|integer|min:0|max:1200']);
        $created=$billing->prepare($request->user(),(int)getSelectedTown(),$d['reference'],(int)$d['period']);
        return response()->json(['success'=>true,'message'=>$created?'Billing voucher processed. Check Billing History for posting or approval status.':'Existing billing voucher retained. If pending, complete finance approval before refreshing the period.']);
    }
}
