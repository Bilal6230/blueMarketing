<?php

namespace App\Console\Commands;

use App\Support\Crm\LegacyIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Dry-run only: identity links are not written or inferred from shared contacts. */
final class CrmIdentityPreview extends Command
{
    protected $signature = 'crm:identity-preview';
    protected $description = 'Preview legacy identity candidates and unassigned CRM inventory without writes';

    public function handle(): int
    {
        if (!app()->environment('local', 'testing')) {
            $this->error('Use a local or isolated testing database.');
            return self::FAILURE;
        }
        $db = DB::connection();
        $schema = $db->getSchemaBuilder();
        foreach ([
            'leads'=>['id','project_id','phone_number','mobile_number','nic_number','is_active','deleted_at'],
            'lead_user'=>['lead_id','user_id','deleted_at'],
            'users'=>['id','project_id','status_id','deleted_at'],
            'projects'=>['id','is_active','deleted_at'],
        ] as $table=>$columns) {
            if (!$schema->hasColumns($table,$columns)) {
                $this->error('Missing identity schema: '.$table);
                return self::FAILURE;
            }
        }
        $phones = []; $cnics = []; $review = []; $invalid = 0; $total = 0;
        foreach ($db->table('leads')->select('id','phone_number','mobile_number','nic_number','project_id')->lazyById(1000) as $lead) {
            $total++;
            foreach ([$lead->phone_number,$lead->mobile_number] as $raw) {
                if (trim((string)$raw) === '') continue;
                $key = LegacyIdentity::mobile((string)$raw);
                if ($key === null) { $invalid++; continue; }
                $phones[$key][(int)$lead->id] = $lead->project_id;
            }
            $key = LegacyIdentity::cnic($lead->nic_number);
            if ($key !== null) $cnics[$key][(int)$lead->id] = $lead->project_id;
        }
        $summary = [];
        foreach (['Normalized mobile'=>$phones,'Formatted CNIC'=>$cnics] as $label=>$groups) {
            $duplicates = 0; $crossProject = 0;
            foreach ($groups as $members) {
                if (count($members)<2) continue;
                $duplicates++;
                if (count(array_unique(array_map(fn ($p)=>$p===null?'missing':(string)$p,$members)))>1) $crossProject++;
                foreach (array_keys($members) as $id) $review[$id]=true;
            }
            $summary[] = [$label.' duplicate groups',$duplicates];
            $summary[] = [$label.' cross-project/missing-project groups',$crossProject];
        }
        $active = $db->table('leads as l')->where('l.is_active',1)->whereNull('l.deleted_at');
        $unassigned = (clone $active)->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('lead_user as a')->join('users as u','u.id','=','a.user_id')
                ->whereColumn('a.lead_id','l.id')->whereNull('a.deleted_at')->whereNull('u.deleted_at')
                ->where('u.status_id',1)->whereColumn('u.project_id','l.project_id');
        })->count();
        $this->table(['Identity preview (aggregate only)','Count'],array_merge([
            ['Legacy identity anchors',$total],
            ['Active unarchived leads',(clone $active)->count()],
            ['Active leads without active same-project employee assignment',$unassigned],
            ['Active projects',$db->table('projects')->where('is_active',1)->whereNull('deleted_at')->count()],
            ['Active users',$db->table('users')->where('status_id',1)->whereNull('deleted_at')->count()],
            ['Nonempty unsupported mobile field values',$invalid],
        ],$summary,[
            ['Distinct duplicate-candidate lead IDs',count($review)],
            ['Automatically merged or linked',0],
        ]));
        $this->info('Dry run only. Every legacy lead remains its own identity anchor until authorized review.');
        return self::SUCCESS;
    }
}
