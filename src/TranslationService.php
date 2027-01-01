<?php

namespace LaveroAdmin\Admin\Translations;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

class TranslationService
{
    /**
     * Get path to language files.
     *
     * @return string
     */
    public function getLangPath(): string
    {
        if (function_exists('lang_path') && File::isDirectory(lang_path())) {
            return lang_path();
        }

        if (File::isDirectory(base_path('lang'))) {
            return base_path('lang');
        }

        return resource_path('lang');
    }

    /**
     * Get list of available locales.
     *
     * @return array
     */
    public function getLocales(): array
    {
        $path = $this->getLangPath();
        $locales = [];

        if (File::isDirectory($path)) {
            $dirs = File::directories($path);
            foreach ($dirs as $dir) {
                $name = basename($dir);
                if ($name === 'vendor') {
                    continue;
                }
                $locales[] = $name;
            }

            $vendorPath = $path . '/vendor';
            if (File::isDirectory($vendorPath)) {
                foreach (File::directories($vendorPath) as $namespaceDir) {
                    foreach (File::directories($namespaceDir) as $localeDir) {
                        $locales[] = basename($localeDir);
                    }
                }
            }

            $jsonFiles = File::glob($path . '/*.json');
            foreach ($jsonFiles as $file) {
                $locales[] = pathinfo($file, PATHINFO_FILENAME);
            }
        }

        $locales = array_unique(array_filter($locales));
        if (empty($locales)) {
            $locales = ['en', 'ru'];
        }

        sort($locales);

        return $locales;
    }

    /**
     * Get translation groups/files, including published `vendor/<namespace>/<group>` files.
     *
     * @return array<int, string>
     */
    public function getGroups(): array
    {
        $path = $this->getLangPath();
        $groups = [];

        if (File::isDirectory($path)) {
            foreach (File::directories($path) as $dir) {
                $dirName = basename($dir);
                if ($dirName === 'vendor') {
                    continue;
                }

                foreach (File::files($dir) as $file) {
                    if ($file->getExtension() === 'php') {
                        $groups[] = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                    }
                }
            }

            $vendorPath = $path . '/vendor';
            if (File::isDirectory($vendorPath)) {
                foreach (File::directories($vendorPath) as $namespaceDir) {
                    $namespace = basename($namespaceDir);
                    if (!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $namespace)) {
                        continue;
                    }

                    foreach (File::directories($namespaceDir) as $localeDir) {
                        foreach (File::files($localeDir) as $file) {
                            if ($file->getExtension() !== 'php') {
                                continue;
                            }

                            $name = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                            if (preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $name)) {
                                $groups[] = 'vendor/' . $namespace . '/' . $name;
                            }
                        }
                    }
                }
            }

