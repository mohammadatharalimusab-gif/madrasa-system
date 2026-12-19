<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/** Restore a backup made by madrasa:backup. Verifies checksum first. */
class RestoreDatabase extends Command
{
    protected $signature = 'madrasa:restore {file : Backup file path} {--force : Skip confirmation}';
    protected $description = 'Restore database from a madrasa:backup file (checksum verified)';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (!file_exists($file)) { $this->error("Not found: $file"); return self::FAILURE; }

        if (file_exists("$file.json")) {
            $manifest = json_decode(file_get_contents("$file.json"), true);
            if (($manifest['sha256'] ?? null) !== hash_file('sha256', $file)) {
                $this->error('Checksum mismatch — backup file is corrupted, restore aborted.');
                return self::FAILURE;
            }
            $this->info('Checksum OK.');
        }

        if (!$this->option('force') && !$this->confirm('This replaces the current database. Continue?')) {
            return self::SUCCESS;
        }
        // Safety: snapshot current DB before replacing it.
        $this->call('madrasa:backup', ['--keep' => 30]);

        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            $target = config('database.connections.sqlite.database');
            DB::disconnect();
            if (!copy($file, $target)) { $this->error('Copy failed.'); return self::FAILURE; }
        } elseif ($driver === 'mysql') {
            $cfg = config('database.connections.mysql');
            $process = Process::fromShellCommandline(
                'mysql -h ' . escapeshellarg($cfg['host']) . ' -P ' . escapeshellarg((string) $cfg['port'])
                . ' -u ' . escapeshellarg($cfg['username']) . ' ' . escapeshellarg($cfg['database'])
                . ' < ' . escapeshellarg($file),
                null, ['MYSQL_PWD' => $cfg['password']]);
            $process->setTimeout(600)->run();
            if (!$process->isSuccessful()) {
                $this->error('mysql restore failed: ' . trim($process->getErrorOutput()));
                return self::FAILURE;
            }
        } else {
            $this->error("Unsupported driver: $driver");
            return self::FAILURE;
        }
        $this->info('Restore complete.');
        return self::SUCCESS;
    }
}
