<?php
// Configuración inicial para PHP 5.4.31
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 600);

// Iniciar sesión si no está iniciada
if (session_id() == '') {
    session_start();
}

// Función para limpiar nombres de archivo
function sanitizeFilename($filename) {
    return preg_replace('/[^a-z0-9\._-]/i', '_', $filename);
}

// Función para procesar CSV en chunks
function procesarCSVEnPartes($archivoOrigen, $chunkSize = 500) {
    if (!file_exists($archivoOrigen)) {
        throw new Exception("El archivo no existe");
    }

    $handle = fopen($archivoOrigen, 'r');
    if (!$handle) {
        throw new Exception("No se pudo abrir el archivo CSV");
    }

    // Leer encabezados
    $header = fgetcsv($handle);
    if ($header === false) {
        fclose($handle);
        throw new Exception("No se pudieron leer los encabezados del CSV");
    }

    // Manejar BOM
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);

    $chunkFiles = array();
    $currentChunk = array();
    $chunkCount = 0;
    $totalRows = 0;

    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) != count($header)) {
            continue; // Saltar filas mal formadas
        }

        $currentChunk[] = $row;
        $totalRows++;

        if (count($currentChunk) >= $chunkSize) {
            $chunkFile = 'uploads/chunk_'.time().'_'.$chunkCount.'.json';
            file_put_contents($chunkFile, json_encode(array(
                'header' => $header,
                'data' => $currentChunk
            )));

            $chunkFiles[] = $chunkFile;
            $currentChunk = array();
            $chunkCount++;
            gc_collect_cycles();
        }
    }

    // Guardar el último chunk si tiene datos
    if (!empty($currentChunk)) {
        $chunkFile = 'uploads/chunk_'.time().'_'.$chunkCount.'.json';
        file_put_contents($chunkFile, json_encode(array(
            'header' => $header,
            'data' => $currentChunk
        )));

        $chunkFiles[] = $chunkFile;
    }

    fclose($handle);
    return array(
        'chunk_files' => $chunkFiles,
        'total_rows' => $totalRows,
        'header' => $header
    );
}

// Función para cargar un chunk específico
function cargarChunk($chunkFiles, $chunkNumber = 0, $maxRows = 500) {
    if (!isset($chunkFiles[$chunkNumber]) || !file_exists($chunkFiles[$chunkNumber])) {
        return false;
    }

    $chunkData = json_decode(file_get_contents($chunkFiles[$chunkNumber]), true);
    if (!$chunkData) {
        return false;
    }

    // Limitar el número de filas si es necesario
    if ($maxRows > 0 && count($chunkData['data']) > $maxRows) {
        $chunkData['data'] = array_slice($chunkData['data'], 0, $maxRows);
    }

    return $chunkData;
}

// Función para limpiar archivos temporales
function limpiarArchivosTemporales() {
    // Limpiar chunks antiguos
    $chunkFiles = glob('uploads/chunk_*.json');
    foreach ($chunkFiles as $file) {
        if (file_exists($file)) {
            unlink($file);
        }
    }

    // Limpiar archivos CSV antiguos (mantener los 3 más recientes)
    $csvFiles = glob('uploads/*.csv');
    usort($csvFiles, function($a, $b) {
        return filemtime($b) - filemtime($a);
    });
    
    foreach (array_slice($csvFiles, 3) as $oldFile) {
        if (file_exists($oldFile)) {
            unlink($oldFile);
        }
    }
}

// Crear directorio uploads si no existe
if (!file_exists('uploads')) {
    mkdir('uploads', 0755, true);
}

// Procesar formulario de subida
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['archivo'])) {
    limpiarArchivosTemporales(); // Limpiar antes de procesar nuevo archivo

    try {
        // Validar archivo
        if ($_FILES['archivo']['error'] != UPLOAD_ERR_OK) {
            throw new Exception("Error en la subida: código " . $_FILES['archivo']['error']);
        }

        // Validar tamaño (límite de 200MB)
        if ($_FILES['archivo']['size'] > 200 * 1024 * 1024) {
            throw new Exception("El archivo es demasiado grande. Límite: 200MB");
        }

        $tmpName = $_FILES['archivo']['tmp_name'];
        $nombreOriginal = sanitizeFilename($_FILES['archivo']['name']);
        $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        $destino = 'uploads/' . time() . '_' . $nombreOriginal;

        // Procesar archivo .gz o .csv
        if ($extension == 'gz') {
            // Descomprimir archivo GZ
            $gz = gzopen($tmpName, 'rb');
            $out = fopen($destino, 'wb');

            if (!$gz || !$out) {
                throw new Exception("Error al descomprimir el archivo");
            }

            while (!gzeof($gz)) {
                fwrite($out, gzread($gz, 4096));
            }

            fclose($out);
            gzclose($gz);
        } else {
            // Mover archivo CSV normal
            if (!move_uploaded_file($tmpName, $destino)) {
                throw new Exception("Error al mover el archivo subido");
            }
        }

        // Procesar el CSV en partes
        $procesamiento = procesarCSVEnPartes($destino);
        
        // Guardar información en sesión
        $_SESSION['csv_file'] = $destino;
        $_SESSION['chunk_files'] = $procesamiento['chunk_files'];
        $_SESSION['total_rows'] = $procesamiento['total_rows'];
        $_SESSION['current_chunk'] = 0;

        // Redirigir para evitar reenvío del formulario
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;

    } catch (Exception $e) {
        $error_message = $e->getMessage();
    }
}

