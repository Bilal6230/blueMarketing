<?php
namespace App\Services\Booking;
use Illuminate\Support\Facades\DB;
use App\Services\Finance\DefaultChartOfAccountsService;
use Illuminate\Validation\ValidationException;

final class DealerAccountService
{
    private function liabilityCode(): string
    {
        return DefaultChartOfAccountsService::defaultCode('category', 'LIABILITIES & PAYABLES');
    }
    // Prefer stable identity, including an intentionally disabled category.
    // Only an exact, unclaimed global label is a safe legacy fallback.
    private function liabilityCategory(bool $lock=false)
    {
        $query=DB::table('account_types')->whereNull('project_id');
        $canonical=(clone $query)->where('default_code',$this->liabilityCode());
        if($lock)$canonical->lockForUpdate();
        $rows=$canonical->get();
        if($rows->count()===1)return $rows->first();
        if($rows->isNotEmpty())return null;
        $legacy=(clone $query)->whereNull('default_code')
            ->whereRaw('UPPER(TRIM(name)) = ?', ['LIABILITIES & PAYABLES']);
        if($lock)$legacy->lockForUpdate();
        $rows=$legacy->get();
        return $rows->count()===1?$rows->first():null;
    }

    public function accounts(int $project)
    {
        $category=$this->liabilityCategory();
        return DB::table('project_head_subheads as p')
            ->join('head_accountings as h','h.id','=','p.head_accounting_id')
            ->join('subhead_accountings as s','s.id','=','p.subhead_accounting_id')
            ->join('project_head_account_types as pt',fn($j)=>$j->on('pt.project_id','=','p.project_id')->on('pt.head_accounting_id','=','h.id'))
            ->join('account_types as t','t.id','=','pt.account_type_id')
            ->where('p.project_id',$project)->where('t.id',$category?->id??0)->whereNull('t.project_id')->where('t.status',1)
            ->where('h.is_active',1)->where('s.is_active',1)
            ->whereNull('h.deleted_at')->whereNull('s.deleted_at')->whereNull('p.deleted_at')
            ->whereNull('p.plot_id')->whereNull('p.customer_id');
    }
    public function resolve(int $project,array $data,int $actor): int
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Dealer account requires transaction.');
        if($data['account_mode']==='existing'){
            $id=(int)$data['account_id'];
            if(!$this->accounts($project)->where('p.id',$id)->lockForUpdate()->first() ||
                DB::table('dealers')->where('project_head_subhead_id',$id)->exists())$this->fail('Select an unused active liability account in this project.');
            return $id;
        }
        // Category row serializes shared main-head creation across projects.
        $category=$this->liabilityCategory(true);
        if(!$category)throw ValidationException::withMessages(['account_mode'=>'No uniquely identified global LIABILITIES & PAYABLES category exists. Check Definition > Main Accounts > Manage Types. No category was created automatically.']);
        if((int)$category->status!==1)throw ValidationException::withMessages(['account_mode'=>'The LIABILITIES & PAYABLES category is inactive. An authorized administrator must enable it in Manage Types.']);
        $cat=(int)$category->id;
        if($category->default_code===null){
            DB::table('account_types')->where('id',$cat)->whereNull('default_code')->update(['default_code'=>$this->liabilityCode()]);
        }
        $heads=DB::table('head_accountings')->where('name','Dealers Commissions')->lockForUpdate()->get();
        if($heads->count()>1)$this->fail('Duplicate dealer main heads require review.');
        $head=$heads->first();
        if($head && ($head->deleted_at!==null || (int)$head->is_active!==1))$this->fail('Dealer main head is inactive or archived.');
        $headId=$head?(int)$head->id:DB::table('head_accountings')->insertGetId([
            'name'=>'Dealers Commissions','acct_type'=>$cat,'is_active'=>1,'create_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        $type=DB::table('project_head_account_types')->where('project_id',$project)->where('head_accounting_id',$headId)->lockForUpdate()->first();
        if($type && (int)$type->account_type_id!==$cat)$this->fail('Dealer head has a different project category.');
        if(!$type){
            if($head && (int)$head->acct_type!==$cat)$this->fail('Assign the existing dealer head to liabilities first.');
            DB::table('project_head_account_types')->insert(['project_id'=>$project,'head_accounting_id'=>$headId,'account_type_id'=>$cat,'created_at'=>now(),'updated_at'=>now()]);
        }
        if(DB::table('project_head_subheads as p')->join('subhead_accountings as s','s.id','=','p.subhead_accounting_id')
            ->where('p.project_id',$project)->where('p.head_accounting_id',$headId)->where('s.name',$data['name'])->exists())
            $this->fail('Matching dealer account exists; select it explicitly.');
        $child=DB::table('subhead_accountings')->insertGetId(['name'=>$data['name'],'is_active'=>1,'create_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        return DB::table('project_head_subheads')->insertGetId(['project_id'=>$project,'head_accounting_id'=>$headId,'subhead_accounting_id'=>$child,'plot_id'=>null,'customer_id'=>null,'created_at'=>now(),'updated_at'=>now()]);
    }
    private function fail(string $message): never{throw ValidationException::withMessages(['account_id'=>$message]);}
}