            if (count(File::glob($path . '/*.json')) > 0) {
                $groups[] = '_json';
            }
        }

        $groups = array_unique(array_filter($groups));
        if (empty($groups)) {
            $groups = ['admin', 'auth', 'pagination', 'validation'];
        }

        sort($groups);

        return $groups;
    }

    /**
     * Load translations comparison between source and target locale.
     *
     * @param string $sourceLocale
     * @param string $targetLocale
     * @param string $group
     * @return array
     */
    public function loadTranslations(string $sourceLocale, string $targetLocale, string $group): array
    {
        $sourceArray = $this->loadFile($sourceLocale, $group);
        $targetArray = $this->loadFile($targetLocale, $group);

        $flatSource = Arr::dot($sourceArray);
        $flatTarget = Arr::dot($targetArray);

        $allKeys = array_unique(array_merge(array_keys($flatSource), array_keys($flatTarget)));
        sort($allKeys);

        $result = [];
        $translatedCount = 0;

        foreach ($allKeys as $key) {
            $sourceVal = $flatSource[$key] ?? '';
            $targetVal = $flatTarget[$key] ?? '';
            $isMissing = ($targetVal === '' || $targetVal === null);

            if (!$isMissing) {
                $translatedCount++;
            }

            $result[] = [
                'key'        => $key,
                'source'     => is_array($sourceVal) ? json_encode($sourceVal, JSON_UNESCAPED_UNICODE) : (string)$sourceVal,
                'target'     => is_array($targetVal) ? json_encode($targetVal, JSON_UNESCAPED_UNICODE) : (string)$targetVal,
                'is_missing' => $isMissing,
            ];
        }

        $totalCount = count($allKeys);
        $percent = $totalCount > 0 ? round(($translatedCount / $totalCount) * 100) : 100;

        return [
            'items'            => $result,
            'total'            => $totalCount,
            'translated_count' => $translatedCount,
            'missing_count'    => $totalCount - $translatedCount,
            'percent'          => $percent,
        ];
    }

    /**
     * Load raw translation file.
     *
     * @param string $locale
     * @param string $group
     * @return array
     */
    /**
     * Validate a translation locale segment against path traversal.
     *
     * @param string $locale Locale code.
     *
     * @return string
     *
     * @throws \InvalidArgumentException When the locale code is invalid.
     */
    protected function validateLocale(string $locale): string
    {
        if (!preg_match('/\A[a-zA-Z0-9_-]{2,16}\z/', $locale)) {
            throw new \InvalidArgumentException('Invalid locale identifier.');
        }

        return $locale;
    }

    /**
     * Validate a translation group name against path traversal.
     *
     * @param string $group Group name or `_json`.
     *
     * @return string
     *
     * @throws \InvalidArgumentException When the group name is invalid.
     */
    protected function validateGroup(string $group): string
    {
        if ($group === '_json') {
            return $group;
        }

        if (preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $group)) {
            return $group;
        }

        if (preg_match('/\Avendor\/[a-zA-Z0-9_-]{1,64}\/[a-zA-Z0-9_-]{1,64}\z/', $group)) {
            return $group;
        }

        throw new \InvalidArgumentException('Invalid translation group identifier.');
    }

    /**
     * Resolve the directory and PHP file path for a standard or published vendor group.
     *
     * @param string $locale Validated locale code.
     * @param string $group  Validated group name (`admin` or `vendor/<namespace>/<file>`).
     *
     * @return array{dir: string, file: string}
     */
    protected function resolveGroupFile(string $locale, string $group): array
    {
        $path = $this->getLangPath();

        if (str_starts_with($group, 'vendor/')) {
            [, $namespace, $name] = explode('/', $group, 3);
            $dir = $path . '/vendor/' . $namespace . '/' . $locale;

            return [
                'dir'  => $dir,
                'file' => $dir . '/' . $name . '.php',
            ];
        }

        $dir = $path . '/' . $locale;

        return [
            'dir'  => $dir,
            'file' => $dir . '/' . $group . '.php',
        ];
    }

    /**
     * Verify a target file path stays inside the configured language directory.
     *
     * @param string $candidate Absolute path candidate.
     *
     * @return string
     *
     * @throws \InvalidArgumentException When the resolved path escapes the language directory.
     */
    protected function assertInsideLangPath(string $candidate): string
    {
        $root = realpath($this->getLangPath());
        if ($root === false) {
            throw new \InvalidArgumentException('Language directory does not exist.');
        }

        $root = rtrim($root, DIRECTORY_SEPARATOR);
        $real = realpath($candidate);
        if ($real !== false) {
            if (strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
                throw new \InvalidArgumentException('Translation file path escapes language directory.');
            }

            return $real;
        }

        $parent = realpath(dirname($candidate));
        if ($parent === false || ($parent !== $root && strpos($parent, $root . DIRECTORY_SEPARATOR) !== 0)) {
            throw new \InvalidArgumentException('Translation file path escapes language directory.');
        }

        return $parent . DIRECTORY_SEPARATOR . basename($candidate);
    }

    protected function loadFile(string $locale, string $group): array
    {
        $locale = $this->validateLocale($locale);
        $group = $this->validateGroup($group);
        $path = $this->getLangPath();

        if ($group === '_json') {
            $candidate = $path . '/' . $locale . '.json';
            if (!File::exists($candidate)) {
                return [];
            }

            $file = $this->assertInsideLangPath($candidate);
            return json_decode(File::get($file), true) ?: [];
        }

        $resolved = $this->resolveGroupFile($locale, $group);
        if (!File::exists($resolved['file'])) {
            return [];
        }

        $file = $this->assertInsideLangPath($resolved['file']);
        $data = include $file;

        return is_array($data) ? $data : [];
    }

    /**
     * Save translation keys into file.
     *
     * @param string               $locale       Target locale code.
     * @param string               $group        Group name (`admin`, `_json`, or `vendor/<namespace>/<file>`).
     * @param array<string, mixed> $translations Key/value pairs to merge into the file.
     *
     * @return bool
     */
    public function saveTranslations(string $locale, string $group, array $translations): bool
    {
        $locale = $this->validateLocale($locale);
        $group = $this->validateGroup($group);
        $path = $this->getLangPath();

        if ($group === '_json') {
            $file = $this->assertInsideLangPath($path . '/' . $locale . '.json');
            $existing = File::exists($file) ? (json_decode(File::get($file), true) ?: []) : [];
            $merged = array_merge($existing, $translations);
            ksort($merged);

            return (bool)File::put($file, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $resolved = $this->resolveGroupFile($locale, $group);
        $dir = $resolved['dir'];
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $file = $this->assertInsideLangPath($resolved['file']);
        $existing = File::exists($file) ? (include $file) : [];
        if (!is_array($existing)) {
            $existing = [];
        }

        $flatExisting = Arr::dot($existing);
        foreach ($translations as $key => $val) {
            $flatExisting[$key] = $val;
        }

        $nested = [];
        foreach ($flatExisting as $key => $val) {
            Arr::set($nested, $key, $val);
        }

        $export = $this->prettyPhpExport($nested);
        $content = "<?php\n\nreturn " . $export . ";\n";

        $tmpFile = tempnam($dir, 'lang_');
        if ($tmpFile !== false && File::put($tmpFile, $content) !== false) {
            @chmod($tmpFile, 0644);
            return @rename($tmpFile, $file);
        }

        return (bool) File::put($file, $content);
    }

    /**
     * Pretty print array as clean PHP syntax.
     *
     * @param array $expression
     * @param int $level
     * @return string
     */
    protected function prettyPhpExport(array $expression, int $level = 1): string
    {
        $indent = str_repeat('    ', $level);
        $prevIndent = str_repeat('    ', $level - 1);

        $entries = [];
        foreach ($expression as $key => $val) {
            $k = is_int($key) ? $key : "'" . addcslashes($key, "'\\") . "'";
            if (is_array($val)) {
                $entries[] = "{$indent}{$k} => " . $this->prettyPhpExport($val, $level + 1);
            } else {
                $v = "'" . addcslashes((string)$val, "'\\") . "'";
                $entries[] = "{$indent}{$k} => {$v},";
            }
        }

        return "[\n" . implode("\n", $entries) . "\n{$prevIndent}]" . ($level > 1 ? ',' : '');
    }
}
