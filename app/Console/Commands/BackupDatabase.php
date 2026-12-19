<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/** Daily database backup into storage/app/backups (never web-accessible). */
class BackupDatabase extends Command
{
    protected $signature = 'madrasa:backup {--keep=14 : How many backups to retain}';
    protected $description = 'Back up the database (SQLite file copy / MySQL dump) with checksum';

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        if (!is_dir($dir)) mkdir($dir, 0770, true);
        $stamp = now()->format('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $file = "$dir/backup-$stamp.sqlite";
            // VACUUM INTO makes a consistent copy even while the app is running.
            DB::statement("VACUUM INTO '" . str_replace("'", "''", $file) . "'");
        } elseif ($driver === 'mysql') {
            $file = "$dir/backup-$stamp.sql";
            $cfg = config('database.connections.mysql');
            $process = new Process([
                'mysqldump', '--single-transaction', '--routines',
                '-h', $cfg['host'], '-P', (string) $cfg['port'], '-u', $cfg['username'],
                '--result-file=' . $file, $cfg['database'],
            ], null, ['MYSQL_PWD' => $cfg['password']]);
            $process->setTimeout(600)->run();
            if (!$process->isSuccessful() || !file_exists($file)) {
                $this->error('mysqldump failed: ' . trim($process->getErrorOutput()));
                return self::FAILURE;
            }
        } else {
            $this->error("Unsupported driver: $driver");
            return self::FAILURE;
        }

        $manifest = [
            'file' => basename($file), 'driver' => $driver,
            'created_at' => now()->toIso8601String(),
            'bytes' => filesize($file), 'sha256' => hash_file('sha256', $file),
        ];
        file_put_contents("$file.json", json_encode($manifest, JSON_PRETTY_PRINT));
        $this->info("Backup: $file ({$manifest['bytes']} bytes, sha256 {$manifest['sha256']})");

        // Retention: keep newest N backups.
        $keep = max(1, (int) $this->option('keep'));
        $backups = collect(array_merge(glob("$dir/backup-*.sqlite") ?: [], glob("$dir/backup-*.sql") ?: []))->sortDesc()->values();
        foreach ($backups->slice($keep) as $old) {
            @unlink($old); @unlink("$old.json");
            $this->line("Pruned old backup: " . basename($old));
        }
        return self::SUCCESS;
    }
}
