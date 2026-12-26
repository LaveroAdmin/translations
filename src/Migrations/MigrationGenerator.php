<?php

namespace LaveroAdmin\Admin\Translations\Migrations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;

class MigrationGenerator
{
    protected Filesystem $files;

    public function __construct(?Filesystem $files = null)
    {
        $this->files = $files ?: new Filesystem();
    }

    /**
     * Generate a Laravel migration PHP file for a translatable model's translation table.
     *
     * @param class-string<Model>|Model $modelClassOrInstance
     * @param array<string, mixed>      $options
     *
     * @return array{status: string, path: string|null, table: string, message: string, contents?: string}
     */
    public function generate($modelClassOrInstance, array $options = []): array
    {
        $model = $modelClassOrInstance instanceof Model
            ? $modelClassOrInstance
            : new $modelClassOrInstance();

        /** @var Model&TranslatableContract $model */
        if (!method_exists($model, 'getTranslatedAttributes')) {
            throw new \InvalidArgumentException(get_class($model) . ' does not use the Translatable trait.');
        }

        $attributes = $model->getTranslatedAttributes();
        if (empty($attributes)) {
            return [
                'status'  => 'skipped',
                'path'    => null,
                'table'   => $model->getTranslationTable(),
                'message' => 'Model ' . get_class($model) . ' defines no $translatedAttributes.',
            ];
        }

        $targetDir = $this->resolveTargetPath($options['path'] ?? null);
        $table = !empty($options['table']) ? (string) $options['table'] : $model->getTranslationTable();
        $force = !empty($options['force']);
        $dryRun = !empty($options['dry_run']);
        $addColumns = !empty($options['add_columns']);
        $anonymous = array_key_exists('anonymous', $options)
            ? (bool) $options['anonymous']
            : (bool) (function_exists('config') ? config('translatable.migrations.anonymous', false) : false);

        if ($addColumns) {
            return $this->generateMissingColumnsMigration($model, $table, $targetDir, $force, $dryRun, $anonymous);
        }

        $existing = $this->findExistingMigration($targetDir, "create_{$table}_table.php");
        if ($existing !== null && !$force) {
            return [
                'status'  => 'exists',
                'path'    => $existing,
                'table'   => $table,
                'message' => "Migration already exists for [{$table}]: {$existing}",
            ];
        }

        $contents = $this->buildCreateMigrationStub($model, $table, $attributes, $anonymous);

        $fileName = $existing !== null
            ? basename($existing)
            : date('Y_m_d_His') . "_create_{$table}_table.php";

        $fullPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;

        if ($dryRun) {
            return [
                'status'   => 'dry_run',
                'path'     => $fullPath,
                'table'    => $table,
                'message'  => "Would generate migration: {$fullPath}",
                'contents' => $contents,
            ];
        }

        if (!$this->files->isDirectory($targetDir)) {
            $this->files->makeDirectory($targetDir, 0755, true);
        }

        $this->files->put($fullPath, $contents);

        return [
            'status'  => 'created',
            'path'    => $fullPath,
            'table'   => $table,
            'message' => "Created migration: {$fullPath}",
        ];
    }

