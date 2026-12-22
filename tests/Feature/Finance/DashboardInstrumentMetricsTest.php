<?php

namespace Tests\Feature\Finance;

use App\Services\Dashboard\ModuleMetrics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

final class DashboardInstrumentMetricsTest extends TestCase
{
    public function test_counts_current_project_management_sources_not_linked_customer_vouchers(): void
    {
        Schema::dropAllTables();
        Schema::create('finance_cheque_intakes',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('status');$t->date('received_date');});
        Schema::create('finance_online_intakes',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('status');});
        Schema::create('finance_cheque_intake_actions',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('cheque_intake_id');$t->string('action');$t->date('action_date');});
        foreach (['received','pending_clearing','cleared','returned','rejected'] as $i=>$status) DB::table('finance_cheque_intakes')->insert(['id'=>$i+1,'project_id'=>1,'status'=>$status,'received_date'=>now()->toDateString()]);
        DB::table('finance_cheque_intakes')->insert(['id'=>6,'project_id'=>2,'status'=>'cleared','received_date'=>now()->toDateString()]);
        DB::table('finance_cheque_intake_actions')->insert([['project_id'=>1,'cheque_intake_id'=>3,'action'=>'cleared','action_date'=>now()->toDateString()],['project_id'=>1,'cheque_intake_id'=>3,'action'=>'cleared','action_date'=>now()->toDateString()],['project_id'=>2,'cheque_intake_id'=>6,'action'=>'cleared','action_date'=>now()->toDateString()]]);
        DB::table('finance_online_intakes')->insert([['project_id'=>1,'status'=>'pending'],['project_id'=>1,'status'=>'confirmed'],['project_id'=>2,'status'=>'confirmed']]);
        $result=(new ModuleMetrics())->paymentInstruments(1);
        self::assertSame(['total'=>5,'pending'=>2,'passed'=>1,'memo'=>2,'received_today'=>5,'cleared_today'=>1,'processed'=>3],$result['cheques']);
        self::assertSame(['total'=>2,'pending'=>1,'passed'=>1],$result['online']);
    }
}
