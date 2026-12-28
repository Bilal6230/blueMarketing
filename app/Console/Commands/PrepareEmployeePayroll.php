<?php
namespace App\Console\Commands;
use App\Http\Controllers\EmployeePayrollPreviewController;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class PrepareEmployeePayroll extends Command
{
    protected $signature='payroll:prepare-month';
    protected $description='Prepare previous closed month candidate salary sheets for opted-in projects';
    public function handle(EmployeePayrollPreviewController $payroll):int
    {
        foreach(['settings','projects','employee_profiles','employee_employment_revisions','employee_attendance_records',
            'employee_payroll_runs','employee_payroll_run_items','employee_payroll_run_audits']as $table)
            if(!Schema::hasTable($table)){$this->warn('Payroll storage unavailable. No sheets prepared.');return self::SUCCESS;}
        $month=CarbonImmutable::today()->startOfMonth()->subMonth();$created=0;$errors=0;
        foreach(DB::table('projects')->where('is_active',1)->whereNull('deleted_at')->select('id')->lazyById(100)as $project){
            try{if($payroll->prepareAutomatic((int)$project->id,$month))$created++;}
            catch(\Throwable){$this->warn('Payroll preparation requires review in project '.(int)$project->id.'.');$errors++;}
        }
        $this->info("Pending salary sheets prepared: {$created}. Projects requiring system review: {$errors}.");
        return $errors?self::FAILURE:self::SUCCESS;
    }
}
