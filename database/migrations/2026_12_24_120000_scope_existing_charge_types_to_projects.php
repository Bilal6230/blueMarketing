<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('charge_types','project_ids')) {
            Schema::table('charge_types', function (Blueprint $table) {
                $table->json('project_ids')->nullable();
            });
        }
        // A historical charge type ID can have verifiable uses in several
        // projects. Preserve that ID and every evidenced membership; never
        // infer ownership from a name or expose an unattributed global type.
        DB::transaction(function (): void {
            $memberships=[];
            $add=static function (int $type, int $project) use (&$memberships): void {
                if ($type>0 && $project>0) $memberships[$type][$project]=true;
            };

            if (Schema::hasTable('finance_extra_charge_sources')) {
                DB::table('finance_extra_charge_sources as ec')
                    ->join('customer_ledger as source','source.id','=','ec.customer_ledger_id')
                    ->join('charge_types as type','type.id','=','ec.charge_type_id')
                    ->join('projects as project','project.id','=','source.project_id')
                    ->where('source.transaction_type','EC')
                    ->select('source.project_id','ec.charge_type_id')
                    ->distinct()->get()->each(fn($row)=>$add((int)$row->charge_type_id,(int)$row->project_id));
            }

            DB::table('ledgers as l')->join('customer_ledger as source','source.id','=','l.customer_ledger_id')
                ->join('project_head_subheads as account','account.id','=','l.project_head_subheads_id')
                ->join('projects as project','project.id','=','source.project_id')
                ->where('source.transaction_type','EC')->where('l.type','EC')
                ->whereColumn('source.project_id','account.project_id')
                ->select('l.id','source.project_id','l.detail')
                ->when(Schema::hasColumn('ledgers','charge_type_id'),fn($q)=>$q->addSelect('l.charge_type_id'))
                ->orderBy('l.id')->chunkById(500,function ($rows) use ($add) {
                    foreach ($rows as $row) {
                        $type = (int)($row->charge_type_id??0);
                        if (!$type && preg_match('/(?:^|\|\s*)ChargeType:([1-9][0-9]*)(?:\s*\||$)/',(string)$row->detail,$match)) {
                            $type=(int)$match[1];
                        }
                        if ($type && DB::table('charge_types')->where('id',$type)->exists()) {
                            $add($type,(int)$row->project_id);
                        }
                    }
                },'l.id','id');

            ksort($memberships,SORT_NUMERIC);
            foreach ($memberships as $type=>$projects) {
                $row=DB::table('charge_types')->where('id',$type)->lockForUpdate()->first(['project_ids']);
                if (!$row) continue;
                // Merge evidence with existing assignments if a prior migration
                // attempt added the column before all writes were completed.
                $existing=$row->project_ids===null?[]:json_decode($row->project_ids,true,512,JSON_THROW_ON_ERROR);
                if (!is_array($existing)||!array_is_list($existing)) {
                    throw new \RuntimeException('Invalid project membership for charge type '.$type.'.');
                }
                foreach ($existing as $project) {
                    if (!is_int($project)||$project<1) {
                        throw new \RuntimeException('Invalid project identity for charge type '.$type.'.');
                    }
                    $projects[$project]=true;
                }
                $ids=array_map('intval',array_keys($projects));
                sort($ids,SORT_NUMERIC);
                DB::table('charge_types')->where('id',$type)->update([
                    'project_ids'=>json_encode($ids,JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Ownership evidence must not be discarded during a rollback.
    }
};
