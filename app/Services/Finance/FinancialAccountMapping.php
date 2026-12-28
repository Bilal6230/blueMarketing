<?php
namespace App\Services\Finance;

use App\Models\ProjectHeadSubhead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FinancialAccountMapping
{
    public const LABELS = [
        'payroll.salary_expense' => 'Employee Salary Expense Account',
        'payroll.salary_payable' => 'Employee Salary Payable Account',
        'payroll.deduction_credit' => 'Employee Salary Deduction Credit Account',
        'labour.payable' => 'Direct Labour Payable Account',
        'stock.inventory' => 'Stock Inventory Account',
        'dealer.commission_expense' => 'Dealer Commission Expense Account',
        'dealer.commission_group' => 'Dealer Commission Account Group',
        'booking.broker' => 'Booking Broker Account Group',
        'booking.old_sale' => 'Previous Buyer Account Group',
        'extra_charge.receivable' => 'Extra Charges Customer Receivable Account',
        'extra_charge.income' => 'Extra Charges Income Account',
        'extra_charge.cash' => 'Extra Charges Cash Settlement Account',
        'extra_charge.bank' => 'Extra Charges Bank Settlement Account',
        'service.receivable' => 'Service Customer Receivable Account Group',
        'service.income' => 'Service Revenue Account',
        'booking.sales' => 'Residential Property Sales Account',
        'booking.sales_commercial' => 'Commercial Property Sales Account',
        'booking.receivable' => 'Customer Booking Receivable Account',
        'booking.deduction' => 'Booking Cancellation Deduction Account',
        'booking.resale_profit' => 'Project Resale Profit/Loss Account',
        'booking.party_profit' => 'Customer Resale Profit Account',
        'booking.transfer_fee' => 'File Transfer Fee Income Account',
    ];

    // Old posted advances retain their account IDs for historical reconciliation only.
    private const RETIRED_LABELS = [
        'booking.advance' => 'Historical Booking Advance Account',
        'booking.advance_cash' => 'Historical Booking Cash Account',
    ];

    public function bookingCash(int $project, ?int $selected = null): int
    {
        $ids=DB::table('project_cash_accounts')->where('project_id',$project)
            ->where('is_active',1)->pluck('account_mapping_id');
        $accounts=$this->options($project)->whereIn('id',$ids)->lockForUpdate()->pluck('id');
        if($selected!==null){
            abort_unless($accounts->contains($selected),422,'Select an active project cash account.');
            return $selected;
        }
        abort_unless($accounts->count()===1,409,'Configure one active Project Cash Account or select the cash account for this payment.');
        return (int)$accounts->first();
    }

    public function options(int $project)
    {
        return ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
            ->whereNull('customer_id')->whereNull('plot_id');
    }

    public function values(int $project): array
    {
        if (!Schema::hasColumn('projects','financial_account_mappings')) return [];
        $raw=DB::table('projects')->where('id',$project)->value('financial_account_mappings');
        return $raw === null ? [] : json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    }

    /** Resolve the sales role from the persisted inventory type, not from labels. */
    public function bookingSale(int $project, int $plotType): int
    {
        $key = match ($plotType) {
            1 => 'booking.sales',
            2 => 'booking.sales_commercial',
            default => throw new \InvalidArgumentException('Unknown plot type for sales posting.'),
        };
        $account = $this->resolve($project, $key);
        $other = $this->values($project)[$plotType === 1 ? 'booking.sales_commercial' : 'booking.sales'] ?? null;
        abort_if($other !== null && (int) $other === $account, 409, 'Residential and commercial sales must use distinct project accounts.');
        return $account;
    }

    public function optionalHead(int $project,string $key): ?int
    {
        $id=$this->values($project)[$key] ?? null;
        return $id ? $this->options($project)->whereKey($id)->value('head_accounting_id') : null;
    }

    public function head(int $project,string $key): int
    {
        return (int)$this->options($project)->whereKey($this->resolve($project,$key))->firstOrFail()->head_accounting_id;
    }

    public function resolve(int $project,string $key): int
    {
        $label=self::LABELS[$key] ?? self::RETIRED_LABELS[$key] ?? throw new \LogicException('Unknown financial account role.');
        $id=$this->values($project)[$key] ?? null;
        $account=$id ? $this->options($project)->whereKey($id)->lockForUpdate()->first() : null;
        if (!$account) {
            $user=auth()->user();
            $canManage=isset(self::LABELS[$key]) && $user && $user->hasAnyRole(['admin','superadmin'])
                && $user->can('read setting') && $user->can('update setting')
                && (int)getSelectedTown()===$project
                && ($user->hasRole('superadmin') || (int)$user->project_id===$project);
            $message="{$label} is not configured or is inactive.";
            $headers=[];
            if($canManage){
                $message.=" Go to System Settings > Financial Account Mapping > {$label}, link an active project account, then retry the transaction.";
                $headers['X-Blue-Mapping-Settings']=route('setting.index',['tab'=>'financial-account-mapping','mapping'=>$key],false);
            }else{
                $message.=' Contact Administration to configure this account.';
            }
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(409,$message,null,$headers);
        }
        return (int)$account->id;
    }
}
