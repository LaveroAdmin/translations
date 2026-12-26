<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTranslatableLocalesTable extends Migration
{
    public function up(): void
    {
        $tableName = config('translatable.database_locales_table', 'translatable_locales');
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if ($schema->hasTable($tableName)) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name', 100);
            $table->string('native_name', 100)->nullable();
            $table->string('flag', 16)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_fallback')->default(false);
            $table->boolean('enabled')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tableName = config('translatable.database_locales_table', 'translatable_locales');
        $connection = config('admin.database.connection') ?: config('database.default');

        Schema::connection($connection)->dropIfExists($tableName);
    }
}
