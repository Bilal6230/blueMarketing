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
