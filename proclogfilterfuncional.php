<?php
session_start();
ini_set('memory_limit', '-1');
ini_set('max_execution_time', 300);

function descomprimirGZ($origen, $destino) {
    $gz = gzopen($origen, 'rb');
    $out = fopen($destino, 'wb');
    while (!gzeof($gz)) fwrite($out, gzread($gz, 4096));
    fclose($out); 
    gzclose($gz);
}

function limpiarUploads($dir = 'uploads') {
    $archivos = glob("$dir/*.csv");
    usort($archivos, function($a, $b) { return filemtime($b) - filemtime($a); });
    foreach (array_slice($archivos, 3) as $oldFile) unlink($oldFile);
    
    $jsonFiles = glob("$dir/cache_*.json");
    foreach ($jsonFiles as $file) {
        if (isset($_SESSION['json_cache']) && $file !== $_SESSION['json_cache']) {
            unlink($file);
        }
    }
}

if (!file_exists('uploads')) mkdir('uploads');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo'])) {
    $tmp = $_FILES['archivo']['tmp_name'];
    $name = $_FILES['archivo']['name'];
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $dest = 'uploads/' . time() . '_' . basename($name, ".$ext") . '.csv';

    if ($ext === 'gz') descomprimirGZ($tmp, $dest);
    else move_uploaded_file($tmp, $dest);

    $_SESSION['csv_file'] = $dest;

    $f = fopen($dest, 'r');
    
    // CORRECCIÓN CLAVE: Manejo adecuado del BOM y lectura de encabezados
    $bom = pack('H*','EFBBBF');
    $firstLine = fgets($f);
    $hasBom = strpos($firstLine, $bom) === 0;
    
    // Volver al inicio del archivo
    rewind($f);
    
    // Leer encabezados
    $header = fgetcsv($f);
    
    // Si hay BOM, limpiar el primer campo
    if ($hasBom && !empty($header[0])) {
        $header[0] = preg_replace('/\x{FEFF}/u', '', $header[0]);
    }
    
    // Leer datos
    $data = [];
    while (($line = fgetcsv($f)) !== false) {
        $data[] = $line;
    }
    fclose($f);

    $json_data = array('header' => $header, 'data' => $data);
    $json_path = 'uploads/cache_' . time() . '.json';
    file_put_contents($json_path, json_encode($json_data));
    $_SESSION['json_cache'] = $json_path;

    limpiarUploads();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

$json_file = isset($_SESSION['json_cache']) ? $_SESSION['json_cache'] : '';
$json_data = array();
if ($json_file && file_exists($json_file)) {
    $json_content = file_get_contents($json_file);
    $json_data = json_decode($json_content, true);
}

