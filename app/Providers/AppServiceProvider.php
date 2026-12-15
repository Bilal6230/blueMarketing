<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->scoped('finance.original.accounts', function () {
            return \App\Services\Finance\FinanceWorkflowAccess::enabled()
                ? \App\Models\ProjectHeadSubhead::with(['headAccounting', 'subheadAccounting'])
                    ->where('project_id', (int) getSelectedTown())->orderBy('id')->get()
                : collect();
        });
    }

    public function boot()
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        // Never persist decrypted DB values into config:cache; test fixtures remain isolated.
        $this->app->booted(function(){
            if($this->app->environment('testing'))return;
            if($this->app->runningInConsole()){
                $command=$_SERVER['argv'][1]??'';
                if(in_array($command,['config:cache','config:clear','optimize','optimize:clear','package:discover','key:generate','serve'],true)
                    ||str_starts_with($command,'migrate'))return;
            }
            try{app(\App\Services\Configuration\ServiceIntegrations::class)->apply();}
            catch(\Throwable){throw new \RuntimeException('Service configuration unavailable.');}
        });
    }
}
