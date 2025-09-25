<?php
session_start();

$uploads = 'uploads/';
if (!file_exists($uploads)) mkdir($uploads, 0755, true);

if (isset($_FILES['archivo'])) {
    $tmp = $_FILES['archivo']['tmp_name'];
    $name = basename($_FILES['archivo']['name']);
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $dest = $uploads . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
    
    if ($ext === 'gz') {
        $out = preg_replace('/\.gz$/i', '', $dest);
        $gz = gzopen($tmp, 'rb');
        $fout = fopen($out, 'wb');
        while (!gzeof($gz)) fwrite($fout, gzread($gz, 4096));
        gzclose($gz); fclose($fout);
        $_SESSION['csv_file'] = $out;
    } elseif ($ext === 'csv') {
        move_uploaded_file($tmp, $dest);
        $_SESSION['csv_file'] = $dest;
    }

    header('Location: proclogfilter.php');
}
?>
