<?php

namespace App\Console\Commands;

use App\Support\Crm\RehearsalSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CrmRehearsal extends Command
{
    protected $signature='crm:rehearsal {mode : snapshot or compare} {file : Evidence filename, relative to storage/app/crm-rehearsal} {--confirm-isolated : Confirm isolated restored database and paused writers}';
    protected $description='Capture or compare read-only CRM migration reconciliation evidence';

    public function handle(RehearsalSnapshot $service): int
    {
        if(!app()->environment('local','testing','staging')||!$this->option('confirm-isolated')){
            $this->error('Only an isolated local/testing/staging restored database with paused writers is permitted.');
            return self::FAILURE;
        }
        $mode=$this->argument('mode');$name=$this->argument('file');
        if(!in_array($mode,['snapshot','compare'],true)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,79}\.json$/D',$name)){
            $this->error('Invalid mode or evidence filename.');return self::FAILURE;
        }
        $dir=storage_path('app/crm-rehearsal');$path=$dir.DIRECTORY_SEPARATOR.$name;
        try{
            if($mode==='compare'&&!is_file($path))throw new RuntimeException('Baseline evidence missing.');
            if($mode==='snapshot'&&file_exists($path))throw new RuntimeException('Baseline already exists; choose a new filename.');
            $db=DB::connection();
            if(!in_array($db->getDriverName(),['mysql','mariadb','sqlite'],true))throw new RuntimeException('Unsupported database driver.');
            $current=$db->transaction(fn()=>$service->capture($db,(string)config('app.key')));
            if($mode==='snapshot'){
                if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create private evidence directory.');
                $handle=fopen($path,'x');
                if(!$handle)throw new RuntimeException('Cannot create evidence file.');
                try{
                    $json=json_encode($current,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
                    if(fwrite($handle,$json)!==strlen($json))throw new RuntimeException('Incomplete evidence write.');
                }finally{fclose($handle);}
                $this->info('Baseline saved (counts and keyed fingerprints only).');return self::SUCCESS;
            }
            $baseline=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
            $changes=RehearsalSnapshot::differences($baseline,$current);
            if($changes){foreach($changes as $change)$this->warn($change);$this->error('Reconciliation differs; review before release.');return self::FAILURE;}
            $this->info('Reconciliation matched all selected table counts, IDs and protected fields.');return self::SUCCESS;
        }catch(\Throwable $e){
            $this->error($e instanceof RuntimeException&&get_class($e)===RuntimeException?$e->getMessage():'Rehearsal failed; inspect configuration and schema privately.');
            return self::FAILURE;
        }
    }
}
