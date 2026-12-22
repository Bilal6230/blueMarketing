<?php

use App\Services\Finance\FinancialDirectionSchemaPreflight;
use App\Services\Finance\FinancialAmountColumns;
use App\Services\Finance\FinancialDirectionDataMigration;
use Illuminate\Support\Facades\DB;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ACC-M01: explicit guarded migration, including populated databases.
// A sealed checkpoint preserves exact legacy and target values across MySQL DDL.
return new class extends Migration
{
    private const TABLES = ['ledgers', 'customer_ledger', 'draft_ledgers'];

    public function up(): void
    {
        $preflight = app(FinancialDirectionSchemaPreflight::class);
        $preflight->assertSourceConverted(base_path());
        $conversion=app(FinancialDirectionDataMigration::class);
        $hasPlan=$conversion->prepare();
        if(!$hasPlan && collect($preflight->tables())->every(fn($table)=>$table['state']==='canonical')) return;
        $this->rename(['amount_in' => 'credit', 'amount_out' => 'debit'], $hasPlan?$conversion:null);
        $conversion->finish();
    }

    public function down(): void
    {
        app(FinancialDirectionSchemaPreflight::class)->assertEmptyAndUnambiguous();
        $this->rename(['credit' => 'amount_in', 'debit' => 'amount_out']);
    }

    private function rename(array $columns, ?FinancialDirectionDataMigration $conversion=null): void
    {
        // Preflight all tables before any MySQL DDL (which implicitly commits).
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("Missing financial table: {$table}");
            }
            foreach ($columns as $from => $to) {
                if (Schema::hasColumn($table, $from) === Schema::hasColumn($table, $to)) {
                    throw new RuntimeException("Ambiguous financial schema: {$table}.{$from}/{$to}");
                }
            }
        }

        $mysql=in_array(DB::getDriverName(),['mysql','mariadb'],true);
        if($mysql) $this->assertKnownAuditTriggers();
        try {
            if($mysql) $this->dropAuditTriggers();
            foreach (self::TABLES as $table) {
                foreach ($columns as $from => $to) {
                    // Each DDL is restartable; populated data is protected by the sealed checkpoint.
                    if (Schema::hasColumn($table, $from)) {
                        Schema::table($table, function (Blueprint $blueprint) use ($from, $to): void {
                            $blueprint->renameColumn($from, $to);
                        });
                    }
                }
            }
            if($conversion) $conversion->apply();
        } finally {
            FinancialAmountColumns::forgetSchema();
            if($mysql) $this->restoreAuditTriggers();
        }
    }

    private function assertKnownAuditTriggers(): void
    {
        if(!Schema::hasTable('activity_audit_impacts')) throw new RuntimeException('Activity audit table required before finance rename.');
        $actual=DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::getDatabaseName())
            ->whereIn('EVENT_OBJECT_TABLE',self::TABLES)->pluck('TRIGGER_NAME')->all();
        $known=[];
        foreach(['ledgers','customer_ledger'] as $table) foreach(['ai','au','ad'] as $suffix) $known[]='bm_audit_'.$table.'_'.$suffix;
        if(array_diff($actual,$known)) throw new RuntimeException('Unreviewed triggers on financial tables; rename refused.');
    }

    private function dropAuditTriggers(): void
    {
        foreach(['ledgers','customer_ledger'] as $table) foreach(['ai','au','ad'] as $suffix)
            DB::unprepared('DROP TRIGGER IF EXISTS `bm_audit_'.$table.'_'.$suffix.'`');
    }

    private function restoreAuditTriggers(): void
    {
        // Same safe-field contract as the original JV/GL audit migration,
        // but scoped to the two affected tables. Historical audit JSON stays immutable.
        $safe=['id','project_id','booking_id','plot_id','customer_id','journal_voucher_id','journal_voucher_detail_id',
            'customer_ledger_id','project_head_subheads_id','account_id','type_id','type','voucher_number','status','is_active','is_approve',
            'date','booking_date','deleted_at','total_debit','total_credit','amount','total_price','posted_at','updated_at','voucher_series',
            'created_by','updated_by','create_by','update_by','posting_batch_id','posting_line_id','project_head_subhead_id',
            'source_kind','source_id','source_type','reversal_of_batch_id',...FinancialAmountColumns::PHYSICAL_NAMES];
        foreach(['ledgers','customer_ledger'] as $table){
            $fields=array_values(array_intersect(Schema::getColumnListing($table),$safe));
            if(!in_array('id',$fields,true))throw new RuntimeException('Financial audit row identity missing: '.$table);
            $json=static function(string $side)use($fields):string{
                $pairs=[];foreach($fields as $field){$pairs[]="'".$field."'";$pairs[]=$side.'.`'.$field.'`';}
                return 'JSON_OBJECT('.implode(', ',$pairs).')';
            };
            foreach(['INSERT'=>'ai','UPDATE'=>'au','DELETE'=>'ad'] as $action=>$suffix){
                $trigger='bm_audit_'.$table.'_'.$suffix;
                DB::unprepared('DROP TRIGGER IF EXISTS `'.$trigger.'`');
                $before=$action==='INSERT'?'NULL':$json('OLD');
                $after=$action==='DELETE'?'NULL':$json('NEW');
                $side=$action==='DELETE'?'OLD':'NEW';
                DB::unprepared("CREATE TRIGGER `{$trigger}` AFTER {$action} ON `{$table}`
                    FOR EACH ROW BEGIN
                        IF @activity_audit_token IS NOT NULL AND @activity_audit_token <> '' THEN
                            INSERT INTO activity_audit_impacts (activity_audit_id,request_token,table_name,operation,record_id,capture_type,before_values,after_values,statement_count,created_at)
                            VALUES (NULL,@activity_audit_token,'{$table}','{$action}',CAST({$side}.`id` AS CHAR),'db_trigger_row',{$before},{$after},1,NOW());
                        END IF;
                    END");
            }
        }
    }
};