    /**
     * Generate an incremental migration adding any newly declared translated columns.
     *
     * @param Model&TranslatableContract $model
     *
     * @return array{status: string, path: string|null, table: string, message: string, contents?: string}
     */
    protected function generateMissingColumnsMigration(
        Model $model,
        string $table,
        string $targetDir,
        bool $force,
        bool $dryRun,
        bool $anonymous
    ): array {
        $attributes = $model->getTranslatedAttributes();
        $missing = [];

        try {
            $conn = $model->getConnectionName();
            if (Schema::connection($conn)->hasTable($table)) {
                $existingCols = Schema::connection($conn)->getColumnListing($table);
                foreach ($attributes as $attr) {
                    if (!in_array($attr, $existingCols, true)) {
                        $missing[] = $attr;
                    }
                }
            } else {
                return [
                    'status'  => 'skipped',
                    'path'    => null,
                    'table'   => $table,
                    'message' => "Table [{$table}] does not exist yet. Run without --add-columns first.",
                ];
            }
        } catch (\Throwable $e) {
            return [
                'status'  => 'error',
                'path'    => null,
                'table'   => $table,
                'message' => "Unable to inspect table [{$table}]: " . $e->getMessage(),
            ];
        }

        if (empty($missing)) {
            return [
                'status'  => 'up_to_date',
                'path'    => null,
                'table'   => $table,
                'message' => "Table [{$table}] already contains all declared translated columns.",
            ];
        }

        $slug = 'add_columns_to_' . $table . '_table';
        $existing = $this->findExistingMigration($targetDir, "{$slug}.php");
        if ($existing !== null && !$force) {
            return [
                'status'  => 'exists',
                'path'    => $existing,
                'table'   => $table,
                'message' => "Incremental migration already exists for [{$table}]: {$existing}",
            ];
        }

        $contents = $this->buildAlterMigrationStub($model, $table, $missing, $anonymous);
        $fileName = $existing !== null ? basename($existing) : date('Y_m_d_His') . "_{$slug}.php";
        $fullPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;

        if ($dryRun) {
            return [
                'status'   => 'dry_run',
                'path'     => $fullPath,
                'table'    => $table,
                'message'  => "Would generate incremental migration: {$fullPath}",
                'contents' => $contents,
            ];
        }

        if (!$this->files->isDirectory($targetDir)) {
            $this->files->makeDirectory($targetDir, 0755, true);
        }

        $this->files->put($fullPath, $contents);

        return [
            'status'  => 'created',
            'path'    => $fullPath,
            'table'   => $table,
            'message' => "Created incremental migration: {$fullPath}",
        ];
    }

