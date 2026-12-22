<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * When automatic backups should run, and whether the Windows scheduler is actually calling Laravel.
 *
 * Laravel's scheduler only works if `php artisan schedule:run` is started every minute
 * (setup-backup-scheduler.bat creates that Windows task). Each run leaves a heartbeat,
 * so the Backups page can tell whether automatic backups are really on.
 */
class BackupSchedule
{
    public const TIME = '16:00';
    public const KEEP_DAYS = 7;
    public const HEARTBEAT_TASK = 'tbms-scheduler-heartbeat';
    private const HEARTBEAT_FILE = '.scheduler-heartbeat';
    private const AUTO_PREFIX = 'backup_auto_';

    public static function path(): string
    {
        return config('backup.path', storage_path('app/backups'));
    }

    /** Local time zone for the 4:00 PM backup and the backup file names (the app itself runs in UTC). */
    public static function timezone(): string
    {
        return config('backup.timezone', 'Asia/Manila');
    }

    private static function now(): Carbon
    {
        return Carbon::now()->setTimezone(self::timezone());
    }

    public static function newAutoBackupName(): string
    {
        return self::AUTO_PREFIX . self::now()->format('Y-m-d_H-i-s') . '.sql';
    }

    public static function recordHeartbeat(): void
    {
        File::ensureDirectoryExists(self::path());
        File::put(self::path() . '/' . self::HEARTBEAT_FILE, (string) self::now()->timestamp);
    }

    public static function lastHeartbeat(): ?Carbon
    {
        $file = self::path() . '/' . self::HEARTBEAT_FILE;
        $stamp = File::exists($file) ? trim(File::get($file)) : '';
        return ctype_digit($stamp) ? Carbon::createFromTimestamp((int) $stamp)->setTimezone(self::timezone()) : null;
    }

    /** The scheduler calls Laravel every minute, so a heartbeat older than 5 minutes means it stopped. */
    public static function schedulerRunning(): bool
    {
        $last = self::lastHeartbeat();
        return $last !== null && $last->greaterThan(self::now()->subMinutes(5));
    }

    /** @return array{name: string, time: Carbon}|null newest automatic backup (manual ones are not counted) */
    public static function latestAutoBackup(): ?array
    {
        if (!File::isDirectory(self::path())) {
            return null;
        }
        $latest = null;
        foreach (File::files(self::path()) as $file) {
            $name = $file->getFilename();
            if (!preg_match('/^' . self::AUTO_PREFIX . '(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.sql$/', $name, $m)) {
                continue;
            }
            $time = Carbon::createFromFormat('Y-m-d_H-i-s', $m[1], self::timezone());
            if ($latest === null || $time->greaterThan($latest['time'])) {
                $latest = ['name' => $name, 'time' => $time];
            }
        }
        return $latest;
    }

    /** The most recent 4:00 PM that has already passed. */
    private static function lastSlot(): Carbon
    {
        $now = self::now();
        $today = $now->copy()->startOfDay()->setTimeFromTimeString(self::TIME);
        return $now->greaterThanOrEqualTo($today) ? $today : $today->subDay();
    }

    /**
     * Due when there is no automatic backup since the last 4:00 PM, so a day missed because
     * the PC was off is made up the next time the scheduler runs.
     */
    public static function isDue(): bool
    {
        $latest = self::latestAutoBackup();
        return $latest === null || $latest['time']->lessThan(self::lastSlot());
    }

    /** Next 4:00 PM backup, or null when one is due now. */
    public static function nextRun(): ?Carbon
    {
        return self::isDue() ? null : self::lastSlot()->addDay();
    }

    /** Whole days since the last automatic backup, when it is 2 or more (null otherwise). */
    public static function staleDays(): ?int
    {
        $latest = self::latestAutoBackup();
        if ($latest === null) {
            return null;
        }
        $days = (int) floor($latest['time']->diffInMinutes(self::now(), true) / 1440);
        return $days >= 2 ? $days : null;
    }
}
