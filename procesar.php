<?php
session_start();
ini_set("memory_limit", "512M");
ini_set("max_execution_time", 300);

$archivo = $_GET['archivo'];
$ruta = 'uploads/' . basename($archivo);
$isGz = strtolower(pathinfo($ruta, PATHINFO_EXTENSION)) === 'gz';
$handle = $isGz ? gzopen($ruta, 'r') : fopen($ruta, 'r');
$progresoArchivo = 'progreso_' . session_id() . '.txt';
$columnas_salida = array('TransactionId','Instance','Operation','Status','User','Protocol','Target','StartTime','ExecuteTime','ResponseCode','FullRequest','FullResponse','ReplyTo_URL');
$salida = array();
$total = 0;

function extraerReplyTo($xml) {
    if (preg_match('/<(?:\w+:)?ReplyTo[^>]*>\s*<(?:\w+:)?Address[^>]*>(.*?)<\/(?:\w+:)?Address>/', $xml, $m)) {
        return trim($m[1]);
    }
    return '';
}

function actualizarProgreso($p) {
    global $progresoArchivo;
    file_put_contents($progresoArchivo, $p);
}

// Limpiar archivos antiguos
foreach (glob("fallidos_*.csv") as $f) {
    if (filemtime($f) < time() - 3600) unlink($f);
}
foreach (glob("progreso_*.txt") as $f) {
    if (filemtime($f) < time() - 3600) unlink($f);
}

// Mantener solo los 3 más recientes
$archs = glob("fallidos_*.csv");
usort($archs, function($a, $b) { return filemtime($b) - filemtime($a); });
foreach (array_slice($archs, 3) as $old) unlink($old);

if ($handle) {
    $nombre_csv = 'fallidos_' . date('Ymd_His') . '.csv';
    $fp = fopen($nombre_csv, 'w');
    fputcsv($fp, $columnas_salida);

    $indices = array();
    $linea = 0;

    while (($campos = fgetcsv($handle, 0, ',', '"')) !== false) {
        $linea++;
        if (empty($indices)) {
            foreach ($columnas_salida as $col) $indices[$col] = array_search($col, $campos);
            continue;
        }

        $status = isset($campos[$indices['Status']]) ? trim($campos[$indices['Status']]) : '';
        if ($status !== 'FAILED') continue;

        $full = isset($campos[$indices['FullRequest']]) ? $campos[$indices['FullRequest']] : '';
        $reply = extraerReplyTo($full);
        if ($reply == '') continue;

        $fila = array();
        foreach ($columnas_salida as $col) {
            $fila[] = ($col == 'ReplyTo_URL') ? $reply : (isset($campos[$indices[$col]]) ? $campos[$indices[$col]] : '');
        }

        fputcsv($fp, $fila);
        $salida[] = $fila;
        $total++;

        if ($linea % 500 == 0) actualizarProgreso(min(99, round(log($linea + 1) * 10)));
    }

    $isGz ? gzclose($handle) : fclose($handle);
    fclose($fp);
    if (file_exists($progresoArchivo)) unlink($progresoArchivo);

    echo json_encode(array(
        'total' => $total,
        'archivo' => $nombre_csv,
        'columnas' => $columnas_salida,
        'datos' => $salida
    ));
}
