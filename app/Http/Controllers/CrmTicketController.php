<?php
namespace App\Http\Controllers;
use App\Support\Crm\Tickets;
use App\Models\User;
use Illuminate\Http\Request;

final class CrmTicketController extends Controller
{
    public function index(Request $request,Tickets $tickets)
    {
        $project=(int)getSelectedTown();$actor=$request->user();
        $tickets->authorize($actor,$project);
        if($request->expectsJson())return response()->json($tickets->rows($actor,$project,$request->all()))->header('Cache-Control','private, no-store');
        return view('admin.crm.tickets',['title'=>'CRM Tickets','categories'=>$tickets->categories(),
            'canCreate'=>$actor->can('update lead'),'manager'=>$tickets->manager($actor,$project),
            'employees'=>User::where('project_id',$project)->where('status_id',1)->when(!$tickets->manager($actor,$project),fn($q)=>$q->whereKey($actor->id))->orderBy('name')->get(['id','name'])]);
    }
    public function store(Request $request,Tickets $tickets)
    {
        $ticket=$tickets->create($request->user(),(int)getSelectedTown(),$request);
        return response()->json(['success'=>true,'message'=>'Ticket recorded.','reference'=>$ticket->public_id]);
    }
    public function show(Request $request,Tickets $tickets,string $reference)
    {
        return response()->json($tickets->detail($request->user(),(int)getSelectedTown(),$reference))->header('Cache-Control','private, no-store');
    }
    public function change(Request $request,Tickets $tickets,string $reference)
    {
        $tickets->change($request->user(),(int)getSelectedTown(),$reference,$request);
        return response()->json(['success'=>true,'message'=>'Ticket updated.']);
    }
}
