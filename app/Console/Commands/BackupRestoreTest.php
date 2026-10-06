<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;
use ZipArchive;

/**
 * Rehearses a restore (Phase 20): downloads the newest backup, imports its database dump
 * into a scratch database, compares row counts with the live database and drops the
 * scratch database again. The live database is never written to.
 *
 * Needs the `mysql` client next to `mysqldump` (DB_DUMP_BINARY_PATH) and a database user
 * allowed to CREATE/DROP the scratch database. See docs/runbook.md → "Restore a backup".
 */
class BackupRestoreTest extends Command
{
    public const RESULT_CACHE_KEY = 'operations:last-restore-test';

    /** Tables whose row counts are compared (they must exist and, when live has rows, have rows). */
    private const KEY_TABLES = ['migrations', 'users', 'editions', 'categories', 'entries', 'orders', 'payments', 'settings'];

    protected $signature = 'backup:restore-test
        {--disk= : Backup disk (default: the first destination disk)}
        {--database= : Scratch database name (default: <live>_restore_test)}
        {--keep : Keep the scratch database for inspection}';

    protected $description = 'Restore the newest backup into a scratch database and compare it with the live one';

    public function handle(): int
    {
        $connection = (string) config('database.default');
        /** @var array<string, mixed> $live */
        $live = (array) config("database.connections.{$connection}");
        $liveName = (string) $live['database'];
        $scratch = (string) ($this->option('database') ?: $liveName.'_restore_test');
        $disk = (string) ($this->option('disk') ?: ((array) config('backup.backup.destination.disks'))[0]);

        if (($live['driver'] ?? null) !== 'mysql') {
            $this->error('Only MySQL is supported.');

            return self::FAILURE;
        }

        if (! preg_match('/^[A-Za-z0-9_]+$/', $scratch) || $scratch === $liveName) {
            $this->error("Refusing to restore into \"{$scratch}\": use a separate scratch database name.");

            return self::FAILURE;
        }

        $workDir = storage_path('app/backup-temp/restore-test-'.now()->format('YmdHis'));
        File::ensureDirectoryExists($workDir);

        try {
            $backup = BackupDestination::create($disk, (string) config('backup.backup.name'))->newestBackup();

            if ($backup === null) {
                throw new RuntimeException("No backup found on disk \"{$disk}\".");
            }

            $this->info("Newest backup: {$backup->path()} ({$backup->date()->toDateTimeString()} UTC, ".round($backup->sizeInBytes() / 1048576, 1).' MB)');

            $zipPath = "{$workDir}/backup.zip";
            $stream = $backup->stream();
            file_put_contents($zipPath, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $dump = $this->extractDump($zipPath, $workDir);
            $this->info('Importing '.basename($dump).' into `'.$scratch.'` …');

            DB::connection($connection)->statement("DROP DATABASE IF EXISTS `{$scratch}`");
            DB::connection($connection)->statement("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            $started = microtime(true);
            $this->import($live, $scratch, $dump);
            $seconds = round(microtime(true) - $started, 1);

            Config::set('database.connections.restore_test', array_merge($live, ['database' => $scratch]));
            $rows = $this->compare($connection, 'restore_test');

            $this->table(['Table', 'Live rows', 'Restored rows'], array_map(
                fn (string $table, array $counts) => [$table, $counts['live'] ?? 'missing', $counts['restored'] ?? 'missing'],
                array_keys($rows['tables']), $rows['tables'],
            ));

            $problems = $rows['problems'];
            $ok = $problems === [];

            $this->recordResult($ok, $backup->path(), $backup->date()->toIso8601ZuluString(), $seconds, $rows['tableCount'], $problems);

            if (! $ok) {
                $this->error('Restore test FAILED: '.implode(' ', $problems));

                return self::FAILURE;
            }

            $this->info("Restore test passed: {$rows['tableCount']} tables imported in {$seconds}s.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->recordResult(false, null, null, null, 0, [$e->getMessage()]);
            $this->error('Restore test FAILED: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge('restore_test');

            if (! $this->option('keep')) {
                try {
                    DB::connection($connection)->statement("DROP DATABASE IF EXISTS `{$scratch}`");
                } catch (Throwable) {
                    // Reported above; nothing to clean up.
                }
            } else {
                $this->warn("Kept the scratch database `{$scratch}`; drop it when done.");
            }

            File::deleteDirectory($workDir);
        }
    }

    private function extractDump(string $zipPath, string $workDir): string
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('The backup archive could not be opened.');
        }

        if (filled($password = config('backup.backup.password'))) {
            $zip->setPassword((string) $password);
        }

        $entry = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            // Archives made on Windows use backslashes inside the zip.
            if (str_starts_with(str_replace('\\', '/', $name), 'db-dumps/') && preg_match('/\.sql(\.gz)?$/', $name)) {
                $entry = $name;
                break;
            }
        }

        if ($entry === null || ! $zip->extractTo($workDir, $entry)) {
            $zip->close();

            throw new RuntimeException($entry === null ? 'The archive holds no database dump.' : 'The dump could not be extracted (wrong BACKUP_ARCHIVE_PASSWORD?).');
        }

        $zip->close();
        $path = "{$workDir}/{$entry}";

        if (str_ends_with($path, '.gz')) {
            $sql = substr($path, 0, -3);
            $in = gzopen($path, 'rb');
            $out = fopen($sql, 'wb');
            if ($in === false || $out === false) {
                throw new RuntimeException('The compressed dump could not be read.');
            }
            while (! gzeof($in)) {
                fwrite($out, (string) gzread($in, 1048576));
            }
            gzclose($in);
            fclose($out);

            return $sql;
        }

        return $path;
    }

    /**
     * @param  array<string, mixed>  $live
     */
    private function import(array $live, string $database, string $dump): void
    {
        $binaryDir = (string) config('database.connections.mysql.dump.dump_binary_path', '');
        $binary = $binaryDir !== '' ? rtrim($binaryDir, '/\\').DIRECTORY_SEPARATOR.'mysql' : 'mysql';

        $input = fopen($dump, 'rb');
        if ($input === false) {
            throw new RuntimeException('The dump could not be opened.');
        }

        // The password goes through the environment, never the command line (visible in `ps`).
        $result = Process::timeout(3600)
            ->env(['MYSQL_PWD' => (string) ($live['password'] ?? '')])
            ->input($input)
            ->run([
                $binary,
                '--host='.$live['host'],
                '--port='.$live['port'],
                '--user='.$live['username'],
                '--default-character-set=utf8mb4',
                $database,
            ]);

        if ($result->failed()) {
            throw new RuntimeException('mysql import failed: '.trim($result->errorOutput() ?: $result->output()));
        }
    }

    /**
     * @return array{tables: array<string, array{live?: int, restored?: int}>, tableCount: int, problems: list<string>}
     */
    private function compare(string $liveConnection, string $restoredConnection): array
    {
        $liveTables = $this->tables($liveConnection);
        $restoredTables = $this->tables($restoredConnection);
        $problems = [];

        if ($restoredTables === []) {
            $problems[] = 'No tables were restored.';
        }

        if ($missing = array_diff($liveTables, $restoredTables)) {
            // Expected only when a migration ran after the backup was taken.
            $this->warn('Tables missing from the backup (created after it?): '.implode(', ', $missing));
        }

        $tables = [];
        foreach (self::KEY_TABLES as $table) {
            if (in_array($table, $liveTables, true)) {
                $tables[$table]['live'] = DB::connection($liveConnection)->table($table)->count();
            }

            if (in_array($table, $restoredTables, true)) {
                $tables[$table]['restored'] = DB::connection($restoredConnection)->table($table)->count();
            } elseif (in_array($table, $liveTables, true)) {
                $problems[] = "Table {$table} is missing from the backup.";
            }

            if (($tables[$table]['live'] ?? 0) > 0 && ($tables[$table]['restored'] ?? 0) === 0) {
                $problems[] = "Table {$table} restored empty.";
            }
        }

        return ['tables' => $tables, 'tableCount' => count($restoredTables), 'problems' => $problems];
    }

    /**
     * @return list<string>
     */
    private function tables(string $connection): array
    {
        $database = (string) DB::connection($connection)->getDatabaseName();

        return array_values(array_map(
            fn (object $row) => (string) $row->name,
            DB::connection($connection)->select('select table_name as name from information_schema.tables where table_schema = ? and table_type = ?', [$database, 'BASE TABLE']),
        ));
    }

    /**
     * Shown on Admin → Operations, and logged.
     *
     * @param  list<string>  $problems
     */
    private function recordResult(bool $ok, ?string $backup, ?string $backupDate, ?float $seconds, int $tables, array $problems): void
    {
        $result = [
            'ok' => $ok,
            'ranAt' => now()->toIso8601ZuluString(),
            'backup' => $backup,
            'backupDate' => $backupDate,
            'seconds' => $seconds,
            'tables' => $tables,
            'problems' => $problems,
        ];

        Cache::forever(self::RESULT_CACHE_KEY, $result);
        Log::log($ok ? 'info' : 'error', 'Backup restore test '.($ok ? 'passed' : 'failed'), $result);
    }
}
