<?php

namespace App\Services\Finance;

use App\Models\ProjectHeadSubhead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Preserve the party account mapping. The existing receiving account snapshot
 * records the exact project bank profile AND its ledger mapping identity.
 * No plaintext bank number is exposed, copied or used as an identifier.
 */
final class OnlineReceivingBank
{
    public static function snapshot(object $profile): string
    {
        $title=trim((string)($profile->display_title??'')) ?: trim((string)$profile->account_title);
        $prefix='[Project bank #'.$profile->id.'/'.$profile->account_mapping_id.'] ';
        return $prefix.mb_substr($title,0,150-mb_strlen($prefix));
    }

    /** @return array{0:int,1:int}|null */
    public static function identity(?string $snapshot): ?array
    {
        if(!preg_match('/^\[Project bank #([1-9]\d*)\/([1-9]\d*)\] /D',(string)$snapshot,$m)) return null;
        return [(int)$m[1],(int)$m[2]];
    }

    public function profiles(int $project, bool $locked=false)
    {
        $valid=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
            ->whereNull('plot_id')->whereNull('customer_id')->select('id');
        return DB::table('project_bank_accounts')->where('project_id',$project)->where('is_active',1)
            ->whereIn('account_mapping_id',$valid)->orderBy('bank_name')->orderBy('id')
            ->when($locked,fn($q)=>$q->lockForUpdate());
    }

    public function options(int $project): array
    {
        if(!Schema::hasTable('project_bank_accounts'))return [];
        return $this->profiles($project)->get()->map(fn($p)=>[
            'id'=>(int)$p->id, 'bank_name'=>$p->bank_name,
            'account_title'=>$p->account_title,'display_title'=>trim((string)($p->display_title??'')) ?: $p->account_title,
            'snapshot'=>self::snapshot($p),
        ])->all();
    }

    /** Canonicalize receipt fields from the selected project identity, not submitted text. */
    public function canonical(int $project,array $input,bool $requireSelection=false,bool $locked=false): array
    {
        $id=(int)($input['receiving_bank_profile_id']??0);
        unset($input['receiving_bank_profile_id']);
        if(($input['type']??null)!=='receipt'){
            if($id>0)throw ValidationException::withMessages(['receiving_bank_profile_id'=>'Receiving project bank selection is only for incoming receipts.']);
            return $input;
        }
        if(!$id && !$requireSelection){
            // Legacy edit callers may preserve their original text; a recorded
            // identity, however, always has to resolve to an active exact profile.
            $identity=self::identity($input['receiving_account']??null);
            if(!$identity)return $input;
            $id=$identity[0];
        }
        $profile=$id && Schema::hasTable('project_bank_accounts')
            ?$this->profiles($project,$locked)->where('id',$id)->first():null;
        if(!$profile)throw ValidationException::withMessages(['receiving_bank_profile_id'=>'Select an active receiving bank configured in this project. Use Cash and Bank Accounts in System Settings if none is available.']);
        $identity=self::identity($input['receiving_account']??null);
        if($identity && ($identity[0]!==$id || $identity[1]!==(int)$profile->account_mapping_id))
            throw ValidationException::withMessages(['receiving_bank_profile_id'=>'The selected project bank mapping changed. Reselect the bank.']);
        $input['receiving_bank']=trim((string)$profile->bank_name);
        $input['receiving_account']=self::snapshot($profile);
        return $input;
    }
}
