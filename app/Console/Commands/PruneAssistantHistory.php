<?php

namespace App\Console\Commands;

use App\Services\Assistant\AssistantHistoryRetention;
use Illuminate\Console\Command;

final class PruneAssistantHistory extends Command
{
    protected $signature='assistant:prune-history {--preview : Inspect one bounded batch without changes} {--batch=200 : Maximum records per cleanup stage (1-500)}';
    protected $description='Remove expired private chat history and compact finalized provider usage';

    public function handle(AssistantHistoryRetention $retention): int
    {
        $batch=$this->option('batch');
        if(!preg_match('/^[1-9][0-9]*$/D',(string)$batch)||(int)$batch>500){$this->error('Batch must be 1-500.');return self::FAILURE;}
        $r=$retention->run((bool)$this->option('preview'),(int)$batch);
        $this->info(json_encode($r,JSON_THROW_ON_ERROR));
        return $r['failed_files']>0?self::FAILURE:self::SUCCESS;
    }
}
