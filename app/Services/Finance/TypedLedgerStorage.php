<?php

namespace App\Services\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Persistence boundary for provably typed ledger mirrors (JV/SV/CV and rows
 * owned by an exact finance_posting_lines FK). The existing database stores
 * these legs debit-first, unlike the native cash voucher storage convention.
 * Never use this class on a native customer/cash voucher merely by type/id.
 */
final class TypedLedgerStorage
{
    /** @return array{debit:string,credit:string} */
    public static function columns(): array
    {
        return self::resolveColumns(Schema::getColumnListing('ledgers'));
    }

    /** @param list<string> $columns @return array{debit:string,credit:string} */
    private static function resolveColumns(array $columns): array
    {
        $hasLegacyDebit = in_array('amount_in', $columns, true);
        $hasLegacyCredit = in_array('amount_out', $columns, true);
        $hasDebit = in_array('debit', $columns, true);
        $hasCredit = in_array('credit', $columns, true);
        if ($hasLegacyDebit && $hasLegacyCredit && !$hasDebit && !$hasCredit) {
            return ['debit' => 'amount_in', 'credit' => 'amount_out'];
        }
        if ($hasDebit && $hasCredit && !$hasLegacyDebit && !$hasLegacyCredit) {
            return ['debit' => 'debit', 'credit' => 'credit'];
        }
        throw new \DomainException('TYPED_LEDGER_AMOUNT_SCHEMA_AMBIGUOUS');
    }

    /** @return array<string,mixed> */
    public static function amounts(mixed $debit, mixed $credit): array
    {
        $columns = self::columns();
        return [$columns['debit'] => $debit, $columns['credit'] => $credit];
    }

    /** @return array{debit:mixed,credit:mixed} */
    public static function read(object $row): array
    {
        $attributes = $row instanceof Model ? $row->getAttributes() : get_object_vars($row);
        $columns = self::resolveColumns(array_keys($attributes));
        return ['debit' => $attributes[$columns['debit']], 'credit' => $attributes[$columns['credit']]];
    }

    public static function debit(object $row): mixed
    {
        return self::read($row)['debit'];
    }

    public static function credit(object $row): mixed
    {
        return self::read($row)['credit'];
    }

    /** Names for an explicit SELECT that will subsequently be read by this boundary. */
    public static function select(string $alias): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $alias)) {
            throw new \InvalidArgumentException('Invalid ledger table alias.');
        }
        return array_map(static fn (string $column): string => $alias.'.'.$column, array_values(self::columns()));
    }
}
