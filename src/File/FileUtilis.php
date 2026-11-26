<?php

namespace Tabula17\Satelles\Utilis\File;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tabula17\Satelles\Utilis\Exception\InvalidArgumentException;
use Tabula17\Satelles\Utilis\Exception\RuntimeException;

/** Utilidades para recorrer y buscar archivos. */
class FileUtilis
{

    private function __construct()
    {
    }

    /** Devuelve todas las coincidencias, conservando el orden de glob en cada directorio. */
    public static function glob_recursive($pattern, $flags = 0): false|array
    {
        return iterator_to_array(self::iterate_recursive($pattern, $flags), false);
    }

    /**
     * @param $pattern
     * @param $flags
     * @param $files
     * @return void
     */
    public static function glob_recursive_collect($pattern, $flags, &$files): void
    {
        foreach (self::iterate_recursive($pattern, $flags) as $file) {
            $files[] = $file;
        }
    }

    /**
     * Recorre en profundidad sin acumular los resultados. No sigue enlaces a directorios
     * ni entra en directorios ocultos; glob fallidos se tratan como listas vacías.
     * Los filtros de tamaño y modificación consultan metadatos solo cuando se solicitan.
     * La extensión se compara sin punto inicial y sin distinguir mayúsculas.
     *
     * @return \Generator<string>
     */
    public static function iterate_recursive(
        string  $pattern,
        int     $flags = 0,
        ?string $extension = null,
        ?int    $minSize = null,
        ?int    $maxSize = null,
        ?int    $modifiedSince = null,
        ?int    $modifiedUntil = null
    ): \Generator
    {
        if (($minSize !== null && $minSize < 0) || ($maxSize !== null && $maxSize < 0)
            || ($minSize !== null && $maxSize !== null && $minSize > $maxSize)
            || ($modifiedSince !== null && $modifiedUntil !== null && $modifiedSince > $modifiedUntil)) {
            throw new \InvalidArgumentException('Rango de filtros inválido');
        }

        $patterns = [$pattern];
        while ($patterns !== []) {
            $current = array_pop($patterns);
            foreach (glob($current, $flags) ?: [] as $file) {
                if ($extension !== null && strcasecmp(pathinfo($file, PATHINFO_EXTENSION), ltrim($extension, '.')) !== 0) {
                    continue;
                }
                if ($minSize !== null || $maxSize !== null || $modifiedSince !== null || $modifiedUntil !== null) {
                    $stat = @stat($file);
                    if ($stat === false || ($minSize !== null && $stat['size'] < $minSize)
                        || ($maxSize !== null && $stat['size'] > $maxSize)
                        || ($modifiedSince !== null && $stat['mtime'] < $modifiedSince)
                        || ($modifiedUntil !== null && $stat['mtime'] > $modifiedUntil)) {
                        continue;
                    }
                }
                yield $file;
            }
            $children = glob(dirname($current) . '/*', GLOB_ONLYDIR | GLOB_NOSORT) ?: [];
            foreach (array_reverse($children) as $dir) {
                if (!is_link($dir)) {
                    $patterns[] = $dir . '/' . basename($current);
                }
            }
        }
    }

    /**
     * @param string $path
     * @param string $pattern
     * @return string|null
     */
    public static function find_recursive(string $path, string $pattern): ?string
    {
        foreach (self::iterate_recursive($path) as $file) {
            if (fnmatch($pattern, $file)) {
                return $file;
            }
        }
        return null;
    }

    /** Comprueba si alguna ruta completa coincide con el patrón fnmatch. */
    public static function exists_recursive(string $path, string $pattern): bool
    {
        return self::find_recursive($path, $pattern) !== null;
    }

    /**
     * Comprueba si un directorio está vacío
     * @param string $dir
     * @return bool
     * @throws InvalidArgumentException
     */
    public static function is_empty(string $dir): bool
    {
        if (!is_dir($dir) || !is_readable($dir)) {
            throw new InvalidArgumentException("La ruta no es un directorio válido o legible.");
        }

        $iterator = new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS);
        return !$iterator->valid();
    }

    /**
     * Elimina todo el contenido de un directorio, conservando el directorio en sí.
     * Recorre de forma diferida y en orden hijo-primero para poder borrar los
     * subdirectorios sin acumular rutas ni usar recursión PHP. Los enlaces
     * simbólicos se eliminan sin seguirlos, por lo que no se recorren ciclos ni
     * se toca un directorio ajeno al que se está vaciando.
     *
     * Un fallo puede dejar el directorio parcialmente vaciado.
     *
     * @return int Número de archivos, enlaces y directorios eliminados.
     * @throws InvalidArgumentException si la ruta no es un directorio local válido, legible y escribible.
     * @throws RuntimeException si no se puede recorrer o eliminar alguna entrada.
     */
    public static function empty_dir(string $dir): int
    {
        if ($dir === '' || str_contains($dir, "\0") || str_contains($dir, '://')
            || !is_dir($dir) || is_link($dir)) {
            throw new InvalidArgumentException('La ruta no es un directorio válido.');
        }
        if (!is_readable($dir) || !is_writable($dir)) {
            throw new InvalidArgumentException('El directorio no es legible y escribible.');
        }

        $removed = 0;
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $dir,
                    FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO
                ),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $entry) {
                $path = $entry->getPathname();
                $deleted = ($entry->isDir() && !$entry->isLink())
                    ? @rmdir($path)
                    : @unlink($path);
                if (!$deleted) {
                    throw new RuntimeException("No se pudo eliminar: $path");
                }
                $removed++;
            }
        } catch (\RuntimeException $exception) {
            throw new RuntimeException("No se pudo vaciar el directorio: $dir", 0, $exception);
        }
        return $removed;
    }
}