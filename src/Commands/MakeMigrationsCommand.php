<?php

namespace LaveroAdmin\Admin\Translations\Commands;

use Illuminate\Console\Command;
use LaveroAdmin\Admin\Translations\Migrations\MigrationGenerator;
use LaveroAdmin\Admin\Translations\Migrations\ModelDiscovery;

class MakeMigrationsCommand extends Command
{
    protected $signature = 'translatable:make-migrations
                            {--path= : Custom directory for generated migrations}
                            {--force : Overwrite existing migration files}
                            {--dry-run : Print what would be generated without writing files}
                            {--anonymous : Generate anonymous migration classes (Laravel 9+)}
                            {--add-columns : Generate incremental migrations for missing translated columns}';

    protected $description = 'Generate Laravel migration files for all discovered translatable Eloquent models.';

    public function handle(ModelDiscovery $discovery, MigrationGenerator $generator): int
    {
        $models = $discovery->discover();

        if (empty($models)) {
            $this->warn('No translatable models were found.');
            $this->line('Register your models in config/translatable.php under "models" or place them in "model_paths".');

            return self::SUCCESS;
        }

        $options = [
            'path'        => $this->option('path') ?: null,
            'force'       => (bool) $this->option('force'),
            'dry_run'     => (bool) $this->option('dry-run'),
            'add_columns' => (bool) $this->option('add-columns'),
        ];

        if ($this->option('anonymous')) {
            $options['anonymous'] = true;
        }

        $created = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($models as $modelClass) {
            try {
                $result = $generator->generate($modelClass, $options);
            } catch (\Throwable $e) {
                $errors++;
                $this->error("[{$modelClass}] " . $e->getMessage());
                continue;
            }

            if ($result['status'] === 'created') {
                $created++;
                $this->info('[CREATED] ' . $result['message']);
            } elseif ($result['status'] === 'dry_run') {
                $this->line('[DRY-RUN] ' . $result['message']);
            } elseif ($result['status'] === 'error') {
                $errors++;
                $this->error('[ERROR] ' . $result['message']);
            } else {
                $skipped++;
                $this->comment('[' . strtoupper($result['status']) . '] ' . $result['message']);
            }
        }

        $this->newLine();
        $this->line("Summary: {$created} created, {$skipped} skipped, {$errors} errors.");

        if ($created > 0 && !$options['dry_run']) {
            $this->info('Run "php artisan migrate" to apply the generated migrations.');
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
