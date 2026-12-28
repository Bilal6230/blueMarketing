<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Run by the server's standard * * * * * php artisan schedule:run cron.
        // withoutOverlapping prevents a slow run from launching duplicate jobs.
        $schedule->command('crm:sla')->everyMinute()->withoutOverlapping(5)
            ->when(fn()=>config('crm_sla.enabled')===true);
        $schedule->command('crm:commitments')->everyMinute()->withoutOverlapping(5);
        $schedule->command('crm:automation')->everyMinute()->withoutOverlapping(5);
        $schedule->command('crm:follow-up-overdue')->everyMinute()->withoutOverlapping(5);
        $schedule->command('crm:recurring-billing')->everyMinute()->withoutOverlapping(15);
        $schedule->command('crm:ai-monitoring')->everyMinute()->withoutOverlapping(15);
        $schedule->command('tasks:generate-recurring')->everyMinute()->withoutOverlapping(5);
        $schedule->command('tasks:deadline-reminders')->everyMinute()->withoutOverlapping(5);
        $schedule->command('payroll:prepare-month')->dailyAt('02:15')->withoutOverlapping(30);
        $schedule->command('assistant:prune-history --batch=500')->hourlyAt(20)->withoutOverlapping(30);
        $schedule->command('whatsapp:schedule')->everyMinute()->withoutOverlapping(5)
            ->when(fn () => app()->environment('local', 'testing')
                && config('communication.whatsapp.scheduler_enabled') === true);
        $schedule->command('whatsapp:cloud')->everyMinute()->withoutOverlapping(5)
            ->when(fn () => app(\App\Services\Communication\WhatsAppApiRelease::class)->enabled());
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
