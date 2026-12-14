<?php
namespace App\Console\Commands;

use App\Services\Communication\CrmWhatsAppIntents;
use Illuminate\Console\Command;

final class PrepareCrmWhatsApp extends Command
{
    protected $signature='crm:whatsapp-prepare {--project=} {--lead=} {--actor=} {--key=} {--confirm}';
    protected $description='Prepare a blocked CRM sandbox follow-up intent (no send or queue)';

    public function handle(CrmWhatsAppIntents $service): int
    {
        if(!CrmWhatsAppIntents::enabled()||!$this->option('confirm'))return self::FAILURE;
        foreach(['project','lead','actor'] as $field)
            if(!preg_match('/^[1-9][0-9]{0,17}$/D',(string)$this->option($field)))return self::FAILURE;
        try{
            $id=$service->prepare((int)$this->option('project'),(int)$this->option('lead'),(int)$this->option('actor'),(string)$this->option('key'));
            $this->info('Blocked sandbox outbox intent #'.$id.' prepared. No message sent.');
            return self::SUCCESS;
        }catch(\Throwable){
            $this->error('CRM WhatsApp preparation rejected.');
            return self::FAILURE;
        }
    }
}
