<?php

namespace App\Services\Finance;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Populated-schema conversion using a sealed, restartable row plan.
 * The plan is a migration checkpoint, not a new posting source. No balance is
 * recalculated with floating point, and no IDs, source links or timestamps change.
 */
final class FinancialDirectionDataMigration
{
    public const PLAN = 'finance_direction_conversion_plan';
    private const SEAL = '__sealed';

    /** Read-only classification inventory; throws on an unsafe or ambiguous layout. */
    public function inspect(): array
    {
        FinancialAmountColumns::forgetSchema();
        $tables=app(FinancialDirectionSchemaPreflight::class)->tables();
        foreach($tables as $name=>$table){
            if(!in_array($table['state'],['legacy','canonical','interrupted'],true)){
                throw new \RuntimeException("Financial direction schema missing or ambiguous: {$name}");
            }
        }
        $populated=collect($tables)->contains(fn($table)=>$table['rows']>0);
        $allCanonical=collect($tables)->every(fn($table)=>$table['state']==='canonical');
        if(Schema::hasTable(self::PLAN)){
            if(!$this->isSealed()){
                // A crash before sealing cannot have changed the business schema.
                if($populated && !collect($tables)->every(fn($table)=>$table['state']==='legacy')){
                    throw new \RuntimeException('Unsealed conversion checkpoint with a changed schema; restore the database backup.');
                }
            }else{
                $this->assertNoPendingBankCorrections();
                $this->verifyCheckpoint($tables);
                return ['canonical'=>false,'migration_ready'=>true,'resuming'=>true,'rows'=>$this->planCounts()];
            }
        }
        if($allCanonical) return ['canonical'=>true,'migration_ready'=>false,'resuming'=>false,'rows'=>[]];
        if(!$populated) return ['canonical'=>false,'migration_ready'=>true,'resuming'=>false,'rows'=>[]];
        if(!collect($tables)->every(fn($table)=>$table['state']==='legacy')){
            throw new \RuntimeException('Populated mixed or interrupted financial schema has no sealed conversion checkpoint.');
        }
        $this->assertNoPendingBankCorrections();
        $summary=[];
        foreach(FinancialDirectionSchemaPreflight::TABLES as $name){
            $summary[$name]=['rows'=>0,'swapped'=>0];
            $this->eachLegacyRow($name,function(array $record)use(&$summary,$name):void{
                $summary[$name]['rows']++;
                if($record['legacy_first']!==$record['target_credit'] || $record['legacy_second']!==$record['target_debit']){
                    $summary[$name]['swapped']++;
                }
            });
            if($summary[$name]['rows']!==$tables[$name]['rows']) throw new \RuntimeException("Financial row count changed while reading {$name}.");
        }
        return ['canonical'=>false,'migration_ready'=>true,'resuming'=>false,'rows'=>$summary];
    }

    /** Create and seal the complete plan before the first amount-column DDL. */
    public function prepare(): bool
    {
        $inspection=$this->inspect();
        if($inspection['canonical']) return false;
        if($inspection['resuming']){
            $this->requireMaintenance();
            return true;
        }
        if(!collect($inspection['rows'])->sum('rows')) return false;
        $this->requireMaintenance();
        if(!Schema::hasTable(self::PLAN)){
            Schema::create(self::PLAN,function(Blueprint $table):void{
                $table->string('source_table',32);
                $table->unsignedBigInteger('row_id');
                foreach(['legacy_first','legacy_second','target_debit','target_credit'] as $field){
                    // Store exact normalized decimal strings, including NULL, so
                    // the checkpoint itself cannot round historical amounts.
                    $table->string($field,80)->nullable();
                }
                $table->primary(['source_table','row_id']);
            });
        }
        DB::transaction(function():void{
            if($this->isSealed()) throw new \RuntimeException('Another financial direction conversion already sealed this checkpoint.');
            DB::table(self::PLAN)->delete(); // only an unsealed, untouched checkpoint
            foreach(FinancialDirectionSchemaPreflight::TABLES as $name){
                $batch=[];
                $this->eachLegacyRow($name,function(array $record)use(&$batch):void{
                    $batch[]=$record;
                    if(count($batch)>=200){DB::table(self::PLAN)->insert($batch);$batch=[];}
                });
                if($batch!==[]) DB::table(self::PLAN)->insert($batch);
            }
            $this->verifyCheckpoint(app(FinancialDirectionSchemaPreflight::class)->tables());
            DB::table(self::PLAN)->insert(['source_table'=>self::SEAL,'row_id'=>0]);
        });
        return true;
    }

