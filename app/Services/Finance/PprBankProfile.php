<?php

namespace App\Services\Finance;

use App\Models\ProjectBankAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Resolve the funding bank, not the instrument's party/child-account mapping. */
final class PprBankProfile
{
    public function resolve(int $project, string $method, int $sourceId, bool $locked = false): object
    {
        $invalid = static fn() => new \DomainException('Verified source has no unambiguous active project bank posting account. Review the receiving bank in Online Transactions or bank clearance and configure Cash and Bank Accounts in Settings.');
        if ($project < 1 || $sourceId < 1 || !in_array($method, ['online','cheque'], true)
            || ($locked && DB::transactionLevel() < 1) || !Schema::hasTable('project_bank_accounts')) {
            throw $invalid();
        }
        $table = $method === 'online' ? 'finance_online_intakes' : 'finance_cheque_intakes';
        $source = DB::table($table)->where('project_id',$project)->where('id',$sourceId)
            ->when($locked,fn($q)=>$q->lockForUpdate())->first();
        if (!$source) throw $invalid();
        $ids = [];
        // Existing allocations are immutable evidence for the actual bank profile.
        if (Schema::hasColumn('finance_bank_voucher_allocations','bank_account_id')) {
            $ids = DB::table('finance_bank_voucher_allocations as a')
                ->where('a.project_id',$project)->where('a.source_method',$method)->where('a.source_id',$sourceId)
                ->whereNotNull('a.bank_account_id')->where('a.bank_account_id','>',0)
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('finance_bank_voucher_allocation_releases as r')
                    ->whereColumn('r.allocation_id','a.id'))
                ->when($locked,fn($q)=>$q->lockForUpdate())->pluck('a.bank_account_id')->map(fn($id)=>(int)$id)->all();
        }
        $bankName = (string)($source->receiving_bank??'');
        if ($method === 'cheque') {
            $evidence=DB::table('finance_cheque_intake_actions')->where('project_id',$project)
                ->where('cheque_intake_id',$sourceId)->where('action','cleared')
                ->whereNotNull('verification_confirmed_at')->orderByDesc('id')
                ->when($locked,fn($q)=>$q->lockForUpdate())->first();
            if (!$evidence) throw $invalid();
            if ((int)($evidence->bank_account_id??0)>0) $ids[]=(int)$evidence->bank_account_id;
            // The receiving/clearance bank is not necessarily the cheque's issuing bank.
            $bankName=(string)($evidence->bank_name??'');
        }
        $identity=$method==='online' ? OnlineReceivingBank::identity($source->receiving_account??null):null;
        if($identity)$ids[]=$identity[0];
        $ids=array_values(array_unique($ids));
        if (count($ids)>1) throw $invalid();
        $profiles=DB::table('project_bank_accounts')->where('project_id',$project)->where('is_active',1)
            ->when($locked,fn($q)=>$q->lockForUpdate())->get();
        $norm=static fn($value)=>mb_strtolower(trim((string)$value),'UTF-8');
        if ($ids) {
            $matches=$profiles->where('id',$ids[0])->values();
        } else {
            $matches=$profiles->where('account_mapping_id',(int)$source->account_mapping_id)->values();
            if ($matches->isEmpty() && $method==='online' && $norm($bankName)!=='') {
                // Older online intakes stored bank and account text separately.
                // Only exact bank + account identity can select a new profile when no
                // existing verified allocation or matching mapping identifies it.
                $receiving=$norm($source->receiving_account??'');
                $matches=$profiles->filter(function($profile)use($norm,$receiving,$bankName){
                    if ($receiving==='' || $norm($profile->bank_name??'')!==$norm($bankName)) return false;
                    if (in_array($receiving,[$norm($profile->account_title??''),$norm($profile->display_title??'')],true)) return true;
                    try {
                        $number=ProjectBankAccount::find($profile->id)?->account_number;
                        return $number!==null && $norm($number)===$receiving;
                    } catch (\Throwable) { return false; }
                })->values();
            }
        }
        if ($matches->count()!==1) throw $invalid();
        $bank=$matches->first();
        if ($identity && $identity[1]!==(int)$bank->account_mapping_id) throw $invalid();
        if (!DB::table('project_head_subheads')->where('project_id',$project)->where('id',$bank->account_mapping_id)->exists()) throw $invalid();
        if ($method==='online' && $norm($bankName)!=='' && $norm($bank->bank_name??'')!==$norm($bankName)) throw $invalid();
        return $bank;
    }
}
