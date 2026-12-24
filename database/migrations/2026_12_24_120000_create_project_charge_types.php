<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_charge_types', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('charge_type_id')->constrained('charge_types')->restrictOnDelete();
            $table->primary(['project_id', 'charge_type_id']);
        });

        // Preserve historical charge IDs. Seed only explicit project/type evidence.
        // An unused legacy global type cannot safely be attributed to a project.
        if (Schema::hasTable('finance_extra_charge_sources')) {
            DB::table('finance_extra_charge_sources as ec')
                ->join('customer_ledger as source','source.id','=','ec.customer_ledger_id')
                ->join('charge_types as type','type.id','=','ec.charge_type_id')
                ->join('projects as project','project.id','=','source.project_id')
                ->select('source.project_id','ec.charge_type_id')
                ->distinct()->get()->each(fn ($row) => DB::table('project_charge_types')->insertOrIgnore((array)$row));
        }

        DB::table('ledgers as l')->join('customer_ledger as source','source.id','=','l.customer_ledger_id')
            ->join('project_head_subheads as account','account.id','=','l.project_head_subheads_id')
            ->join('projects as project','project.id','=','source.project_id')
            ->where('source.transaction_type','EC')->where('l.type','EC')
            ->whereColumn('source.project_id','account.project_id')
            ->select('l.id','source.project_id','l.detail')
            ->when(Schema::hasColumn('ledgers','charge_type_id'),fn($q)=>$q->addSelect('l.charge_type_id'))
            ->orderBy('l.id')->chunkById(500,function ($rows) {
                foreach ($rows as $row) {
                    $type = (int)($row->charge_type_id??0);
                    if (!$type && preg_match('/(?:^|\|\s*)ChargeType:([1-9][0-9]*)(?:\s*\||$)/',(string)$row->detail,$match)) {
                        $type=(int)$match[1];
                    }
                    if ($type && DB::table('charge_types')->where('id',$type)->exists()) {
                        DB::table('project_charge_types')->insertOrIgnore(['project_id'=>$row->project_id,'charge_type_id'=>$type]);
                    }
                }
            }, 'l.id','id');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_charge_types');
    }
};
