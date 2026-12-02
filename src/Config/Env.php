<?php
declare(strict_types=1);

namespace Tabula17\Satelles\Utilis\Config;


/**
 * Lectura de configuración por variables de entorno, con carga opcional de
 * un archivo .env (sin dependencias externas).
 */
final class Env
{

    private function __construct()
    {
    }
    /**
     * Carga pares KEY=VALUE desde un archivo. No sobreescribe variables que ya
     * existan en el entorno del proceso.
     */
    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $pos = strpos($line, '=');

            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }

            if (
                strlen($value) >= 2
                && (($value[0] === '"' && str_ends_with($value, '"'))
                    || ($value[0] === "'" && str_ends_with($value, "'")))
            ) {
                $value = substr($value, 1, -1);
            }

            if (getenv($key) !== false) {
                continue;
            }

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    public static function string(string $key, ?string $default = null): ?string
    {
        $value = self::raw($key);

        return $value ?? $default;
    }

    public static function required(string $key): string
    {
        $value = self::raw($key);

        if ($value === null || $value === '') {
            throw new \RuntimeException("Falta la variable de entorno obligatoria: {$key}");
        }

        return $value;
    }

    public static function int(string $key, int $default): int
    {
        $value = self::raw($key);

        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return (int)$value;
    }

    /**
     * Lee un modo octal (por ejemplo 0660) sin confundirlo con el decimal 660.
     */
    public static function octal(string $key, int $default): int
    {
        $value = self::raw($key);

        if ($value === null) {
            return $default;
        }

        $value = trim($value);

        if ($value === '' || preg_match('/^0?[0-7]+$/', $value) !== 1) {
            return $default;
        }

        return (int)octdec($value);
    }

    public static function float(string $key, float $default): float
    {
        $value = self::raw($key);

        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return (float)$value;
    }

    public static function bool(string $key, bool $default): bool
    {
        $value = self::raw($key);

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private static function raw(string $key): ?string
    {
        $value = getenv($key);

        if ($value === false) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        }

        if (!is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }
}