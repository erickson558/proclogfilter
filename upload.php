<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

$uploads = 'uploads/';
if (!is_dir($uploads)) {
    mkdir($uploads, 0777, true);
}

// Validar archivo subido
if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] != 0) {
    die("❌ Error al subir el archivo.");
}

$nombreOriginal = $_FILES['archivo']['name'];
$tmpPath = $_FILES['archivo']['tmp_name'];
$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
$nombreBase = 'input_' . time();
$destino = $uploads . $nombreBase . '.' . $ext;

// Mover archivo temporal al directorio de trabajo
if (!move_uploaded_file($tmpPath, $destino)) {
    die("❌ No se pudo mover el archivo.");
}

// Procesar archivo según tipo
if ($ext === 'gz') {
    $csvPath = $uploads . $nombreBase . '.csv';
    $gz = @gzopen($destino, 'rb');
    if (!$gz) {
        unlink($destino);
        die("❌ El archivo .gz está corrupto o no es válido.");
    }

    $out = fopen($csvPath, 'w');
    while (!gzeof($gz)) {
        fwrite($out, gzread($gz, 4096));
    }
    gzclose($gz);
    fclose($out);
    unlink($destino);

    // Validar que el archivo descomprimido sea CSV
    $fh = fopen($csvPath, 'r');
    $header = fgetcsv($fh);
    fclose($fh);
    if (!is_array($header) || count($header) < 2) {
        unlink($csvPath);
        die("❌ El archivo .gz no contiene un CSV válido.");
    }

    $_SESSION['csv_file'] = $csvPath;

} elseif ($ext === 'csv') {
    // Validar CSV simple
    $fh = fopen($destino, 'r');
    $header = fgetcsv($fh);
    fclose($fh);
    if (!is_array($header) || count($header) < 2) {
        unlink($destino);
        die("❌ El archivo .csv no es válido.");
    }

    $_SESSION['csv_file'] = $destino;

} else {
    unlink($destino);
    die("❌ Formato no permitido. Solo .csv o .gz");
}

// Redirigir a visor principal
header("Location: proclogfilter.php");
exit;
