<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\BankSourceReissueCorrection;
use App\Services\Finance\VoucherApproverAccess;
use App\Services\Finance\BankLinkedCorrectionApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deliberately separate from verified Replace/Withdraw.
 * Independent permissions govern correction submission and approval decisions.
 * Financial changes are applied only via the guarded same-ID writer.
 */
final class BankLinkedCorrectionController extends Controller
{
    private function authorizeCorrection(Request $request, string $method): int
    {
        abort_unless(in_array($method,['online','cheque'],true),404);
        $user=$request->user();
        abort_unless($user && $user->can('finance '.$method.' correct'),403);
        $project=(int)getSelectedTown();
        abort_unless($project>0 && DB::table('projects')->where('id',$project)->exists(),403);
        return $project;
    }

    private function validated(Request $request,string $method,bool $confirm): array
    {
        $fields=$method==='online'
            ? ['reference','type','transaction_date','amount','sending_bank','sending_account',
                'receiving_bank','receiving_account','sender_name','receiver_name',
                'purpose','account_mapping_id']
            : ['cheque_number','bank_name','direction','cheque_title','cheque_date','received_date','amount','branch',
                'received_from','purpose','account_mapping_id'];
        $rules=['changes'=>['required','array']];
        foreach($fields as $field) {
            $rules['changes.'.$field]=$field==='branch'
                ? ['nullable','string','max:150']
                : ($field==='amount'
                    ? ['required','numeric','gt:0','max:9999999999999.99','decimal:0,2']
                    : ($field==='account_mapping_id'
                        ? ['required','integer','min:1']
                        : (str_ends_with($field,'date')
                            ? ['required','date_format:Y-m-d']
                            : ['required','string','max:500'])));
        }
        if($method==='online')$rules['changes.receiving_bank_profile_id']=['nullable','integer','min:1'];
        if($confirm) {
            $rules['reason']=['required','string','min:3','max:500'];
            $rules['fingerprint']=['required','string','regex:/^[a-f0-9]{64}$/D'];
        }
        return $request->validate($rules);
    }

    public function preview(Request $request,string $method,int $id,BankSourceReissueCorrection $correction)
    {
        $project=$this->authorizeCorrection($request,$method);
        $data=$this->validated($request,$method,false);
        if($method==='online')$data['changes']=app(\App\Services\Finance\OnlineReceivingBank::class)->canonical($project,$data['changes'],true);
        try {
            $plan=$correction->preview($project,$method,$id,$data['changes']);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['source'=>$e->getMessage()]);
        }
        return response()->json(['status'=>'success','data'=>$plan])
            ->header('Cache-Control','private, no-store');
    }

    public function confirm(Request $request,string $method,int $id,BankLinkedCorrectionApproval $approval)
    {
        $project=$this->authorizeCorrection($request,$method);
        $data=$this->validated($request,$method,true);
        if($method==='online')$data['changes']=app(\App\Services\Finance\OnlineReceivingBank::class)->canonical($project,$data['changes'],true);
        try {
            $result=$approval->submitReissue($project,$method,$id,
                (int)$request->user()->id,$data['reason'],$data['changes'],$data['fingerprint']);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['source'=>$e->getMessage()]);
        }
        return response()->json([
            'status'=>'success',
            'message'=>$result['pending']
                ? 'Correction sent for approval. Original source and vouchers remain unchanged until decision.'
                : (($result['result']['requires_reverification']??false)
                    ? (!empty($result['result']['replacement_source_id'])?'Old source withdrawn and linked vouchers archived. New record created: complete bank verification before fresh vouchers.':'Bank identity changed. Verify the original source again before creating vouchers.')
                    : 'Original source updated with the same ID because no vouchers exist.'),
            'data'=>$result,
        ])->header('Cache-Control','private, no-store');
    }

    public function pending(Request $request)
    {
        abort_unless(VoucherApproverAccess::mayApprove($request->user())
            && ($request->user()?->can('finance online correction approve')
                || $request->user()?->can('finance cheque correction approve')),403);
        $project=(int)getSelectedTown();
        abort_unless($project>0,403);
        $rows=DB::table('finance_bank_correction_requests')
            ->where('project_id',$project)->where('status','pending')
            ->orderBy('created_at')->limit(100)->get()
            ->filter(function($row) use($request) {
                return $request->user()->can('finance '.$row->source_method.' correction approve')
                    && (VoucherApproverAccess::isSuperAdmin($request->user())
                        || (int)$row->assigned_approver_id===(int)$request->user()->id);
            })->values()->map(function($row) use($project) {
                // Existing pending requests predate the structured-review
                // snapshot. Fall back to the CURRENT project-scoped source for
                // those requests; the approval writer still validates its hash.
                $proposal=json_decode((string)$row->proposed_vouchers_json,true);
                $proposal=is_array($proposal)?$proposal:[];
                $method=(string)$row->source_method;
                $table=$method==='cheque'?'finance_cheque_intakes':'finance_online_intakes';
                $source=DB::table($table)->where('project_id',$project)
                    ->where('id',$row->source_id)->first();
                $fields=$proposal['after']??$proposal['changes']??[];
                $before=$proposal['before']??[];
                if(!is_array($before)) $before=[];
                foreach(array_keys(is_array($fields)?$fields:[]) as $field) {
                    if(!array_key_exists($field,$before) && $source) {
                        $before[$field]=$source->{$field}??null;
                    }
                }
                $vouchers=is_array($proposal['released_vouchers']??null)
                    ?$proposal['released_vouchers']:[];
                $historyCount=(int)($proposal['linked_voucher_history_count']??
                    DB::table('finance_bank_voucher_allocations')
                        ->where('project_id',$project)->where('source_method',$method)
                        ->where('source_id',$row->source_id)->count());
                $row->review=[
                    'before'=>$before,
                    'after'=>is_array($fields)?$fields:[],
                    'original_status'=>$proposal['original_status']??($source->status??null),
                    'requires_replacement'=>$proposal['requires_replacement']??($historyCount>0),
                    'linked_voucher_history_count'=>$historyCount,
                    'historical_released_count'=>(int)($proposal['historical_released_count']??0),
                    'vouchers'=>$vouchers,
                ];
                return $row;
            });
        return response()->json(['data'=>$rows])->header('Cache-Control','private, no-store');
    }

    public function decide(Request $request,int $requestId,BankLinkedCorrectionApproval $approval)
    {
        $data=$request->validate([
            'decision'=>['required','in:approved,rejected'],
            'reason'=>['nullable','string','min:3','max:500']
        ]);
        $project=(int)getSelectedTown();
        abort_unless($project>0,403);
        $item=DB::table('finance_bank_correction_requests')
            ->where('project_id',$project)->where('id',$requestId)->first();
        abort_unless($item,404);
        abort_unless($request->user()?->can('finance '.$item->source_method.' correction approve'),403);
        try {
            $result=$approval->decide($project,$requestId,(int)$request->user()->id,
                $data['decision'],$data['reason']??null);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['source'=>$e->getMessage()]);
        }
        return response()->json(['status'=>'success','data'=>$result])
            ->header('Cache-Control','private, no-store');
    }
}
