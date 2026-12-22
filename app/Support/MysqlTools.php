<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Finds mysqldump / mysql. Laragon, XAMPP and WAMP keep several MySQL versions side by side,
 * so the folder matching the running server's version is preferred, then the newest one.
 */
class MysqlTools
{
    private const SEARCH = [
        'C:/laragon/bin/mysql/*/bin',
        'C:/xampp/mysql/bin',
        'C:/wamp64/bin/mysql/*/bin',
        'C:/wamp/bin/mysql/*/bin',
        '/usr/bin',
        '/usr/local/bin',
        '/opt/homebrew/bin',
    ];

    public static function find(string $tool, ?string $serverVersion = null, ?array $search = null, bool $fallbackToPath = true): ?string
    {
        $found = [];
        foreach ($search ?? self::SEARCH as $pattern) {
            foreach (["$pattern/$tool.exe", "$pattern/$tool"] as $candidate) {
                foreach (glob($candidate) ?: [] as $path) {
                    if (is_file($path)) {
                        $found[] = $path;
                    }
                }
            }
        }

        if ($found) {
            natsort($found);
            $found = array_reverse(array_values(array_unique($found)));
            if ($serverVersion) {
                foreach ($found as $path) {
                    if (preg_match('/mysql-?' . preg_quote($serverVersion, '/') . '\b/i', str_replace('\\', '/', $path))) {
                        return $path;
                    }
                }
            }
            return $found[0];
        }

        if ($fallbackToPath) {
            $where = PHP_OS_FAMILY === 'Windows' ? "where $tool 2>NUL" : "command -v $tool 2>/dev/null";
            $line = trim((string) strtok((string) shell_exec($where), "\r\n"));
            return $line !== '' ? $line : null;
        }
        return null;
    }

    /**
     * mysqldump command line that writes the dump itself (--result-file), so warnings and errors
     * printed by mysqldump never end up inside the .sql file.
     *
     * @param  array{host: string, port: int|string, username: string, password: ?string, database: string}  $db
     */
    public static function dumpCommand(string $mysqldump, array $db, string $file): string
    {
        return sprintf(
            '"%s" --host=%s --port=%s --user=%s --password=%s --single-transaction --routines --result-file=%s %s',
            $mysqldump,
            escapeshellarg((string) $db['host']),
            escapeshellarg((string) $db['port']),
            escapeshellarg((string) $db['username']),
            escapeshellarg((string) ($db['password'] ?? '')),
            escapeshellarg($file),
            escapeshellarg((string) $db['database'])
        );
    }

    /** mysqldump ends every finished dump with "-- Dump completed"; a cut-off dump does not. */
    public static function dumpLooksComplete(string $file): bool
    {
        if (!is_file($file) || filesize($file) === 0) {
            return false;
        }
        $handle = fopen($file, 'rb');
        fseek($handle, max(0, filesize($file) - 512));
        $tail = (string) fread($handle, 512);
        fclose($handle);
        return str_contains($tail, '-- Dump completed');
    }

    /**
     * Write a database backup to $file. It is written as "$file.part" and only renamed when finished,
     * so a backup cut off by a power loss or crash never looks like a good one.
     * Uses mysqldump when available, otherwise (or when it fails) $phpBackup($path).
     *
     * @param  array{host: string, port: int|string, username: string, password: ?string, database: string}  $db
     * @return string 'mysqldump' or 'php'
     * @throws \Throwable when no usable backup could be written
     */
    public static function writeBackup(string $file, array $db, callable $phpBackup): string
    {
        $part = $file . '.part';
        File::delete($part);

        $mysqldump = self::find('mysqldump', self::serverVersion());
        if ($mysqldump) {
            exec(self::dumpCommand($mysqldump, $db, $part) . ' 2>&1', $output, $code);
            if ($code === 0 && self::dumpLooksComplete($part)) {
                File::move($part, $file);
                return 'mysqldump';
            }
            Log::warning("mysqldump failed (exit $code), using the PHP backup instead: " . implode(' | ', array_slice($output, 0, 5)));
            File::delete($part);
        }

        try {
            $phpBackup($part);
            if (!is_file($part) || filesize($part) === 0) {
                throw new \RuntimeException('The backup file is empty.');
            }
        } catch (\Throwable $e) {
            File::delete($part);
            throw $e;
        }
        File::move($part, $file);
        return 'php';
    }

    /** The running MySQL server's version, e.g. "8.4.3", or null when it can't be read. */
    public static function serverVersion(): ?string
    {
        try {
            $version = DB::selectOne('select version() as v')->v ?? null;
            return $version && preg_match('/^\d+\.\d+\.\d+/', $version, $m) ? $m[0] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
