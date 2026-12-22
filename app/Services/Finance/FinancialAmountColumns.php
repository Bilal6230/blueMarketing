<?php

namespace App\Services\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Only physical-schema compatibility boundary. A caller must declare the
 * documented legacy convention; canonical storage always uses the same names. */
final class FinancialAmountColumns
{
    public const PHYSICAL_NAMES=['debit','credit','amount_in','amount_out'];

    public static function allPhysicalNames(): array
    { return self::PHYSICAL_NAMES; }

    private static ?\WeakMap $schemaCache=null;

    public static function forgetSchema(): void { self::$schemaCache=null; }

    public static function columns(string $table, bool $legacyDebitFirst): array
    {
        if (!in_array($table, FinancialDirectionSchemaPreflight::TABLES, true)) {
            throw new \InvalidArgumentException('INVALID_FINANCIAL_AMOUNT_TABLE');
        }
        // Cache metadata on the active DB connection, not on global table names.
        // The schema migration clears this cache after every DDL boundary.
        $connection=\Illuminate\Support\Facades\DB::connection();
        self::$schemaCache??=new \WeakMap();
        $tables=self::$schemaCache[$connection]??[];
        if(!isset($tables[$table])){
            $tables[$table]=Schema::getColumnListing($table);
            self::$schemaCache[$connection]=$tables;
        }
        return self::resolve($tables[$table], $legacyDebitFirst);
    }

    public static function resolve(array $names, bool $legacyDebitFirst): array
    {
        $legacy = in_array('amount_in', $names, true) && in_array('amount_out', $names, true);
        $canonical = in_array('debit', $names, true) && in_array('credit', $names, true);
        $legacyAny = in_array('amount_in', $names, true) || in_array('amount_out', $names, true);
        $canonicalAny = in_array('debit', $names, true) || in_array('credit', $names, true);
        if ($canonical && !$legacyAny) return ['debit'=>'debit','credit'=>'credit'];
        if ($legacy && !$canonicalAny) return $legacyDebitFirst
            ? ['debit'=>'amount_in','credit'=>'amount_out'] : ['debit'=>'amount_out','credit'=>'amount_in'];
        throw new \DomainException('FINANCIAL_AMOUNT_SCHEMA_AMBIGUOUS');
    }

    public static function amounts(string $table,bool $legacyDebitFirst,mixed $debit,mixed $credit): array
    {
        $columns=self::columns($table,$legacyDebitFirst);
        return [$columns['debit']=>$debit,$columns['credit']=>$credit];
    }

    public static function read(object $row,bool $legacyDebitFirst): array
    {
        $attributes=$row instanceof Model?$row->getAttributes():get_object_vars($row);
        $columns=self::resolve(array_keys($attributes),$legacyDebitFirst);
        return ['debit'=>$attributes[$columns['debit']],'credit'=>$attributes[$columns['credit']]];
    }

