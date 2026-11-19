<?php

require __DIR__.'/../vendor/autoload.php';

use Tabula17\Satelles\Utilis\File\FileUtilis;
use Tabula17\Satelles\Utilis\File\FileStreams;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir().'/file-utilis-'.bin2hex(random_bytes(8));
mkdir($root);
mkdir($root.'/child');
mkdir($root.'/.hidden');
file_put_contents($root.'/a.txt', 'abc');
file_put_contents($root.'/child/b.TXT', '12345');
file_put_contents($root.'/.hidden/c.txt', 'hidden');
symlink($root, $root.'/child/cycle');

try {
    $pattern = $root.'/*';
    $paths = FileUtilis::glob_recursive($pattern);
    check(in_array($root.'/a.txt', $paths, true), 'Archivo raíz ausente');
    check(in_array($root.'/child/b.TXT', $paths, true), 'Archivo anidado ausente');
    check(!in_array($root.'/.hidden/c.txt', $paths, true), 'Se recorrió un directorio oculto');
    check(count($paths) < 10, 'Se siguió un ciclo');
    check(FileUtilis::find_recursive($pattern, '*/b.TXT') === $root.'/child/b.TXT', 'Búsqueda incorrecta');
    check(!FileUtilis::exists_recursive($pattern, '*/missing'), 'Existencia incorrecta');
    $filtered = iterator_to_array(FileUtilis::iterate_recursive($pattern, extension: '.txt', minSize: 4, maxSize: 5), false);
    check($filtered === [$root.'/child/b.TXT'], 'Filtros incorrectos');
    check(iterator_to_array(FileUtilis::iterate_recursive($pattern, modifiedSince: time() + 100), false) === [], 'Filtro de fecha incorrecto');
    try {
        iterator_to_array(FileUtilis::iterate_recursive($pattern, minSize: 5, maxSize: 4));
        throw new RuntimeException('No se rechazó el rango inválido');
    } catch (InvalidArgumentException $expected) {
    }
    $collected = ['initial'];
    FileUtilis::glob_recursive_collect($pattern, 0, $collected);
    check($collected === array_merge(['initial'], $paths), 'Acumulación incompatible');
    check(iterator_to_array(FileStreams::readChunks($root.'/a.txt', 2)) === ['ab', 'c'], 'Lectura por bloques incorrecta');
    check(FileStreams::copy($root.'/a.txt', $root.'/copy', 2) === 3, 'Copia incorrecta');
    try {
        FileStreams::copy($root.'/a.txt', $root.'/a.txt');
        throw new RuntimeException('No se rechazó la copia sobre sí mismo');
    } catch (InvalidArgumentException $expected) {
    }
    check(file_get_contents($root.'/a.txt') === 'abc', 'La copia alteró el origen');
    check(FileStreams::writeAtomic($root.'/copy', ['de', 'f']) === 3, 'Escritura atómica incorrecta');
    try {
        FileStreams::writeAtomic($root.'/copy', ['partial', 123]);
        throw new RuntimeException('No se rechazó un bloque inválido');
    } catch (InvalidArgumentException $expected) {
    }
    check(file_get_contents($root.'/copy') === 'def', 'El fallo alteró el destino');
    check(glob($root.'/.filestreams-*') === [], 'Temporal sin eliminar');
} finally {
    if (file_exists($root.'/copy')) {
        unlink($root.'/copy');
    }
    unlink($root.'/child/cycle');
    unlink($root.'/child/b.TXT');
    unlink($root.'/.hidden/c.txt');
    unlink($root.'/a.txt');
    rmdir($root.'/child');
    rmdir($root.'/.hidden');
    rmdir($root);
}

print "FileUtilis: OK\n";