<?php
session_start();
$progresoArchivo = 'progreso_' . session_id() . '.txt';
$progreso = 0;
if (file_exists($progresoArchivo)) {
    $progreso = (int)file_get_contents($progresoArchivo);
}
header('Content-Type: application/json');
echo json_encode(array('porcentaje' => $progreso));
?>
