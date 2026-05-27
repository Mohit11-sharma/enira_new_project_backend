<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SplFileInfo;

class BaselineExistingDatabase extends Command
{
    protected $signature = 'migrate:baseline-existing-db {--batch= : Batch number to use for inserted migration rows}';

    protected $description = 'Mark all project migrations as already run for an existing imported database.';

    public function handle(): int
    {
        $this->ensureMigrationsTable();

        $migrationNames = $this->migrationNames();
        $existing = DB::table('migrations')->pluck('migration')->all();
        $missing = array_values(array_diff($migrationNames, $existing));

        if ($missing === []) {
            $this->info('Migrations table is already baselined.');
            return self::SUCCESS;
        }

        $batch = (int) ($this->option('batch') ?: ((int) DB::table('migrations')->max('batch')) + 1);
        $rows = array_map(fn (string $migration) => [
            'migration' => $migration,
            'batch' => $batch,
        ], $missing);

        DB::table('migrations')->insert($rows);

        $this->info('Baselined '.count($missing).' migrations into batch '.$batch.'.');

        return self::SUCCESS;
    }

    private function ensureMigrationsTable(): void
    {
        if (Schema::hasTable('migrations')) {
            return;
        }

        Schema::create('migrations', function ($table) {
            $table->id();
            $table->string('migration');
            $table->integer('batch');
        });
    }

    /**
     * @return array<int, string>
     */
    private function migrationNames(): array
    {
        $paths = [
            database_path('migrations'),
            base_path('vendor/laravel/sanctum/database/migrations'),
        ];

        $names = [];

        foreach ($paths as $path) {
            if (! is_dir($path)) {
                continue;
            }

            foreach (glob($path.DIRECTORY_SEPARATOR.'*.php') ?: [] as $file) {
                $names[] = (new SplFileInfo($file))->getBasename('.php');
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }
}
