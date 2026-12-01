<?php

namespace Tabula17\Satelles\Utilis\Config;

class Utilities
{


    private function __construct()
    {
    }

    public static function env(string $name, ?string $default = null): array|string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            if ($default === null) {
                fwrite(STDERR, "Falta la variable de entorno {$name}.\n");
                exit(1);
            }

            return $default;
        }

        return $value;
    }
    public static function ini(string $name, ?string $default = null): array|string
    {
        $value = ini_get($name);
        if ($value === false || $value === '') {
            if ($default === null) {
                fwrite(STDERR, "Falta la configuración de PHP {$name}.\n");
                exit(1);
            }

            return $default;
        }

        return $value;
    }
    public static function parseIniFile(string $filePath): array
    {
        if (!file_exists($filePath)) {
            fwrite(STDERR, "El archivo de configuración {$filePath} no existe.\n");
            exit(1);
        }

        $config = parse_ini_file($filePath, true);
        if ($config === false) {
            fwrite(STDERR, "Error al analizar el archivo de configuración {$filePath}.\n");
            exit(1);
        }

        return $config;
    }
}