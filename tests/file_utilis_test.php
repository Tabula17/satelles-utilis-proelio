<?php

require __DIR__.'/../vendor/autoload.php';

use Tabula17\Satelles\Utilis\File\FileUtilis;
use Tabula17\Satelles\Utilis\File\FileStreams;
use Tabula17\Satelles\Utilis\Exception\InvalidArgumentException as UtilisInvalidArgumentException;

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

$emptyRoot = sys_get_temp_dir().'/file-utilis-empty-'.bin2hex(random_bytes(8));
$outside = sys_get_temp_dir().'/file-utilis-outside-'.bin2hex(random_bytes(8));
mkdir($emptyRoot);
mkdir($emptyRoot.'/child');
mkdir($emptyRoot.'/child/deep');
mkdir($emptyRoot.'/.hidden');
mkdir($outside);
file_put_contents($emptyRoot.'/a.txt', 'a');
file_put_contents($emptyRoot.'/child/b.txt', 'bb');
file_put_contents($emptyRoot.'/child/deep/c.txt', 'ccc');
file_put_contents($emptyRoot.'/.hidden/secret', 'dddd');
file_put_contents($outside.'/keep.txt', 'keep');
symlink($emptyRoot, $emptyRoot.'/child/cycle');
symlink($emptyRoot.'/a.txt', $emptyRoot.'/child/link');
symlink($outside, $emptyRoot.'/outside-link');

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
    check(FileUtilis::empty_dir($emptyRoot) === 10, 'Conteo de eliminación incorrecto');
    check(is_dir($emptyRoot) && FileUtilis::is_empty($emptyRoot), 'El directorio no quedó vacío');
    check(file_exists($outside.'/keep.txt'), 'Se siguió un enlace a otro directorio');
    try {
        FileUtilis::empty_dir($emptyRoot.'/no-existe');
        throw new RuntimeException('No se rechazó una ruta inválida');
    } catch (UtilisInvalidArgumentException $expected) {
    }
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
    rmdir($emptyRoot);
    unlink($outside.'/keep.txt');
    rmdir($outside);
}

print "FileUtilis: OK\n";