function ultimosArchivos($dir = 'uploads') {
    $archivos = glob("$dir/*.csv");
    usort($archivos, function($a, $b) { return filemtime($b) - filemtime($a); });
    return array_slice($archivos, 0, 3);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>📁 Visor CSV Proclog</title>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --accent: #1abc9c;
            --dark: #1a252f;
            --light: #ecf0f1;
            --danger: #e74c3c;
            --warning: #f39c12;
            --success: #27ae60;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, var(--dark) 0%, var(--primary) 100%);
            color: var(--light);
            min-height: 100vh;
            padding: 20px;
            line-height: 1.6;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        header {
            text-align: center;
            padding: 30px 20px;
            margin-bottom: 30px;
            background: rgba(26, 37, 47, 0.85);
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            border-bottom: 3px solid var(--accent);
            position: relative;
            overflow: hidden;
        }
        
        header::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, var(--accent), var(--secondary));
        }
        
        h1 {
            font-size: 2.8rem;
            margin-bottom: 10px;
            color: white;
            text-shadow: 0 0 15px rgba(52, 152, 219, 0.7);
        }
        
        .subtitle {
            font-size: 1.2rem;
            color: var(--accent);
            max-width: 800px;
            margin: 0 auto;
            font-weight: 300;
        }
        
        .card {
            background: rgba(30, 40, 50, 0.85);
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            border: 1px solid rgba(127, 140, 141, 0.2);
        }
        
        .card-header {
            padding: 20px 30px;
            background: rgba(23, 32, 42, 0.9);
            border-bottom: 1px solid rgba(127, 140, 141, 0.3);
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .card-header h2 {
            font-size: 1.6rem;
            color: var(--accent);
            font-weight: 600;
        }
        
        .card-body {
            padding: 30px;
        }
        
        .upload-form {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 25px;
            max-width: 600px;
            margin: 0 auto;
        }
        
        .file-input-wrapper {
            width: 100%;
            position: relative;
        }
        
        .file-input {
            width: 100%;
            padding: 18px 20px;
            background: rgba(15, 25, 35, 0.7);
            border: 2px dashed var(--accent);
            border-radius: 12px;
            color: var(--light);
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }
        
        .file-input:hover {
            background: rgba(20, 35, 50, 0.9);
            border-color: var(--secondary);
            transform: translateY(-3px);
        }
        
        .submit-btn {
            background: linear-gradient(135deg, var(--accent), var(--secondary));
            color: white;
            border: none;
            padding: 15px 35px;
            font-size: 1.2rem;
            border-radius: 50px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 5px 15px rgba(26, 188, 156, 0.4);
        }
        
        .submit-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(26, 188, 156, 0.6);
            background: linear-gradient(135deg, var(--secondary), var(--accent));
        }
        
        .toast {
            position: fixed;
            top: 30px;
            left: 50%;
            transform: translateX(-50%);
            background: linear-gradient(135deg, var(--success), var(--accent));
            color: white;
            padding: 18px 30px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
            display: none;
            z-index: 1000;
            font-weight: 600;
            font-size: 1.1rem;
            animation: fadeInOut 3.5s ease-in-out;
        }
        
        @keyframes fadeInOut {
            0% { opacity: 0; transform: translate(-50%, -30px); }
            15%, 85% { opacity: 1; transform: translate(-50%, 0); }
            100% { opacity: 0; transform: translate(-50%, 20px); }
        }
        
        .loader {
            display: none;
            margin: 30px auto;
            border: 6px solid rgba(255, 255, 255, 0.1);
            border-top: 6px solid var(--accent);
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1.5s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .download-list {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 20px;
            margin-top: 25px;
        }
        
        .file-card {
            background: rgba(15, 25, 35, 0.7);
            padding: 18px 25px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
            border: 1px solid rgba(52, 152, 219, 0.3);
            min-width: 300px;
        }
        
        .file-card:hover {
            background: rgba(20, 40, 60, 0.9);
            transform: translateY(-5px);
            border-color: var(--accent);
            box-shadow: 0 8px 20px rgba(26, 188, 156, 0.3);
        }
        
        .file-card a {
            color: var(--secondary);
            text-decoration: none;
            font-weight: 500;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.3s ease;
        }
        
        .file-card a:hover {
            color: var(--accent);
            text-decoration: underline;
        }
        
        /* DataTable Styles */
        .dataTables_wrapper {
            border-radius: 12px;
            overflow: hidden;
            background: rgba(20, 30, 45, 0.9);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.3);
        }
        
        table.dataTable {
            border-collapse: collapse;
            width: 100% !important;
            background: rgba(25, 35, 50, 0.8);
        }
        
        table.dataTable thead th {
            background: linear-gradient(to bottom, #1e3c72, #2a5298);
            color: white;
            font-weight: 600;
            padding: 15px 18px;
            border-bottom: 2px solid var(--accent);
            text-align: left;
        }
        
        table.dataTable tbody td {
            padding: 12px 18px;
            border-bottom: 1px solid rgba(127, 140, 141, 0.2);
            font-size: 0.95rem;
            color: #d1e8ff;
        }
        
        table.dataTable tbody tr:nth-child(even) {
            background: rgba(30, 45, 60, 0.5);
        }
        
        table.dataTable tbody tr:hover {
            background: rgba(26, 188, 156, 0.2) !important;
        }
        
        .dataTables_filter input {
            background: rgba(15, 25, 35, 0.7);
            border: 1px solid var(--accent);
            color: white;
            border-radius: 8px;
            padding: 10px 18px;
            margin-left: 15px;
            font-size: 1rem;
        }
        
        .dataTables_length select {
            background: rgba(15, 25, 35, 0.7);
            border: 1px solid var(--accent);
            color: white;
            border-radius: 8px;
            padding: 8px 15px;
            font-size: 1rem;
        }
        
        .dt-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .dt-button {
            background: linear-gradient(to right, var(--accent), var(--secondary));
            color: white !important;
            border: none !important;
            padding: 10px 20px !important;
            border-radius: 8px !important;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .dt-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(26, 188, 156, 0.4);
        }
        
        .texto-truncado {
            display: inline-block;
            max-width: 300px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }
        
        .vermas-link {
            color: var(--accent) !important;
            font-weight: bold;
            cursor: pointer;
            margin-left: 8px;
        }
        
        .vermas-link:hover {
            text-decoration: underline;
        }
        
        .stats-bar {
            display: flex;
            justify-content: space-between;
            padding: 15px 20px;
            background: rgba(30, 45, 60, 0.8);
            border-radius: 8px;
            margin-top: 20px;
            font-size: 1rem;
            color: var(--accent);
            font-weight: 500;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 30px;
            color: #a0d2ff;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 25px;
            color: var(--accent);
            opacity: 0.7;
        }
        
        .empty-state h3 {
            font-size: 1.8rem;
            margin-bottom: 15px;
            color: var(--accent);
        }
        
        .empty-state p {
            font-size: 1.1rem;
            max-width: 600px;
            margin: 0 auto;
        }
        
        .file-name {
            display: block;
            margin-top: 15px;
            font-size: 1.1rem;
            color: var(--accent);
            font-weight: 500;
            padding: 10px;
            background: rgba(15, 25, 35, 0.7);
            border-radius: 8px;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }
            
            header {
                padding: 25px 15px;
            }
            
            h1 {
                font-size: 2rem;
            }
            
            .card-body {
                padding: 20px;
            }
            
            .file-card {
                width: 100%;
                min-width: auto;
            }
            
            .dt-buttons {
                justify-content: center;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1><i class="fas fa-file-csv"></i> Visor Avanzado de CSV</h1>
        <p class="subtitle">Sube archivos CSV o CSV.GZ para visualizar, filtrar y exportar datos de forma eficiente</p>
    </header>
    
    <div class="card">
        <div class="card-header">
            <i class="fas fa-cloud-upload-alt"></i>
            <h2>Subir archivo CSV o CSV.GZ</h2>
        </div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data" class="upload-form">
                <div class="file-input-wrapper">
                    <input type="file" name="archivo" class="file-input" id="fileInput" required>
                </div>
                <button type="submit" class="submit-btn">
                    <i class="fas fa-upload"></i> Subir Archivo
                </button>
            </form>
        </div>
    </div>
    
    <div class="loader" id="loader"></div>
    <div class="toast" id="toast">✅ Datos cargados correctamente</div>
    
    <?php if (!empty($json_data)): ?>
    <div class="card">
        <div class="card-header">
            <i class="fas fa-table"></i>
            <h2>Visualización de Datos</h2>
        </div>
        <div class="card-body">
            <div class="table-container">
                <table id="tabla" class="display nowrap" style="width:100%">
                    <thead>
                        <tr>
                            <?php foreach ($json_data['header'] as $col): ?>
                                <th><?= htmlspecialchars($col) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="card">
        <div class="card-header">
            <i class="fas fa-table"></i>
            <h2>Vista Previa de Datos</h2>
        </div>
        <div class="card-body">
            <div class="empty-state">
                <i class="fas fa-database"></i>
                <h3>No hay datos para mostrar</h3>
                <p>Sube un archivo CSV o CSV.GZ para comenzar a visualizar tus datos</p>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php
    $ultimos = ultimosArchivos();
    if (count($ultimos) > 0): ?>
    <div class="card">
        <div class="card-header">
            <i class="fas fa-history"></i>
            <h2>Últimos archivos procesados</h2>
        </div>
        <div class="card-body">
            <div class="download-list">
                <?php foreach ($ultimos as $file): ?>
                <div class="file-card">
                    <i class="fas fa-file-csv"></i>
                    <a href="<?php echo $file ?>" download>
                        <i class="fas fa-download"></i>
                        <?php echo basename($file) ?>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script>
$(document).ready(function () {
    <?php if (!empty($json_data)): ?>
        $('#loader').show();
        
        var data = <?php echo json_encode($json_data['data']); ?>;
        var header = <?php echo json_encode($json_data['header']); ?>;
        
        // Crear columnas con índices numéricos para evitar problemas con nombres
        var columns = header.map(function(h, index) {
            return { 
                title: h,
                data: function(row, type, set, meta) {
                    // Solución para manejar cualquier nombre de columna
                    return row[index] || '';
                },
                render: function(data, type, row) {
                    if (data === null || data === undefined) return '';
                    
                    data = String(data).trim();
                    
                    // Manejo de texto largo con "Ver más"
                    if (type === 'display' && data.length > 50) {
                        return '<span class="texto-truncado" title="' + data + '">' + 
                               data.substring(0, 50) + '... <a class="vermas-link">[+]</a></span>' +
                               '<span class="completo" style="display:none;">' + data + '</span>';
                    }
                    return data;
                }
            };
        });
        
        // Construir dataset
        var dataSet = data.map(function(row) {
            return row;
        });
        
        // Inicializar DataTable con todas las funcionalidades
        var tabla = $('#tabla').DataTable({
            data: dataSet,
            columns: columns,
            scrollX: true,
            scrollY: '60vh',
            scrollCollapse: true,
            dom: '<"top"Bf>rt<"bottom"lip><"clear">',
            buttons: [
                {
                    extend: 'csv',
                    text: '<i class="fas fa-file-csv"></i> Exportar CSV',
                    className: 'dt-button',
                    filename: 'proclog_export'
                },
                {
                    extend: 'excel',
                    text: '<i class="fas fa-file-excel"></i> Exportar Excel',
                    className: 'dt-button',
                    filename: 'proclog_export'
                },
                {
                    extend: 'pdf',
                    text: '<i class="fas fa-file-pdf"></i> Exportar PDF',
                    className: 'dt-button',
                    filename: 'proclog_export'
                },
                {
                    extend: 'print',
                    text: '<i class="fas fa-print"></i> Imprimir',
                    className: 'dt-button'
                }
            ],
            pageLength: 50,
            lengthMenu: [10, 25, 50, 100, 500],
            language: {
                lengthMenu: "Mostrar _MENU_ registros",
                search: "Buscar:",
                zeroRecords: "No se encontraron registros coincidentes",
                info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                infoEmpty: "Mostrando 0 a 0 de 0 registros",
                infoFiltered: "(filtrados de _MAX_ registros totales)",
                paginate: {
                    first: "Primero",
                    last: "Último",
                    next: "Siguiente",
                    previous: "Anterior"
                }
            },
            initComplete: function () {
                // Agregar campos de búsqueda individuales
                this.api().columns().every(function () {
                    var column = this;
                    var title = $(column.header()).text();
                    
                    // Crear campo de búsqueda para cada columna
                    $('<input type="text" placeholder="🔍 ' + title + '" />')
                        .appendTo($(column.header()))
                        .on('keyup change', function () {
                            if (column.search() !== this.value) {
                                column.search(this.value).draw();
                            }
                        });
                });
                
                $('#loader').hide();
                $('#toast').fadeIn().delay(3000).fadeOut();
            },
            drawCallback: function() {
                // Actualizar estadísticas
                var info = this.api().page.info();
                $('.stats-info').html('Mostrando ' + (info.start + 1) + ' a ' + 
                    (info.end) + ' de ' + info.recordsTotal + ' registros');
            }
        });
        
        // Añadir barra de estadísticas
        $('.dataTables_wrapper').append(
            '<div class="stats-bar">' +
            '<div class="stats-info">Mostrando 0 registros</div>' +
            '<div class="stats-time">' + new Date().toLocaleTimeString() + '</div>' +
            '</div>'
        );
        
        // Evento para expandir celdas truncadas
        $('#tabla tbody').on('click', '.vermas-link', function(e) {
            e.preventDefault();
            var $cell = $(this).closest('td');
            var fullText = $cell.find('.completo').text();
            $cell.html('<div style="white-space: normal; word-break: break-all;">' + fullText + '</div>');
        });
        
    <?php else: ?>
        $('#loader').hide();
    <?php endif; ?>
    
    // Animación para el botón de subir
    $('.submit-btn').hover(
        function() {
            $(this).css('transform', 'translateY(-5px)');
        },
        function() {
            $(this).css('transform', 'translateY(0)');
        }
    );
    
    // Mostrar nombre de archivo seleccionado
    $('input[type="file"]').change(function(e) {
        var fileName = e.target.files[0].name;
        $(this).next('.file-name').remove();
        $(this).after('<span class="file-name">Archivo seleccionado: ' + fileName + '</span>');
    });
});
</script>
</body>
</html>