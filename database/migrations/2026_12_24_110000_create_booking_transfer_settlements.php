<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('booking_transfer_settlements', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('booking_id');
            $t->unsignedBigInteger('transfer_number');
            $t->unsignedBigInteger('transfer_voucher_id')->unique();
            $t->unsignedBigInteger('adjustment_voucher_id')->nullable()->unique();
            $t->unsignedBigInteger('old_customer_id');
            $t->unsignedBigInteger('new_customer_id');
            $t->unsignedBigInteger('old_account_id');
            $t->unsignedBigInteger('new_account_id');
            $t->string('mode', 10);
            $t->date('transfer_date');
            $t->decimal('shift_amount', 15, 2);
            $t->decimal('refund_amount', 15, 2);
            $t->string('refund_method', 10)->nullable();
            $t->date('refund_due_date')->nullable();
            $t->string('fee_method', 12)->nullable();
            $t->string('affidavit_number', 100)->nullable();
            $t->date('affidavit_date')->nullable();
            $t->string('affidavit_path')->nullable();
            $t->boolean('original_slips_received')->default(false);
            $t->json('source_receipts');
            $t->string('extra_charge_policy', 10);
            $t->text('note')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['project_id','transfer_number'], 'transfer_settlement_number');
            $t->index(['project_id','booking_id','id'], 'transfer_settlement_booking');
            $t->index(['project_id','old_account_id'], 'transfer_settlement_refund');
        });
        Schema::create('booking_transfer_receipt_links', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('settlement_id');
            $t->unsignedBigInteger('customer_ledger_id');
            $t->decimal('shifted_amount',15,2);
            $t->timestamps();
            $t->unique(['settlement_id','customer_ledger_id'],'transfer_receipt_identity');
            $t->index(['project_id','customer_ledger_id'],'transfer_receipt_source');
        });
        Schema::create('booking_transfer_charge_links', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('booking_id');
            $t->unsignedBigInteger('settlement_id');
            $t->unsignedBigInteger('old_charge_id')->unique();
            $t->unsignedBigInteger('new_charge_id')->unique();
            $t->decimal('amount',15,2);
            $t->timestamps();
            $t->index(['project_id','booking_id'], 'transfer_charge_booking');
        });
    }
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('booking_transfer_settlements')->exists()) {
            throw new \RuntimeException('Transfer settlement history must not be removed; use a reviewed reversal.');
        }
        Schema::dropIfExists('booking_transfer_receipt_links');
        Schema::dropIfExists('booking_transfer_charge_links');
        Schema::dropIfExists('booking_transfer_settlements');
    }
};
