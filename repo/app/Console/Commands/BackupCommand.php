<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'meridian:backup';
    protected $description = 'Run nightly local MySQL dump';

    public function handle(): int
    {
        $run = BackupRun::create(['started_at' => now(), 'status' => 'running']);
        $target = rtrim((string) config('meridian.backups.target_path'), '/');
        if (!is_dir($target)) @mkdir($target, 0750, true);

        $file = $target.'/meridian-'.now()->format('Ymd-His').'.sql.gz';
        $host = (string) config('database.connections.mysql.host');
        $db = (string) config('database.connections.mysql.database');
        $user = (string) config('database.connections.mysql.username');
        $pass = (string) config('database.connections.mysql.password');

        $cmd = sprintf(
            'mysqldump --single-transaction --quick --host=%s --user=%s --password=%s %s | gzip > %s',
            escapeshellarg($host), escapeshellarg($user), escapeshellarg($pass),
            escapeshellarg($db), escapeshellarg($file)
        );
        $code = 0;
        $out = [];
        exec($cmd.' 2>&1', $out, $code);

        if ($code === 0 && file_exists($file)) {
            $run->update(['status' => 'completed', 'completed_at' => now(), 'target_path' => $file]);
            $this->info("backup complete: $file");
            return self::SUCCESS;
        }
        $run->update(['status' => 'failed', 'completed_at' => now(), 'error' => implode("\n", $out)]);
        $this->error('backup failed');
        return self::FAILURE;
    }
}
