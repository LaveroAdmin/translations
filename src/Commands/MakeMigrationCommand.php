<?php

namespace LaveroAdmin\Admin\Translations\Commands;

use Illuminate\Console\Command;
use LaveroAdmin\Admin\Translations\Migrations\MigrationGenerator;
use LaveroAdmin\Admin\Translations\Migrations\ModelDiscovery;

class MakeMigrationCommand extends Command
{
    protected $signature = 'translatable:make-migration
                            {model : Model class name or short name (e.g. Article or App\\Models\\Article)}
                            {--path= : Custom directory for the generated migration}
                            {--table= : Override the generated translation table name}
                            {--force : Overwrite an existing migration file}
                            {--dry-run : Print what would be generated without writing files}
                            {--anonymous : Generate an anonymous migration class (Laravel 9+)}
                            {--add-columns : Generate an incremental migration for missing translated columns}';

    protected $description = 'Generate a Laravel migration file for a single translatable Eloquent model.';

    public function handle(ModelDiscovery $discovery, MigrationGenerator $generator): int
    {
        $input = (string) $this->argument('model');
        $modelClass = $discovery->resolve($input);

        if ($modelClass === null) {
            $this->error("Could not find a translatable model matching [{$input}].");
            $this->line('Make sure the model uses the LaveroAdmin\\Admin\\Translations\\Traits\\Translatable trait.');

            return self::FAILURE;
        }

        $options = [
            'path'        => $this->option('path') ?: null,
            'table'       => $this->option('table') ?: null,
            'force'       => (bool) $this->option('force'),
            'dry_run'     => (bool) $this->option('dry-run'),
            'add_columns' => (bool) $this->option('add-columns'),
        ];

        if ($this->option('anonymous')) {
            $options['anonymous'] = true;
        }

        try {
            $result = $generator->generate($modelClass, $options);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['status'] === 'created') {
            $this->info($result['message']);
            $this->line('Run "php artisan migrate" to create the translation table.');

            return self::SUCCESS;
        }

        if ($result['status'] === 'dry_run') {
            $this->line($result['message']);
            if (!empty($result['contents'])) {
                $this->newLine();
                $this->line($result['contents']);
            }

            return self::SUCCESS;
        }

        if ($result['status'] === 'error') {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->comment($result['message']);

        return self::SUCCESS;
    }
}
