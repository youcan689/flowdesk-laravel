<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'app:backup-database';

    protected $description = 'Create a compressed database backup and retain the latest 14 copies';

    public function handle(): int
    {
        $disk = storage_path('app/private/backups');
        File::ensureDirectoryExists($disk);
        $extension = DB::connection()->getDriverName() === 'sqlite' ? '.sqlite.gz' : '.sql.gz';
        $filename = 'flowdesk-'.now()->format('Ymd-His').$extension;
        $destination = $disk.DIRECTORY_SEPARATOR.$filename;

        try {
            $connection = DB::connection();
            $driver = $connection->getDriverName();
            if ($driver === 'sqlite') {
                $database = $connection->getDatabaseName();
                if ($database === ':memory:' || ! is_file($database)) {
                    $this->error('SQLite backup requires a file-backed database.');

                    return self::FAILURE;
                }
                $snapshot = $disk.DIRECTORY_SEPARATOR.'snapshot-'.bin2hex(random_bytes(6)).'.sqlite';
                $connection->getPdo()->exec('VACUUM INTO '.$connection->getPdo()->quote($snapshot));
                $contents = file_get_contents($snapshot);
                @unlink($snapshot);
            } elseif ($driver === 'mysql') {
                $config = $connection->getConfig();
                $process = new Process([
                    'mysqldump', '--single-transaction', '--quick',
                    '--host='.($config['host'] ?? '127.0.0.1'),
                    '--port='.($config['port'] ?? '3306'),
                    '--user='.($config['username'] ?? ''),
                    $config['database'] ?? '',
                ], null, ['MYSQL_PWD' => $config['password'] ?? '']);
                $process->setTimeout(300);
                $process->mustRun();
                $contents = $process->getOutput();
            } else {
                $this->error("Database driver [{$driver}] is not supported by this backup command.");

                return self::FAILURE;
            }

            if ($contents === false || file_put_contents($destination, gzencode($contents, 9), LOCK_EX) === false) {
                throw new \RuntimeException('Could not write the compressed backup file.');
            }

            $backups = collect(File::files($disk))
                ->filter(fn ($file) => str_starts_with($file->getFilename(), 'flowdesk-') && (str_ends_with($file->getFilename(), '.sql.gz') || str_ends_with($file->getFilename(), '.sqlite.gz')))
                ->sortByDesc(fn ($file) => $file->getMTime())
                ->values();
            $backups->skip(14)->each(fn ($file) => File::delete($file->getPathname()));
            $this->info("Database backup created: {$destination}");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            if (is_file($destination)) {
                @unlink($destination);
            }
            report($exception);
            $this->error('Database backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