    private function requireMaintenance(): void
    {
        if(!app()->environment('testing') && !app()->isDownForMaintenance()){
            throw new \RuntimeException('Stop workers and run php artisan down before converting a populated financial database.');
        }
    }

    private function assertNoPendingBankCorrections(): void
    {
        // These requests sign layout-specific row evidence. Renaming the
        // columns while approval is pending would invalidate the signature.
        if(Schema::hasTable('finance_bank_correction_requests') &&
            DB::table('finance_bank_correction_requests')->where('status','pending')->exists()){
            throw new \RuntimeException('Resolve pending bank correction requests before the financial direction migration.');
        }
    }

    private function isSealed(): bool
    {
        return DB::table(self::PLAN)->where('source_table',self::SEAL)->where('row_id',0)->exists();
    }

    private function planCounts(): array
    {
        $summary=[];
        foreach(FinancialDirectionSchemaPreflight::TABLES as $name){
            $summary[$name]=['rows'=>0,'swapped'=>0];
            DB::table(self::PLAN)->where('source_table',$name)->chunkById(500,function($rows)use(&$summary,$name):void{
                foreach($rows as $row){
                    $summary[$name]['rows']++;
                    if($row->legacy_first!==$row->target_credit || $row->legacy_second!==$row->target_debit) $summary[$name]['swapped']++;
                }
            },'row_id');
        }
        return $summary;
    }

    private function eachLegacyRow(string $name, callable $consumer): void
    {
        if(!DB::table($name)->exists()) return;
        if($name==='ledgers'){
            // Match the exact pre-rename live ledger projection (including
            // native voucher families, dealer exceptions and typed FK parity).
            $direction=CanonicalLedgerProjection::expressions('ledgers');
            $query=DB::table('ledgers')->select(['id','amount_in','amount_out'])
                ->selectRaw("{$direction['debit']} AS target_debit, {$direction['credit']} AS target_credit");
            $query->chunkById(500,function($rows)use($consumer):void{
                $typed=collect();
                if(Schema::hasTable('finance_posting_lines') &&
                    Schema::hasColumns('finance_posting_lines',['legacy_ledger_id','debit','credit'])){
                    $typed=DB::table('finance_posting_lines')->whereIn('legacy_ledger_id',$rows->pluck('id'))
                        ->get(['legacy_ledger_id','debit','credit'])->groupBy('legacy_ledger_id');
                }
                foreach($rows as $row){
                    $record=$this->record('ledgers',$row,$row->target_debit,$row->target_credit);
                    $lines=$typed->get($row->id);
                    if($lines && ($lines->count()!==1 || $this->decimal($lines->first()->debit)!==$record['target_debit'] ||
                        $this->decimal($lines->first()->credit)!==$record['target_credit'])){
                        throw new \RuntimeException("Typed ledger direction mismatch on ledger {$row->id}; migration refused.");
                    }
                    $consumer($record);
                }
            },'id');
            return;
        }
        DB::table($name)->chunkById(500,function($rows)use($consumer,$name):void{
            foreach($rows as $row){
                $debitFirst=$name==='customer_ledger' && $this->customerDebitFirst($row);
                $consumer($this->record($name,$row,
                    $debitFirst?$row->amount_in:$row->amount_out,
                    $debitFirst?$row->amount_out:$row->amount_in));
            }
        },'id');
    }

    private function customerDebitFirst(object $row): bool
    {
        $series=strtoupper((string)($row->transaction_type??''));
        $reference=(string)($row->reference??'');
        // Booking principal and transfer sides have separately proven writers.
        if($series==='BO') return !str_starts_with((string)($row->description??''),'Plot Transfer ');
        if($series==='CR' && str_starts_with($reference,'DA-CANCEL-')) return true;
        // Native stock source rows use the typed debit-first convention.
        if($series==='JV' && (str_starts_with($reference,'STOCK-ENTRY:') || str_starts_with($reference,'STOCK-BILL:'))) return true;
        if(in_array($series,['PPR','EC','CR','CP','DR','CCR','CDR','BOR','BOP','ECP'],true)){
            return FinancialAmountColumns::sourceDebitFirst($series);
        }
        // Direction is immaterial only when both physical amounts are zero/null.
        if(in_array($this->decimal($row->amount_in),[null,'0.00'],true) &&
            in_array($this->decimal($row->amount_out),[null,'0.00'],true)) return false;
        throw new \RuntimeException("Unclassified customer ledger source {$row->id} ({$series}); migration refused.");
    }

