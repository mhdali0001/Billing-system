<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * نسخة احتياطية من قاعدة البيانات (MySQL) إلى storage/app/backups.
 *
 *   php artisan damas:backup
 *   php artisan damas:backup --keep=60
 *
 * يستخدم mysqldump الموجود في Laragon، أو المسار في MYSQLDUMP_PATH داخل .env.
 */
class BackupDatabase extends Command
{
    private const DEFAULT_MYSQLDUMP = 'C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe';

    protected $signature = 'damas:backup
        {--keep=30 : عدد النسخ الأحدث التي تُحفظ، والأقدم منها تُحذف / how many recent backups to keep}';

    protected $description = 'نسخة احتياطية من قاعدة البيانات إلى storage/app/backups / Back up the MySQL database';

    public function handle(): int
    {
        $connection = config('database.default');
        $db = config("database.connections.{$connection}", []);

        if (! in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('النسخ الاحتياطي يعمل مع قاعدة بيانات MySQL فقط. / Backups only work with a MySQL database.');

            return self::FAILURE;
        }

        $binary = $this->mysqldump();
        if ($binary === null) {
            $this->error('لم يتم العثور على mysqldump. حدّد مساره في MYSQLDUMP_PATH داخل ملف .env');
            $this->line('mysqldump was not found. Set MYSQLDUMP_PATH in .env.');

            return self::FAILURE;
        }

        $directory = storage_path('app'.DIRECTORY_SEPARATOR.'backups');
        File::ensureDirectoryExists($directory);

        $file = $directory.DIRECTORY_SEPARATOR.'damas-'.now()->format('Ymd-His').'.sql';

        // كلمة المرور تُمرَّر عبر ملف مؤقت حتى لا تظهر في قائمة العمليات
        $credentials = null;
        $command = [$binary];

        if (($db['password'] ?? '') !== '') {
            $credentials = tempnam(sys_get_temp_dir(), 'damas-my');
            File::put($credentials, "[client]\npassword=\"".addcslashes((string) $db['password'], '"\\')."\"\n");
            $command[] = '--defaults-extra-file='.$credentials;
        }

        array_push(
            $command,
            '--host='.($db['host'] ?? '127.0.0.1'),
            '--port='.($db['port'] ?? '3306'),
            '--user='.($db['username'] ?? 'root'),
            '--single-transaction',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            '--result-file='.$file,
            (string) $db['database'],
        );

        try {
            $result = Process::timeout(600)->run($command);
        } finally {
            if ($credentials) {
                File::delete($credentials);
            }
        }

        if ($result->failed() || ! File::exists($file) || File::size($file) === 0) {
            File::delete($file);
            $this->error('فشل إنشاء النسخة الاحتياطية. / Backup failed.');
            $this->line(trim($result->errorOutput()) ?: trim($result->output()));

            return self::FAILURE;
        }

        $deleted = $this->prune($directory, max(1, (int) $this->option('keep')));

        $this->info('تم إنشاء النسخة الاحتياطية. / Backup created.');
        $this->line($file.' ('.number_format(File::size($file) / 1024, 1).' KB)');

        if ($deleted > 0) {
            $this->line("حُذفت {$deleted} نسخة قديمة. / Removed {$deleted} old backup(s).");
        }

        return self::SUCCESS;
    }

    private function mysqldump(): ?string
    {
        $configured = config('database.connections.mysql.dump_binary_path');

        foreach (array_filter([$configured, self::DEFAULT_MYSQLDUMP]) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        // آخر محاولة: mysqldump موجود في PATH
        try {
            return Process::run(['mysqldump', '--version'])->successful() ? 'mysqldump' : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function prune(string $directory, int $keep): int
    {
        $files = collect(File::glob($directory.DIRECTORY_SEPARATOR.'damas-*.sql'))
            ->sortDesc()
            ->values();

        $old = $files->slice($keep);
        $old->each(fn (string $path) => File::delete($path));

        return $old->count();
    }
}
