<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\PostedVoucherLedgerGate;
use App\Services\Finance\TypedLedgerStorage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TypedLedgerStorageTest extends TestCase
{
    public static function layouts(): array
    {
        return [
            'existing typed mirror layout' => ['amount_in', 'amount_out'],
            'canonical physical layout' => ['debit', 'credit'],
        ];
    }

    #[DataProvider('layouts')]
    public function test_typed_gate_checks_exact_canonical_amounts_with_either_schema(string $debit, string $credit): void
    {
        Schema::create('ledgers', function (Blueprint $table) use ($debit, $credit) {
            $table->id();
            $table->unsignedBigInteger('project_head_subheads_id');
            $table->decimal($debit, 12, 2);
            $table->decimal($credit, 12, 2);
            $table->boolean('is_active');
        });
        Schema::create('project_head_subheads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
        });
        Schema::create('finance_posting_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->timestamp('posted_at')->nullable();
        });
        Schema::create('finance_posting_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('posting_batch_id');
            $table->unsignedBigInteger('legacy_ledger_id')->nullable();
            $table->unsignedBigInteger('project_head_subhead_id');
            $table->decimal('debit', 12, 2);
            $table->decimal('credit', 12, 2);
        });

        DB::table('project_head_subheads')->insert([['id' => 1, 'project_id' => 1], ['id' => 2, 'project_id' => 1]]);
        DB::table('finance_posting_batches')->insert(['id' => 1, 'project_id' => 1, 'posted_at' => now()]);
        self::assertSame([$debit => '102.37', $credit => '0.00'], TypedLedgerStorage::amounts('102.37', '0.00'));
        DB::table('ledgers')->insert([
            ['id' => 1, 'project_head_subheads_id' => 1, ...TypedLedgerStorage::amounts('102.37', '0.00'), 'is_active' => 1],
            ['id' => 2, 'project_head_subheads_id' => 2, ...TypedLedgerStorage::amounts('0.00', '102.37'), 'is_active' => 1],
        ]);
        DB::table('finance_posting_lines')->insert([
            ['id' => 1, 'posting_batch_id' => 1, 'legacy_ledger_id' => 1, 'project_head_subhead_id' => 1, 'debit' => '102.37', 'credit' => '0.00'],
            ['id' => 2, 'posting_batch_id' => 1, 'legacy_ledger_id' => 2, 'project_head_subhead_id' => 2, 'debit' => '0.00', 'credit' => '102.37'],
        ]);

        PostedVoucherLedgerGate::assertLinked(1, 1);
        self::assertEquals(102.37, TypedLedgerStorage::debit(DB::table('ledgers')->find(1)));
        self::assertEquals(102.37, TypedLedgerStorage::credit(DB::table('ledgers')->find(2)));

        DB::table('ledgers')->where('id', 1)->update(TypedLedgerStorage::amounts('0.00', '102.37'));
        $this->expectExceptionMessage('POSTED_VOUCHER_LEDGER_MISMATCH');
        PostedVoucherLedgerGate::assertLinked(1, 1);
    }

    public function test_mixed_schema_is_never_guessed(): void
    {
        Schema::create('ledgers', function (Blueprint $table) {
            $table->id();
            $table->decimal('amount_in', 12, 2);
            $table->decimal('credit', 12, 2);
        });
        $this->expectExceptionMessage('TYPED_LEDGER_AMOUNT_SCHEMA_AMBIGUOUS');
        TypedLedgerStorage::amounts('10.00', '0.00');
    }
}
