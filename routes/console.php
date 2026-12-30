<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('crm:commitments', function () {
    $this->info('Commitment events recorded: '.app(\App\Support\Crm\Commitments::class)->scan());
})->purpose('Record durable internal CRM commitment reminders');

Artisan::command('crm:automation', function () {
    $this->info('Automation notifications recorded: '.app(\App\Support\Crm\Automation::class)->scan());
})->purpose('Execute enabled internal CRM automation rules');

Artisan::command('crm:recurring-billing {--project=} {--preview}', function () {
    $raw=$this->option('project');
    if($raw!==null && !preg_match('/^[1-9][0-9]*$/D',(string)$raw)){ $this->error('Invalid project.');return 1; }
    $result=app(\App\Support\Crm\RecurringBilling::class)->scan($raw===null?null:(int)$raw,(bool)$this->option('preview'));
    $this->info(json_encode($result,JSON_THROW_ON_ERROR));
    return $result['failed']>0?1:0;
})->purpose('Process due recurring service bills; preview performs no writes');

Artisan::command('crm:ai-monitoring', function () {
    $result=app(\App\Support\Crm\AiMonitoring::class)->scan();
    $this->info(json_encode($result,JSON_THROW_ON_ERROR));
    return $result['failed']>0?1:0;
})->purpose('Generate enabled CRM review summaries');

Artisan::command('crm:follow-up-overdue', function () {
    $result=\Illuminate\Support\Facades\Cache::lock('crm-follow-up-overdue-scan',900)->get(fn()=>app(\App\Support\Crm\OverdueFollowUpNotifications::class)->scan());
    $this->info($result===false?'Overdue follow-up scan already running.':'Overdue follow-up notifications recorded: '.$result);
})->purpose('Record one authorized internal alert per overdue follow-up');
