<?php

namespace App\Services\Booking;

use App\Models\ProjectHeadSubhead;
use App\Services\Finance\DefaultChartOfAccountsService;
use App\Services\Finance\FinancialAccountMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Type-specific Customer Profit accounts. Never reassign historical postings. */
final class BookingSalesAccounts
{
    public static function customerProfit(int $project, int $plotType): int
    {
        $sale=app(FinancialAccountMapping::class)->bookingSale($project,$plotType);
        $head=(int)ProjectHeadSubhead::where('project_id',$project)->whereKey($sale)->firstOrFail()->head_accounting_id;
        return self::ensure($project,$head);
    }

    /** Move only the supplied buyer pivot to the designated liability head. */
    public static function oldBuyerHead(int $project): int
    {
        $mapping=app(FinancialAccountMapping::class);
        $configured=isset($mapping->values($project)['booking.old_sale'])
            ? $mapping->head($project,'booking.old_sale') : null;
        if(!Schema::hasTable('project_head_account_types')){
            return $configured??$mapping->head($project,'booking.old_sale');
        }
        $heads=DB::table('head_accountings')->where('is_active',1)
            ->when(Schema::hasColumn('head_accountings','deleted_at'),fn($q)=>$q->whereNull('deleted_at'))
            ->where(function($q){
                $q->where('name','Old Plot Buyers Payable');
                if(Schema::hasColumn('head_accountings','default_code'))
                    $q->orWhere('default_code',DefaultChartOfAccountsService::defaultCode('head','Old Plot Buyers Payable'));
            })->pluck('id');
        $subs=DB::table('project_head_account_types')->where('project_id',$project)->whereIn('head_accounting_id',$heads)
            ->when(Schema::hasColumn('project_head_account_types','deleted_at'),fn($q)=>$q->whereNull('deleted_at'))->get();
        abort_if($subs->count()>1,409,'Old Plot Buyers Payable head is ambiguous. Review Financial Account Mapping.');
        if($subs->count()===1){
            $row=$subs->first();$head=(int)$row->head_accounting_id;
            abort_if($configured!==null && $configured!==$head,409,'Previous Buyer Account Group must use the project Old Plot Buyers Payable head. Review Financial Account Mapping.');
            if(Schema::hasTable('account_types') && Schema::hasColumn('project_head_account_types','account_type_id')){
                $type=DB::table('account_types')->where('id',$row->account_type_id)->first();
                abort_unless($type && (($type->default_code??null)===DefaultChartOfAccountsService::defaultCode('category','LIABILITIES & PAYABLES')
                    || strcasecmp((string)$type->name,'LIABILITIES & PAYABLES')===0),409,'Old Plot Buyers Payable must be under Liabilities & Payables.');
            }
            return $head;
        }
        // A historical chart without the default subscription may already have
        // a consciously configured custom payable head. Preserve that identity.
        if($configured!==null && $heads->isNotEmpty()){
            abort_unless($heads->contains($configured),409,'Previous Buyer Account Group must use Old Plot Buyers Payable. Review Financial Account Mapping.');
        }
        return $configured??$mapping->head($project,'booking.old_sale');
    }

    public static function ensure(int $project,int $head,?int $actor=null): int
    {
        return DB::transaction(function()use($project,$head,$actor){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $master=DB::table('head_accountings')->where('id',$head)->where('is_active',1)->lockForUpdate()->first();
            abort_unless($master,409,'Customer Profit requires an active plot sales head.');
            $existing=ProjectHeadSubhead::where('project_id',$project)->where('head_accounting_id',$head)
                ->whereNull('customer_id')->whereNull('plot_id')->whereHas('subheadAccounting',fn($q)=>$q->where('name','Customer Profit'))->get();
            abort_if($existing->count()>1,409,'Customer Profit accounts are ambiguous for this sales head.');
            if($existing->count()===1){
                $id=(int)$existing->first()->id;
                abort_unless(ProjectHeadSubhead::availableForPosting()->whereKey($id)->exists(),409,'Customer Profit account is inactive.');
                return $id;
            }
            $child=DB::table('subhead_accountings')->where('name','Customer Profit')
                ->when(Schema::hasColumn('subhead_accountings','deleted_at'),fn($q)=>$q->whereNull('deleted_at'))
                ->orderBy('id')->lockForUpdate()->first();
            if(!$child){
                $values=['name'=>'Customer Profit','is_active'=>1];
                foreach(['created_at'=>now(),'updated_at'=>now(),'create_by'=>$actor??auth()->id()??DB::table('users')->orderBy('id')->value('id'),
                    'default_code'=>DefaultChartOfAccountsService::defaultCode('child','Customer Profit')] as $key=>$value){
                    if(Schema::hasColumn('subhead_accountings',$key))$values[$key]=$value;
                }
                $id=DB::table('subhead_accountings')->insertGetId($values);
            }else{
                abort_unless((int)$child->is_active===1,409,'Customer Profit definition is inactive.');
                $id=(int)$child->id;
            }
            // Never revive an archived account silently; historical identity belongs to its postings.
            if(Schema::hasColumn('project_head_subheads','deleted_at')){
                abort_if(DB::table('project_head_subheads')->where('project_id',$project)->where('head_accounting_id',$head)
                    ->where('subhead_accounting_id',$id)->whereNotNull('deleted_at')->exists(),409,'Customer Profit account was archived; review its configuration.');
            }
            $values=['project_id'=>$project,'head_accounting_id'=>$head,'subhead_accounting_id'=>$id,'plot_id'=>null,'customer_id'=>null];
            foreach(['created_at'=>now(),'updated_at'=>now()] as $key=>$value)if(Schema::hasColumn('project_head_subheads',$key))$values[$key]=$value;
            return (int)DB::table('project_head_subheads')->insertGetId($values);
        },3);
    }
}