    private function record(string $name,object $row,mixed $debit,mixed $credit): array
    {
        return ['source_table'=>$name,'row_id'=>$row->id,
            'legacy_first'=>$this->decimal($row->amount_in),'legacy_second'=>$this->decimal($row->amount_out),
            'target_debit'=>$this->decimal($debit),'target_credit'=>$this->decimal($credit)];
    }

    private function decimal(mixed $value): ?string
    {
        if($value===null) return null;
        $value=(string)$value;
        if(!preg_match('/^-?\d+(?:\.\d{1,2})?$/D',$value)) throw new \RuntimeException('Unsupported financial decimal precision; migration refused.');
        return bcadd($value,'0',2);
    }

    /** Check every ID/amount before any rename and on retries. */
    private function verifyCheckpoint(array $tables,bool $lock=false): void
    {
        foreach($tables as $name=>$state){
            $count=DB::table(self::PLAN)->where('source_table',$name)->count();
            if($count!==$state['rows']) throw new \RuntimeException("Financial checkpoint row count mismatch: {$name}");
            $first=Schema::hasColumn($name,'amount_in')?'amount_in':'credit';
            $second=Schema::hasColumn($name,'amount_out')?'amount_out':'debit';
            DB::table(self::PLAN)->where('source_table',$name)->chunkById(500,function($plan)use($name,$first,$second,$state,$lock):void{
                $actual=DB::table($name)->whereIn('id',$plan->pluck('row_id'))->when($lock,fn($query)=>$query->lockForUpdate())->get(['id',$first,$second])->keyBy('id');
                foreach($plan as $expected){
                    $row=$actual->get($expected->row_id);
                    if(!$row) throw new \RuntimeException("Financial checkpoint row missing: {$name} #{$expected->row_id}");
                    $pair=[$this->decimal($row->$first),$this->decimal($row->$second)];
                    $original=[$expected->legacy_first,$expected->legacy_second];
                    $target=[$expected->target_credit,$expected->target_debit];
                    if($pair!==$original && ($state['state']!=='canonical' || $pair!==$target)){
                        throw new \RuntimeException("Financial checkpoint amount changed: {$name} #{$expected->row_id}");
                    }
                }
            },'row_id');
        }
    }

    /** Only after all financial columns have their final names, apply the plan once. */
    public function apply(): void
    {
        $tables=app(FinancialDirectionSchemaPreflight::class)->tables();
        if(!collect($tables)->every(fn($table)=>$table['state']==='canonical')) throw new \RuntimeException('Financial schema conversion is incomplete.');
        if(!$this->isSealed()) throw new \RuntimeException('Financial conversion checkpoint was not sealed.');
        DB::transaction(function()use($tables):void{
            $this->verifyCheckpoint($tables,true);
            foreach(FinancialDirectionSchemaPreflight::TABLES as $name){
                $hasUpdatedAt=Schema::hasColumn($name,'updated_at');
                DB::table(self::PLAN)->where('source_table',$name)->chunkById(500,function($plan)use($name,$hasUpdatedAt):void{
                    foreach($plan as $record){
                        $values=['debit'=>$record->target_debit,'credit'=>$record->target_credit];
                        // MySQL can define ON UPDATE timestamps. The migration
                        // changes only physical amount representation.
                        if($hasUpdatedAt) $values['updated_at']=DB::raw('updated_at');
                        DB::table($name)->where('id',$record->row_id)->update($values);
                    }
                    $actual=DB::table($name)->whereIn('id',$plan->pluck('row_id'))->get(['id','debit','credit'])->keyBy('id');
                    foreach($plan as $record){
                        $row=$actual->get($record->row_id);
                        if(!$row||$this->decimal($row->debit)!==$record->target_debit||$this->decimal($row->credit)!==$record->target_credit){
                            throw new \RuntimeException("Financial direction verification failed: {$name} #{$record->row_id}");
                        }
                    }
                },'row_id');
            }
            foreach($tables as $name=>$table){
                if(DB::table($name)->count()!==$table['rows']) throw new \RuntimeException("Financial row count changed while converting {$name}.");
            }
        });
    }

    /** Only delete the recovery checkpoint after canonical verification and audit trigger restoration. */
    public function finish(): void
    {
        if(Schema::hasTable(self::PLAN)) Schema::drop(self::PLAN);
    }
}
