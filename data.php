<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['csv_file']) || !file_exists($_SESSION['csv_file'])) {
    echo json_encode([
        "data" => [],
        "recordsTotal" => 0,
        "recordsFiltered" => 0,
        "error" => "Archivo CSV no disponible"
    ]);
    exit;
}

$csv_file = $_SESSION['csv_file'];

// Si se piden solo headers
if (isset($_GET['action']) && $_GET['action'] === 'headers') {
    $fh = fopen($csv_file, 'r');
    $headers = fgetcsv($fh);
    fclose($fh);
    echo json_encode($headers);
    exit;
}

// Parámetros de DataTables
$start = isset($_POST['start']) ? intval($_POST['start']) : 0;
$length = isset($_POST['length']) ? intval($_POST['length']) : 25;
$searchCols = isset($_POST['columns']) ? $_POST['columns'] : [];

$filters = array();
foreach ($searchCols as $i => $col) {
    $val = trim($col['search']['value']);
    if ($val !== '') {
        $filters[$i] = strtolower($val);
    }
}

// Leer archivo
$fh = fopen($csv_file, 'r');
if (!$fh) {
    echo json_encode([
        "data" => [],
        "recordsTotal" => 0,
        "recordsFiltered" => 0,
        "error" => "No se pudo abrir el archivo"
    ]);
    exit;
}

$headers = fgetcsv($fh);
$data = array();
$total = 0;
$filtered = 0;

while (($row = fgetcsv($fh)) !== false) {
    $total++;
    $assoc = array();
    foreach ($headers as $i => $h) {
        $assoc[$h] = isset($row[$i]) ? $row[$i] : '';
    }

    $match = true;
    foreach ($filters as $i => $val) {
        $column = $headers[$i];
        if (stripos(strtolower($assoc[$column]), $val) === false) {
            $match = false;
            break;
        }
    }

    if ($match) {
        $data[] = $assoc;
        $filtered++;
    }
}
fclose($fh);

// Paginación
$pageData = array_slice($data, $start, $length);

// Enviar a DataTables
echo json_encode([
    "data" => array_values($pageData),
    "recordsTotal" => $total,
    "recordsFiltered" => $filtered
]);
