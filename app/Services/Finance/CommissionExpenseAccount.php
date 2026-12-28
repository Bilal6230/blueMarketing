<?php

namespace App\Services\Finance;

use App\Models\ProjectHeadSubhead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Provision only the documented commission expense account under an already
 * classified, active project head. No default fallback or historical remapping. */
final class CommissionExpenseAccount
{
    private const HEAD='Direct Sales & Dealer Commission';
    private const CHILD='Dealers Commissions';
    private const CATEGORY='PURCHASES & DIRECT PROJECT COSTS';

    private function head(int $project,bool $lock=false): ?int
    {
        if(!Schema::hasTable('project_head_account_types') || !Schema::hasTable('account_types'))return null;
        $heads=DB::table('project_head_account_types as t')
            ->join('head_accountings as h','h.id','=','t.head_accounting_id')
            ->join('account_types as c','c.id','=','t.account_type_id')
            ->where('t.project_id',$project)->where('h.is_active',1)->where('c.status',1)
            ->where(function($q){
                $q->where('h.name',self::HEAD);
                if(Schema::hasColumn('head_accountings','default_code'))
                    $q->orWhere('h.default_code',DefaultChartOfAccountsService::defaultCode('head',self::HEAD));
            })
            ->where(function($q){
                $q->where('c.name',self::CATEGORY);
                if(Schema::hasColumn('account_types','default_code'))
                    $q->orWhere('c.default_code',DefaultChartOfAccountsService::defaultCode('category',self::CATEGORY));
            })
            ->when(Schema::hasColumn('head_accountings','deleted_at'),fn($q)=>$q->whereNull('h.deleted_at'))
            ->when(Schema::hasColumn('project_head_account_types','deleted_at'),fn($q)=>$q->whereNull('t.deleted_at'))
            ->when(Schema::hasColumn('account_types','deleted_at'),fn($q)=>$q->whereNull('c.deleted_at'))
            ->when($lock,fn($q)=>$q->lockForUpdate())->pluck('h.id')->unique()->values();
        return $heads->count()===1?(int)$heads->first():null;
    }
    private function childQuery()
    {
        return DB::table('subhead_accountings')->where(function($q){
            $q->whereRaw('LOWER(TRIM(name)) = ?',[mb_strtolower(self::CHILD)]);
            if(Schema::hasColumn('subhead_accountings','default_code'))
                $q->orWhere('default_code',DefaultChartOfAccountsService::defaultCode('child',self::CHILD));
        });
    }

    public function validExpense(int $project,int $id):bool
    {
        if(!Schema::hasTable('project_head_account_types')||!Schema::hasTable('account_types'))return false;
        $account=app(FinancialAccountMapping::class)->options($project)->whereKey($id)->first();
        if(!$account)return false;
        return DB::table('project_head_account_types as t')->join('account_types as c','c.id','=','t.account_type_id')
            ->where('t.project_id',$project)->where('t.head_accounting_id',$account->head_accounting_id)->where('c.status',1)
            ->where(function($q){
                $q->whereRaw('UPPER(TRIM(c.name)) = ?',[self::CATEGORY]);
                if(Schema::hasColumn('account_types','default_code'))
                    $q->orWhere('c.default_code',DefaultChartOfAccountsService::defaultCode('category',self::CATEGORY));
            })->when(Schema::hasColumn('project_head_account_types','deleted_at'),fn($q)=>$q->whereNull('t.deleted_at'))
            ->when(Schema::hasColumn('account_types','deleted_at'),fn($q)=>$q->whereNull('c.deleted_at'))->exists();
    }

    public function lookup(int $project): ?int
    {
        // Administrator's explicit active mapping takes precedence. An invalid
        // explicit mapping must fail closed, not silently fall back to a name.
        $configured=app(FinancialAccountMapping::class)->values($project);
        if(array_key_exists('dealer.commission_expense',$configured)){
            $id=(int)$configured['dealer.commission_expense'];
            return $this->validExpense($project,$id)?$id:null;
        }
        // Preserve the exact existing canonical configured/provisioned account
        // for installations that predate this explicit settings role.
        $head=$this->head($project);
        if(!$head)return null;
        $ids=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
            ->where('head_accounting_id',$head)->whereNull('customer_id')->whereNull('plot_id')
            ->whereIn('subhead_accounting_id',$this->childQuery()->select('id'))->pluck('id');
        return $ids->count()===1?(int)$ids->first():null;
    }

    public function provision(int $project): ?int
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $head=$this->head($project,true);
            if(!$head)return null;
            // Serialize creation of the shared canonical child with the exact head.
            DB::table('head_accountings')->where('id',$head)->lockForUpdate()->firstOrFail();
            $children=$this->childQuery()->lockForUpdate()->get();
            if($children->count()>1)return null;
            $child=$children->first();
            if($child && ((int)$child->is_active!==1 || ($child->deleted_at??null)!==null))return null;
            if(!$child){
                $actor=(int)DB::table('users')->orderBy('id')->value('id');
                if(!$actor)return null;
                $values=['name'=>self::CHILD,'is_active'=>1];
                foreach(['create_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
                    'default_code'=>DefaultChartOfAccountsService::defaultCode('child',self::CHILD)] as $key=>$value){
                    if(Schema::hasColumn('subhead_accountings',$key))$values[$key]=$value;
                }
                $childId=DB::table('subhead_accountings')->insertGetId($values);
            }else $childId=(int)$child->id;
            $existing=DB::table('project_head_subheads')->where('project_id',$project)->where('head_accounting_id',$head)
                ->where('subhead_accounting_id',$childId)->whereNull('customer_id')->whereNull('plot_id')
                ->lockForUpdate()->get();
            if($existing->count()>1)return null;
            if($existing->count()===1)
                return ($existing->first()->deleted_at??null)===null?(int)$existing->first()->id:null;
            $values=['project_id'=>$project,'head_accounting_id'=>$head,'subhead_accounting_id'=>$childId,'customer_id'=>null,'plot_id'=>null];
            foreach(['created_at'=>now(),'updated_at'=>now()] as $key=>$value)
                if(Schema::hasColumn('project_head_subheads',$key))$values[$key]=$value;
            return (int)DB::table('project_head_subheads')->insertGetId($values);
        },3);
    }
}
