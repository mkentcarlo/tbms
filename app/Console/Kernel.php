<?php

namespace App\Console;

use App\Support\BackupSchedule;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\DatabaseBackup::class,
        Commands\CheckForUpdates::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Proof that Windows is calling the scheduler (shown on the Backups page).
        $schedule->call(fn () => BackupSchedule::recordHeartbeat())
                 ->everyMinute()
                 ->name(BackupSchedule::HEARTBEAT_TASK);

        // Daily database backup at 4:00 PM. Checked every 15 minutes, so a day missed while the
        // PC was off is made up as soon as it is back on.
        $schedule->command('backup:database --keep=' . BackupSchedule::KEEP_DAYS)
                 ->everyFifteenMinutes()
                 ->when(fn () => BackupSchedule::isDue())
                 ->withoutOverlapping(60)
                 ->appendOutputTo(storage_path('logs/backup.log'))
                 ->onSuccess(function () {
                     \Log::info('Scheduled backup completed successfully at ' . now());
                 })
                 ->onFailure(function () {
                     \Log::error('Scheduled backup failed at ' . now());
                 });

        // Check for updates every hour
        $schedule->command('update:check')
                 ->hourly()
                 ->withoutOverlapping(30)
                 ->runInBackground()
                 ->appendOutputTo(storage_path('logs/update-check.log'));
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