// Cargar datos para mostrar
$json_data = array();
$pagination_info = '';
$current_chunk = 0;

if (!empty($_SESSION['chunk_files'])) {
    $current_chunk = isset($_GET['chunk']) ? (int)$_GET['chunk'] : 0;
    $json_data = cargarChunk($_SESSION['chunk_files'], $current_chunk);
    
    // Información de paginación
    $total_chunks = count($_SESSION['chunk_files']);
    $pagination_info = "Mostrando parte " . ($current_chunk + 1) . " de $total_chunks";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>📁 Visor CSV Proclog</title>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.dataTables.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
<div class="container">
    <header>
        <h1><i class="fa fa-file-text"></i> Visor Avanzado de CSV</h1>
        <p class="subtitle">Sube archivos CSV o CSV.GZ para visualizar, filtrar y exportar datos de forma eficiente</p>
    </header>
    
    <?php if (!empty($error_message)): ?>
    <div class="card" style="border-left: 5px solid var(--danger);">
        <div class="card-header">
            <i class="fa fa-exclamation-triangle"></i>
            <h2>Error al procesar el archivo</h2>
        </div>
        <div class="card-body">
            <p style="color: var(--danger);"><?php echo htmlspecialchars($error_message); ?></p>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-header">
            <i class="fa fa-cloud-upload"></i>
            <h2>Subir archivo CSV o CSV.GZ</h2>
        </div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data" class="upload-form">
                <div class="file-input-wrapper">
                    <input type="file" name="archivo" class="file-input" id="fileInput" required accept=".csv,.gz">
                </div>
                <button type="submit" class="submit-btn">
                    <i class="fa fa-upload"></i> Subir Archivo
                </button>
            </form>
        </div>
    </div>
    
    <div class="loader" id="loader"></div>
    <div class="toast" id="toast">✅ Datos cargados correctamente</div>
    
    <?php if (!empty($json_data)): ?>
    <div class="card">
        <div class="card-header">
            <i class="fa fa-table"></i>
            <h2>Visualización de Datos</h2>
        </div>
        <div class="card-body">
            <?php if (!empty($pagination_info)): ?>
            <div class="stats-bar">
                <div class="stats-info">
                    <?php echo $pagination_info; ?> | 
                    Total filas: <?php echo isset($_SESSION['total_rows']) ? $_SESSION['total_rows'] : 0; ?>
                </div>
            </div>
            
            <div class="pagination-controls">
                <button class="pagination-btn" onclick="navigateChunk(<?php echo $current_chunk - 1; ?>)" 
                    <?php echo $current_chunk <= 0 ? 'disabled' : ''; ?>>
                    <i class="fa fa-arrow-left"></i> Anterior
                </button>
                
                <button class="pagination-btn" onclick="navigateChunk(<?php echo $current_chunk + 1; ?>)" 
                    <?php echo empty($_SESSION['chunk_files']) || $current_chunk >= count($_SESSION['chunk_files']) - 1 ? 'disabled' : ''; ?>>
                    Siguiente <i class="fa fa-arrow-right"></i>
                </button>
            </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table id="tabla" class="display nowrap" style="width:100%">
                    <thead>
                        <tr>
                            <?php foreach ($json_data['header'] as $col): ?>
                                <th><?php echo htmlspecialchars($col); ?></th>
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
            <i class="fa fa-table"></i>
            <h2>Vista Previa de Datos</h2>
        </div>
        <div class="card-body">
            <div class="empty-state">
                <i class="fa fa-database"></i>
                <h3>No hay datos para mostrar</h3>
                <p>Sube un archivo CSV o CSV.GZ para comenzar a visualizar tus datos</p>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php
    $ultimos = glob('uploads/*.csv');
    if (is_array($ultimos) && count($ultimos) > 0): 
        usort($ultimos, function($a, $b) { 
            return filemtime($b) - filemtime($a); 
        });
        $ultimos = array_slice($ultimos, 0, 3);
    ?>
    <div class="card">
        <div class="card-header">
            <i class="fa fa-history"></i>
            <h2>Últimos archivos procesados</h2>
        </div>
        <div class="card-body">
            <div class="download-list">
                <?php foreach ($ultimos as $file): ?>
                <div class="file-card">
                    <i class="fa fa-file-text"></i>
                    <a href="<?php echo htmlspecialchars($file); ?>" download>
                        <i class="fa fa-download"></i>
                        <?php echo htmlspecialchars(basename($file)); ?>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script src="https://code.jquery.com/jquery-1.12.4.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/vfs_fonts.js"></script>

<script>
$(document).ready(function () {
    <?php if (!empty($json_data)): ?>
        $('#loader').show();
        
        var data = <?php echo json_encode($json_data['data']); ?>;
        var header = <?php echo json_encode($json_data['header']); ?>;
        
        // Crear columnas con índices numéricos
        var columns = [];
        for (var i = 0; i < header.length; i++) {
            columns.push({
                title: header[i],
                data: (function(index) {
                    return function(row, type, set, meta) {
                        return row[index] || '';
                    };
                })(i),
                render: function(data, type, row) {
                    if (data === null || data === undefined) return '';
                    
                    data = String(data).trim();
                    
                    if (type === 'display' && data.length > 50) {
                        return '<span class="texto-truncado" title="' + data + '">' + 
                               data.substring(0, 50) + '... <a class="vermas-link">[+]</a></span>' +
                               '<span class="completo" style="display:none;">' + data + '</span>';
                    }
                    return data;
                }
            });
        }
        
        // Inicializar DataTable con las mejoras
        var tabla = $('#tabla').DataTable({
            data: data,
            columns: columns,
            deferRender: true,
            scrollX: true,
            scrollY: '60vh',
            scrollCollapse: true,
            dom: '<"top"Bf>rt<"bottom"lip><"clear">',
            buttons: [
                {
                    extend: 'csv',
                    text: '<i class="fa fa-file-excel-o"></i> Exportar CSV',
                    className: 'dt-button',
                    filename: 'proclog_export'
                },
                {
                    extend: 'excel',
                    text: '<i class="fa fa-file-excel-o"></i> Exportar Excel',
                    className: 'dt-button',
                    filename: 'proclog_export'
                },
                {
                    extend: 'pdf',
                    text: '<i class="fa fa-file-pdf-o"></i> Exportar PDF',
                    className: 'dt-button',
                    filename: 'proclog_export'
                },
                {
                    extend: 'print',
                    text: '<i class="fa fa-print"></i> Imprimir',
                    className: 'dt-button'
                }
            ],
            pageLength: 50,
            lengthMenu: [10, 25, 50, 100],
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
            createdRow: function(row, data, dataIndex) {
                // Aplicar clases especiales basadas en el contenido
                $('td', row).each(function(i) {
                    // Identificar valores jerárquicos
                    if (typeof data[i] === 'string' && data[i].startsWith('/') && data[i].split('/').length > 3) {
                        $(this).attr('data-hierarchy', 'true');
                    }
                    
                    // Resaltar IDs importantes (RootLogId, SubLogId, TransactionId)
                    if (header[i].includes('LogId') || header[i].includes('TransactionId')) {
                        $(this).addClass('highlight');
                    }
                });
            },
            columnDefs: [
                {
                    targets: '_all',
                    render: function(data, type, row) {
                        if (type === 'display' && data && data.length > 50) {
                            return '<span title="' + data + '">' + data.substring(0, 50) + '...</span>';
                        }
                        return data;
                    }
                }
            ],
            initComplete: function () {
                // Agregar campos de búsqueda individuales
                this.api().columns().every(function () {
                    var column = this;
                    var title = $(column.header()).text();
                    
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
            }
        });
        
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
    
    // Mostrar nombre de archivo seleccionado
    $('input[type="file"]').change(function(e) {
        var fileName = e.target.files[0].name;
        $(this).next('.file-name').remove();
        $(this).after('<span class="file-name">Archivo seleccionado: ' + fileName + '</span>');
    });
});

function navigateChunk(chunkNumber) {
    window.location.href = '?chunk=' + chunkNumber;
}
</script>
</body>
</html>