    /**
     * Build the full PHP code for a create_*_translations_table migration.
     *
     * @param Model&TranslatableContract $model
     * @param array<int, string>         $attributes
     */
    public function buildCreateMigrationStub(Model $model, string $table, array $attributes, bool $anonymous = false): string
    {
        $parentTable = $model->getTable();
        $parentKey = $model->getKeyName();
        $foreignKey = $model->getTranslationForeignKey();
        $localeKey = $model->getLocaleKey();
        $keyType = $model->getKeyType();

        $fkColumn = in_array($keyType, ['string', 'uuid'], true)
            ? "\$table->string('{$foreignKey}', 64);"
            : "\$table->unsignedBigInteger('{$foreignKey}');";

        $columnLines = [];
        foreach ($attributes as $attr) {
            $columnLines[] = '            ' . $this->buildColumnDefinition($model, $attr);
        }
        $columnsSql = implode("\n", $columnLines);

        $parentLocaleUnique = $this->shortenIndexName("{$table}_parent_locale_unique");
        $extraIndexes = [];

        if (in_array('slug', $attributes, true)) {
            $uniqueSlug = property_exists($model, 'uniqueLocalizedSlug') ? (bool) $model->uniqueLocalizedSlug : true;
            $slugIdxName = $this->shortenIndexName("{$table}_{$localeKey}_slug_unique");
            if ($uniqueSlug) {
                $extraIndexes[] = "            \$table->unique(['{$localeKey}', 'slug'], '{$slugIdxName}');";
            } else {
                $slugIdxName = $this->shortenIndexName("{$table}_{$localeKey}_slug_index");
                $extraIndexes[] = "            \$table->index(['{$localeKey}', 'slug'], '{$slugIdxName}');";
            }
        }

        $extraIndexesSql = empty($extraIndexes) ? '' : "\n" . implode("\n", $extraIndexes);

        $className = 'Create' . Str::studly($table) . 'Table';
        $header = $anonymous
            ? 'return new class extends Migration'
            : "class {$className} extends Migration";
        $footer = $anonymous ? '};' : '}';

        return <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

{$header}
{
    public function up(): void
    {
        if (Schema::hasTable('{$table}')) {
            return;
        }

        Schema::create('{$table}', function (Blueprint \$table) {
            \$table->id();
            {$fkColumn}
            \$table->string('{$localeKey}', 16)->index();

{$columnsSql}

            \$table->timestamps();

            \$table->foreign('{$foreignKey}')
                ->references('{$parentKey}')
                ->on('{$parentTable}')
                ->onDelete('cascade');

            \$table->unique(['{$foreignKey}', '{$localeKey}'], '{$parentLocaleUnique}');{$extraIndexesSql}
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$table}');
    }
{$footer}

PHP;
    }

    /**
     * Build the full PHP code for an incremental add-columns migration.
     *
     * @param Model&TranslatableContract $model
     * @param array<int, string>         $missingColumns
     */
    protected function buildAlterMigrationStub(Model $model, string $table, array $missingColumns, bool $anonymous): string
    {
        $upLines = [];
        $downLines = [];
        foreach ($missingColumns as $col) {
            $upLines[] = "            if (!Schema::hasColumn('{$table}', '{$col}')) {\n                " . $this->buildColumnDefinition($model, $col) . "\n            }";
            $downLines[] = "            if (Schema::hasColumn('{$table}', '{$col}')) {\n                \$table->dropColumn('{$col}');\n            }";
        }

        $upSql = implode("\n", $upLines);
        $downSql = implode("\n", $downLines);

        $className = 'AddColumnsTo' . Str::studly($table) . 'Table';
        $header = $anonymous
            ? 'return new class extends Migration'
            : "class {$className} extends Migration";
        $footer = $anonymous ? '};' : '}';

        return <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

{$header}
{
    public function up(): void
    {
        Schema::table('{$table}', function (Blueprint \$table) {
{$upSql}
        });
    }

    public function down(): void
    {
        Schema::table('{$table}', function (Blueprint \$table) {
{$downSql}
        });
    }
{$footer}

PHP;
    }

    /**
     * Determine column definition string for a translated attribute.
     */
    protected function buildColumnDefinition(Model $model, string $attribute): string
    {
        $explicit = [];
        if (property_exists($model, 'translatedAttributeTypes') && is_array($model->translatedAttributeTypes)) {
            $explicit = $model->translatedAttributeTypes;
        }

        if (isset($explicit[$attribute]) && is_string($explicit[$attribute])) {
            $type = trim($explicit[$attribute]);
            if (strpos($type, '$table->') === 0) {
                return rtrim($type, ';') . ';';
            }

            return "\$table->{$type}('{$attribute}')->nullable();";
        }

        $defaultStringLen = (int) (function_exists('config') ? config('translatable.migrations.default_string_length', 255) : 255);
        $lower = strtolower($attribute);

        if (in_array($lower, ['content', 'body', 'html', 'full_text', 'fulltext', 'article', 'text'], true) || Str::endsWith($lower, ['_content', '_body', '_html'])) {
            return "\$table->longText('{$attribute}')->nullable();";
        }

        if (in_array($lower, ['description', 'excerpt', 'summary', 'meta_description', 'og_description', 'intro', 'lead', 'caption', 'notes'], true)
            || Str::endsWith($lower, ['_description', '_excerpt', '_summary'])
        ) {
            return "\$table->text('{$attribute}')->nullable();";
        }

        if ($lower === 'slug' || Str::endsWith($lower, '_slug')) {
            return "\$table->string('{$attribute}', 191)->nullable();";
        }

        return "\$table->string('{$attribute}', {$defaultStringLen})->nullable();";
    }

    /**
     * Check if a migration file with matching suffix already exists in target directory.
     */
    public function findExistingMigration(string $directory, string $suffix): ?string
    {
        if (!$this->files->isDirectory($directory)) {
            return null;
        }

        foreach ($this->files->files($directory) as $file) {
            if (Str::endsWith($file->getFilename(), $suffix)) {
                return $file->getPathname();
            }
        }

        return null;
    }

    protected function resolveTargetPath(?string $path): string
    {
        if ($path !== null && trim($path) !== '') {
            return $path;
        }

        if (function_exists('database_path')) {
            return database_path('migrations');
        }

        return getcwd() . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
    }

    /**
     * Ensure index/constraint identifiers remain <= 64 chars (MySQL limit).
     */
    protected function shortenIndexName(string $name): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_]/', '_', $name) ?: $name;
        if (strlen($clean) <= 64) {
            return $clean;
        }

        $hash = substr(md5($clean), 0, 8);

        return substr($clean, 0, 55) . '_' . $hash;
    }
}