    public static function select(string $table,string $alias,bool $legacyDebitFirst): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D',$alias)) throw new \InvalidArgumentException('INVALID_FINANCIAL_AMOUNT_ALIAS');
        return array_map(static fn(string $column):string=>$alias.'.'.$column,array_values(self::columns($table,$legacyDebitFirst)));
    }

    public static function debit(object $row,bool $legacyDebitFirst): mixed
    { return self::read($row,$legacyDebitFirst)['debit']; }
    public static function credit(object $row,bool $legacyDebitFirst): mixed
    { return self::read($row,$legacyDebitFirst)['credit']; }

    /** Customer source custody has a separately documented polarity per series.
     * Original PPR and EC are debit-first; CR/receipts and DR/payments use
     * the older credit-first party source storage. No unknown type is guessed. */
    public static function sourceDebitFirst(string $series): bool
    {
        return match($series){
            'PPR','EC','Bo'=>true,
            'CR','CP','DR','CCR','CDR','BOR','BOP','ECP'=>false,
            default=>throw new \DomainException('UNCLASSIFIED_FINANCIAL_SOURCE_DIRECTION'),
        };
    }

    public static function customerSource(object $source): array
    { return self::read($source,self::sourceDebitFirst((string)$source->transaction_type)); }

    public static function customerAmounts(string $series,mixed $debit,mixed $credit): array
    { return self::amounts('customer_ledger',self::sourceDebitFirst($series),$debit,$credit); }

    /** Preserve immutable hashes created before the rename, not DB/API keys. */
    public static function historicalFingerprintAmounts(string $series,mixed $debit,mixed $credit): array
    {
        return self::sourceDebitFirst($series)?['amount_in'=>$debit,'amount_out'=>$credit]:['amount_in'=>$credit,'amount_out'=>$debit];
    }

    /** Exact one-side correction token, preserving already-reviewed legacy
     * snapshot fingerprints. A token from one layout cannot update another. */
    public static function sideToken(object $row): string
    {
        $raw=$row instanceof Model?$row->getAttributes():get_object_vars($row);
        $columns=self::resolve(array_keys($raw),true);
        $debit=(float)$raw[$columns['debit']]; $credit=(float)$raw[$columns['credit']];
        if (($debit>0)===($credit>0)) throw new \DomainException('FINANCIAL_CORRECTION_SIDE_AMBIGUOUS');
        if ($columns['debit']==='debit') return $debit>0?'debit':'credit';
        return $debit>0?'in':'out';
    }

    public static function updateSide(string $table,string $side,mixed $amount): array
    {
        $columns=self::columns($table,true);
        $tokens=$columns['debit']==='debit'?['debit','credit']:['in','out'];
        if (!in_array($side,$tokens,true)) throw new \DomainException('FINANCIAL_CORRECTION_SIDE_LAYOUT_MISMATCH');
        return [$columns['debit']=>$side===$tokens[0]?$amount:0,$columns['credit']=>$side===$tokens[1]?$amount:0];
    }

    public static function snapshotPhysicalAmounts(object $row): array
    {
        $raw=$row instanceof Model?$row->getAttributes():get_object_vars($row);
        $columns=self::resolve(array_keys($raw),true);
        return [$columns['debit']=>(string)$raw[$columns['debit']],$columns['credit']=>(string)$raw[$columns['credit']]];
    }

    public static function sourceMagnitudeSql(string $alias='customer_ledger'): string
    { return self::magnitudeSql('customer_ledger',$alias); }

    public static function magnitudeSql(string $table,string $alias): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D',$alias)) throw new \InvalidArgumentException('INVALID_FINANCIAL_AMOUNT_ALIAS');
        $c=self::columns($table,false);
        $d="$alias.{$c['debit']}"; $credit="$alias.{$c['credit']}";
        return "CASE WHEN COALESCE($d,0)>=COALESCE($credit,0) THEN COALESCE($d,0) ELSE COALESCE($credit,0) END";
    }

    public static function sourceMagnitude(object $row): string
    {
        // Source documents may retain business-specific historic sides. For a
        // displayed gross amount only, magnitude is independent of polarity.
        $values=self::read($row,true);
        $money=new OriginalLedgerReport();
        $debit=$money->money($values['debit']??'0'); $credit=$money->money($values['credit']??'0');
        return bccomp($debit,$credit,2)>=0?$debit:$credit;
    }
    public static function normalizeReceiptRequest(\Illuminate\Http\Request $request): void
    {
        if (!$request->has('amount') && $request->has('amount_out')) {
            $request->merge(['amount'=>$request->input('amount_out')]);
        }
    }

    public static function bookingBalanceDelta(object $row): string
    {
        $series=(string)$row->transaction_type;
        $first=match($series){
            'Bo'=>!str_starts_with((string)$row->description,'Plot Transfer '),
            default=>self::sourceDebitFirst($series),
        };
        $values=self::read($row,$first);
        return bcsub((string)$values['debit'],(string)$values['credit'],2);
    }
    public static function snapshotMagnitude(array $snapshot): float
    {
        return max((float)($snapshot['debit']??$snapshot['amount_out']??0),(float)($snapshot['credit']??$snapshot['amount_in']??0));
    }

    public static function normalizeSourceChanges(string $series,array $changes): array
    {
        if (!array_intersect(array_keys($changes),self::allPhysicalNames())) return $changes;
        $canonical=self::read((object)$changes,self::sourceDebitFirst($series));
        foreach(self::allPhysicalNames() as $key) unset($changes[$key]);
        return array_merge($changes,self::customerAmounts($series,$canonical['debit'],$canonical['credit']));
    }

    public static function sourceSumsSql(bool $legacyDebitFirst): string
    {
        $c=self::columns('customer_ledger',$legacyDebitFirst);
        return "COALESCE(SUM({$c['debit']}),0) AS total_debit, COALESCE(SUM({$c['credit']}),0) AS total_credit";
    }
    /** Old persisted approvals are evidence, not live column names. Translate
     * only the known voucher snapshot shape and reject conflicting fields. */
    public static function normalizeVoucherSnapshot(array $snapshot): array
    {
        $map=['amount_in'=>'credit','amount_out'=>'debit','counter_amount_in'=>'counter_credit','counter_amount_out'=>'counter_debit'];
        $result=[];
        foreach($snapshot as $key=>$value){
            $target=$map[$key]??$key;
            if(array_key_exists($target,$result)) throw new \DomainException('AMBIGUOUS_VOUCHER_SNAPSHOT');
            if($key==='ledger_evidence'&&is_array($value)){
                $value=array_map(function(array $leg): array {
                    $normalized=[];
                    foreach($leg as $k=>$v){
                        $name=match($k){'in'=>'debit','out'=>'credit',default=>$k};
                        if(array_key_exists($name,$normalized)) throw new \DomainException('AMBIGUOUS_LEDGER_SNAPSHOT');
                        $normalized[$name]=$v;
                    }
                    return $normalized;
                },$value);
            }
            $result[$target]=$value;
        }
        return $result;
    }
    public static function historicalReceiptColumn(): string { return 'amount_out'; }
}
