<?php
declare(strict_types=1);

namespace Crowd\Install;

use RuntimeException;
use Throwable;

/**
 * The app's own settings file for Crowd, `config/crowd.php`, written by
 * `bin/cake crowd install`. It returns `['Crowd' => [...]]`; its values
 * override the plugin's defaults, values in `config/app.php` or
 * `config/app_local.php` override them in turn.
 */
final class AppConfigFile
{
    /**
     * Folder of the file; null: the app's CONFIG folder. Tests point it
     * elsewhere.
     *
     * @var string|null
     */
    public static ?string $directory = null;

    /**
     * Folder of app.php and app_local.php; null: the app's CONFIG folder.
     *
     * @var string|null
     */
    public static ?string $appDirectory = null;

    /**
     * The file, or null when there is no config folder.
     *
     * @return string|null
     */
    public static function path(): ?string
    {
        $dir = static::$directory ?? (defined('CONFIG') ? CONFIG : null);

        return $dir === null ? null : rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'crowd.php';
    }

    /**
     * The settings in the file (below the `Crowd` key); empty without a file.
     *
     * @return array<array-key, mixed>
     */
    public static function read(): array
    {
        $path = static::path();
        if ($path === null || !is_file($path)) {
            return [];
        }
        $data = require $path;

        return is_array($data) && is_array($data['Crowd'] ?? null) ? $data['Crowd'] : [];
    }

    /**
     * Merge values into the file (lists replace the old ones) and write it.
     *
     * @param array<array-key, mixed> $values Values below `Crowd`
     * @return string The file
     * @throws \RuntimeException When it cannot be written
     */
    public static function write(array $values): string
    {
        $path = static::path();
        if ($path === null) {
            throw new RuntimeException('There is no config folder to write to.');
        }
        $data = static::merge(static::read(), $values);
        $php = "<?php\n"
            . "// Crowd settings of this app, written by `bin/cake crowd install` (you may\n"
            . "// edit them). They override the plugin's defaults; config/app.php and\n"
            . "// config/app_local.php override them.\n"
            . 'return ' . static::export(['Crowd' => $data]) . ";\n";
        set_error_handler(fn(): bool => true);
        try {
            $written = file_put_contents($path, $php);
        } finally {
            restore_error_handler();
        }
        if ($written === false) {
            throw new RuntimeException(sprintf('Cannot write %s.', $path));
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }

        return $path;
    }

    /**
     * Whether config/app.php or config/app_local.php set a key below
     * `Crowd`, e.g. 'manage.prefix': it would win over this file.
     *
     * @param string $key Dotted key below `Crowd`
     * @return bool
     */
    public static function setInApp(string $key): bool
    {
        $dir = static::$appDirectory ?? (defined('CONFIG') ? CONFIG : null);
        if ($dir === null) {
            return false;
        }
        $dir = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
        foreach (['app.php', 'app_local.php'] as $file) {
            if (!is_file($dir . $file)) {
                continue;
            }
            try {
                $data = (static fn(string $file): mixed => include $file)($dir . $file);
            } catch (Throwable) {
                continue;
            }
            $value = is_array($data) ? ($data['Crowd'] ?? null) : null;
            foreach (explode('.', $key) as $part) {
                if (!is_array($value) || !array_key_exists($part, $value)) {
                    continue 2;
                }
                $value = $value[$part];
            }

            return true;
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $base Base
     * @param array<array-key, mixed> $values Values
     * @return array<array-key, mixed>
     */
    protected static function merge(array $base, array $values): array
    {
        foreach ($values as $key => $value) {
            if (
                is_array($value) && is_array($base[$key] ?? null)
                && !array_is_list($value) && !array_is_list($base[$key])
            ) {
                $base[$key] = static::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * PHP source of a value, with short arrays.
     *
     * @param mixed $value Value
     * @param int $depth Indentation
     * @return string
     */
    protected static function export(mixed $value, int $depth = 0): string
    {
        if (!is_array($value)) {
            return var_export($value, true);
        }
        if ($value === []) {
            return '[]';
        }
        $pad = str_repeat('    ', $depth + 1);
        $list = array_is_list($value);
        $lines = [];
        foreach ($value as $key => $item) {
            $lines[] = $pad . ($list ? '' : var_export($key, true) . ' => ') . static::export($item, $depth + 1) . ',';
        }

        return "[\n" . implode("\n", $lines) . "\n" . str_repeat('    ', $depth) . ']';
    }
}
