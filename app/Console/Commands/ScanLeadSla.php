<?php
namespace App\Console\Commands;

use App\Support\Crm\LeadSla;
use App\Support\Crm\SlaCalendar;
use Illuminate\Console\Command;

final class ScanLeadSla extends Command
{
    protected $signature='crm:sla {--check : Validate configuration without writes}';
    protected $description='Validate or process first-response SLA reminders and breaches';

    public function handle(LeadSla $sla): int
    {
        try {
            foreach(config('crm_sla.projects',[]) as $project=>$policy){
                if((int)$project<=0)throw new \InvalidArgumentException('Invalid SLA project key.');
                SlaCalendar::validate($policy);
            }
            if($this->option('check')){
                $this->info('SLA configuration valid; enabled: '.(config('crm_sla.enabled')===true?'yes':'no'));
                return self::SUCCESS;
            }
            $this->info('SLA events recorded: '.$sla->scan());
            return self::SUCCESS;
        } catch(\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CRM SLA processing failed.');
            $this->error('SLA processing failed; check configuration and storage.');
            return self::FAILURE;
        }
    }
}
