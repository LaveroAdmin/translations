<?php

namespace LaveroAdmin\Admin\Translations\Migrations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Traits\Translatable;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

class ModelDiscovery
{
    /**
     * Discover all translatable models from explicit config and scanned paths.
     *
     * @param array<int, string>|null $extraPaths
     *
     * @return array<int, class-string<Model>>
     */
    public function discover(?array $extraPaths = null): array
    {
        $models = [];

        $configured = function_exists('config') ? config('translatable.models', []) : [];
        if (is_array($configured)) {
            foreach ($configured as $class) {
                if (is_string($class) && $this->isTranslatableModel($class)) {
                    $models[$class] = $class;
                }
            }
        }

        $paths = $extraPaths ?? (function_exists('config') ? config('translatable.model_paths', []) : []);
        if (!is_array($paths)) {
            $paths = [];
        }

        foreach ($paths as $path) {
            if (!is_string($path) || !is_dir($path)) {
                continue;
            }

            foreach ($this->scanDirectory($path) as $class) {
                if ($this->isTranslatableModel($class)) {
                    $models[$class] = $class;
                }
            }
        }

        return array_values($models);
    }

    /**
     * Resolve a model class from either a FQCN or a short model name (e.g. "Article").
     */
    public function resolve(string $modelName): ?string
    {
        $trimmed = ltrim(trim($modelName), '\\');
        if ($trimmed === '') {
            return null;
        }

        if ($this->isTranslatableModel($trimmed)) {
            return $trimmed;
        }

        // Check discovered models first by class basename (case-insensitive).
        $lowerTarget = strtolower($trimmed);
        foreach ($this->discover() as $class) {
            $base = class_basename($class);
            if (strtolower($base) === $lowerTarget || strtolower($class) === $lowerTarget) {
                return $class;
            }
        }

        // Fallback to common Laravel model namespaces.
        $candidates = [
            'App\\Models\\' . Str::studly($trimmed),
            'App\\' . Str::studly($trimmed),
        ];

        foreach ($candidates as $candidate) {
            if ($this->isTranslatableModel($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Determine whether a class is a concrete Eloquent model using Translatable.
     */
    public function isTranslatableModel(string $class): bool
    {
        if (!class_exists($class)) {
            return false;
        }

        try {
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || $reflection->isInterface() || $reflection->isTrait()) {
                return false;
            }

            if (!$reflection->isSubclassOf(Model::class)) {
                return false;
            }

            if ($reflection->implementsInterface(TranslatableContract::class)) {
                return true;
            }

            return in_array(Translatable::class, class_uses_recursive($class), true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Scan a directory recursively for PHP classes without blindly executing arbitrary scripts.
     *
     * @return array<int, string>
     */
    protected function scanDirectory(string $directory): array
    {
        $classes = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }

            $fqcn = $this->extractClassFromFile($file->getPathname());
            if ($fqcn !== null) {
                $classes[] = $fqcn;
            }
        }

        return $classes;
    }

    protected function extractClassFromFile(string $filePath): ?string
    {
        $content = @file_get_contents($filePath);
        if (!is_string($content) || $content === '') {
            return null;
        }

        $namespace = '';
        if (preg_match('/^\s*namespace\s+([^;\s]+)\s*;/m', $content, $nsMatch) === 1) {
            $namespace = trim($nsMatch[1]);
        }

        if (preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $content, $clsMatch) !== 1) {
            return null;
        }

        $class = trim($clsMatch[1]);

        return $namespace !== '' ? $namespace . '\\' . $class : $class;
    }
}
