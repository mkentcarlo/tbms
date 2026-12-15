<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Pulls the latest code from origin/main and brings the install up to date:
 * database backup -> git pull -> composer install (only if composer.lock changed) -> migrate -> clear caches.
 *
 * Progress is written to the cache keys read by UpdateController@status:
 *   update_in_progress (bool) and update_status (status, step, log, completed_at).
 */
class ApplyUpdate implements ShouldQueue
{
    use Queueable;

    public $timeout = 900;
    public $tries = 1;

    protected $userId;
    protected $userName;
    protected $log = [];

    public function __construct($userId = null, $userName = 'System')
    {
        $this->userId = $userId;
        $this->userName = $userName;
    }

    public function handle()
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        $basePath = base_path();
        Cache::put('update_in_progress', true, 1800);
        $this->setStatus('running', 'Starting update...');

        $failed = false;

        try {
            // 0. Back up the database before anything changes
            $this->setStatus('running', 'Backing up database');
            try {
                $backupCode = Artisan::call('backup:database');
                $this->addLog('Back up database', $backupCode === 0 ? 'success' : 'warning',
                    $backupCode === 0 ? 'Database backup created.' : 'Database backup failed; continuing without one.',
                    trim(Artisan::output()));
            } catch (\Throwable $e) {
                $this->addLog('Back up database', 'warning', 'Database backup failed; continuing without one: ' . $e->getMessage());
            }

            // 1. Pull latest code
            $git = $this->findGit();
            if (!$git) {
                throw new \RuntimeException('Git not found on system.');
            }

            $this->setStatus('running', 'Downloading latest code');
            $lockBefore = $this->fileHash($basePath . '/composer.lock');

            [$code, $out] = $this->run("\"{$git}\" pull --ff-only origin main", $basePath);
            if ($code !== 0) {
                $this->addLog('Download latest code', 'error', 'git pull failed. Local file changes on this machine may be blocking the update.', $out);
                throw new \RuntimeException('git pull failed');
            }
            $this->addLog('Download latest code', 'success', 'Latest code downloaded.', $out);

            // 2. PHP dependencies (only when composer.lock changed)
            $this->setStatus('running', 'Updating dependencies');
            $lockAfter = $this->fileHash($basePath . '/composer.lock');
            if ($lockBefore === $lockAfter && File::exists($basePath . '/vendor/autoload.php')) {
                $this->addLog('Update dependencies', 'skipped', 'No dependency changes.');
            } else {
                $composer = $this->findComposer();
                if (!$composer) {
                    $this->addLog('Update dependencies', 'warning', 'Composer not found. Run "composer install" manually.');
                } else {
                    [$code, $out] = $this->run("\"{$composer}\" install --no-interaction --prefer-dist --optimize-autoloader", $basePath);
                    $this->addLog('Update dependencies', $code === 0 ? 'success' : 'warning',
                        $code === 0 ? 'Dependencies installed.' : 'composer install reported a problem. Run it manually.', $out);
                }
            }

            // 3. Database migrations
            $this->setStatus('running', 'Updating database');
            try {
                Artisan::call('migrate', ['--force' => true]);
                $this->addLog('Update database', 'success', 'Database migrations applied.', trim(Artisan::output()));
            } catch (\Throwable $e) {
                $this->addLog('Update database', 'error', 'Migration failed: ' . $e->getMessage());
                throw $e;
            }

            // 4. Clear caches so new views/config/routes are used
            $this->setStatus('running', 'Clearing caches');
            try {
                Artisan::call('optimize:clear');
                $this->addLog('Clear caches', 'success', 'Caches cleared.', trim(Artisan::output()));
            } catch (\Throwable $e) {
                $this->addLog('Clear caches', 'warning', 'Could not clear caches: ' . $e->getMessage());
            }

            // 5. Record version
            [, $commit] = $this->run("\"{$git}\" rev-parse --short HEAD", $basePath);
            $commit = trim($commit);
            if ($commit !== '') {
                File::put($basePath . '/VERSION', $commit);
            }
        } catch (\Throwable $e) {
            $failed = true;
            Log::error('Update failed: ' . $e->getMessage());
            if (!collect($this->log)->contains('status', 'error')) {
                $this->addLog('Update', 'error', $e->getMessage());
            }
        }

        Cache::forget('update_info');
        $this->writeHistory();
        $this->setStatus($failed ? 'failed' : 'completed', $failed ? 'Update failed' : 'Update completed', now()->toDateTimeString());
        Cache::forget('update_in_progress');
    }

    public function failed(\Throwable $e)
    {
        $this->addLog('Update', 'error', $e->getMessage());
        $this->setStatus('failed', 'Update failed', now()->toDateTimeString());
        Cache::forget('update_in_progress');
    }

    protected function run($command, $cwd)
    {
        $previous = getcwd();
        chdir($cwd);
        $output = [];
        exec($command . ' 2>&1', $output, $code);
        if ($previous) {
            chdir($previous);
        }
        return [$code, implode("\n", $output)];
    }

    protected function addLog($step, $status, $message, $output = null)
    {
        $this->log[] = array_filter([
            'step' => $step,
            'status' => $status,
            'message' => $message,
            'output' => $output ? mb_substr($output, 0, 4000) : null,
        ], fn ($v) => $v !== null);

        $current = Cache::get('update_status', []);
        $current['log'] = $this->log;
        Cache::put('update_status', $current, 3600);
    }

    protected function setStatus($status, $step, $completedAt = null)
    {
        Cache::put('update_status', [
            'status' => $status,
            'step' => $step,
            'log' => $this->log,
            'completed_at' => $completedAt,
        ], 3600);
    }

    protected function writeHistory()
    {
        $file = storage_path('app/update_history.json');
        $history = File::exists($file) ? (json_decode(File::get($file), true) ?? []) : [];

        $history[] = [
            'date' => now()->toDateTimeString(),
            'version' => File::exists(base_path('VERSION')) ? trim(File::get(base_path('VERSION'))) : 'unknown',
            'log' => $this->log,
            'user' => $this->userName,
        ];

        File::put($file, json_encode(array_slice($history, -20), JSON_PRETTY_PRINT));
    }

    protected function fileHash($path)
    {
        return File::exists($path) ? md5_file($path) : null;
    }

    protected function findGit()
    {
        return $this->findExecutable([
            'C:\\Program Files\\Git\\bin\\git.exe',
            'C:\\Program Files (x86)\\Git\\bin\\git.exe',
            'C:\\laragon\\bin\\git\\bin\\git.exe',
            '/usr/bin/git',
            '/usr/local/bin/git',
        ], 'git');
    }

    protected function findComposer()
    {
        return $this->findExecutable([
            'C:\\ProgramData\\ComposerSetup\\bin\\composer.bat',
            'C:\\laragon\\bin\\composer\\composer.bat',
            '/usr/local/bin/composer',
            '/usr/bin/composer',
        ], 'composer');
    }

    protected function findExecutable(array $paths, $name)
    {
        foreach ($paths as $path) {
            if (File::exists($path)) {
                return $path;
            }
        }

        $isWindows = stripos(PHP_OS, 'WIN') === 0;
        $result = trim((string) shell_exec(($isWindows ? "where {$name} 2>nul" : "which {$name} 2>/dev/null")));

        return $result !== '' ? $name : null;
    }
}
