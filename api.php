<?php
// ============================================================================
// AVÍCOLA CÁRDENAS - BACKEND API (api.php)
// Los datos se guardan en datos.json (compartido entre cliente y administrador)
// ============================================================================

header('Content-Type: application/json; charset=utf-8');

define('DATA_FILE', __DIR__ . '/datos.json');
define('LOCK_FILE', __DIR__ . '/datos.lock');

function fail_json($message) {
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

$lockHandle = @fopen(LOCK_FILE, 'c');
if (!$lockHandle) {
    fail_json('El servidor no puede escribir en la carpeta. Dale permisos de escritura a la carpeta del proyecto.');
}
flock($lockHandle, LOCK_EX);

$db = [
    'products' => [
        ['id' => 1,  'name' => 'Pollo Entero',      'type' => 'producto', 'price' => 3.50, 'qty' => 50],
        ['id' => 2,  'name' => 'Pierna con Muslo',  'type' => 'pieza',    'price' => 3.80, 'qty' => 40],
        ['id' => 3,  'name' => 'Pechuga Entera',    'type' => 'pieza',    'price' => 4.20, 'qty' => 30],
        ['id' => 4,  'name' => 'Filete de Pechuga', 'type' => 'pieza',    'price' => 5.80, 'qty' => 25],
        ['id' => 5,  'name' => 'Alas Enteras',      'type' => 'pieza',    'price' => 4.00, 'qty' => 20],
        ['id' => 6,  'name' => 'Costilla Matriz',   'type' => 'producto', 'price' => 3.20, 'qty' => 60],
        ['id' => 7,  'name' => 'Menudencias',       'type' => 'pieza',    'price' => 2.00, 'qty' => 15],
        ['id' => 8,  'name' => 'Mitad de Pechuga',  'type' => 'pieza',    'price' => 4.30, 'qty' => 20],
        ['id' => 9,  'name' => 'Mollejas',          'type' => 'pieza',    'price' => 2.50, 'qty' => 15],
        ['id' => 10, 'name' => 'Rabadilla',         'type' => 'pieza',    'price' => 1.80, 'qty' => 18],
        ['id' => 11, 'name' => 'Entrepierna',       'type' => 'pieza',    'price' => 3.90, 'qty' => 25],
        ['id' => 12, 'name' => 'Muslo',             'type' => 'pieza',    'price' => 3.70, 'qty' => 25]
    ],
    'orders' => [],
    'sales' => [],
    'purchases' => [],
    'despiece_history' => []
];

if (file_exists(DATA_FILE)) {
    $saved = json_decode((string)file_get_contents(DATA_FILE), true);
    if (is_array($saved)) {
        $db = array_merge($db, $saved);
    }
}

register_shutdown_function(function () use (&$db, $lockHandle) {
    file_put_contents(DATA_FILE, json_encode($db, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
});

$action = $_REQUEST['action'] ?? '';

switch ($action) {
    case 'get_data':
        echo json_encode([
            'success' => true,
            'products' => $db['products'],
            'orders' => $db['orders'],
            'sales' => $db['sales'],
            'purchases' => $db['purchases'],
            'despiece' => $db['despiece_history']
        ], JSON_UNESCAPED_UNICODE);
        exit;

    case 'add_product':
        $name = trim($_POST['name'] ?? '');
        $type = in_array($_POST['type'] ?? '', ['pieza', 'producto'], true) ? $_POST['type'] : 'pieza';
        $price = floatval($_POST['price'] ?? 0);
        $qty = floatval($_POST['qty'] ?? 0);

        if ($name !== '' && $price > 0 && $qty >= 0) {
            $newId = !empty($db['products'])
                ? max(array_column($db['products'], 'id')) + 1
                : 1;

            $db['products'][] = [
                'id' => $newId,
                'name' => $name,
                'type' => $type,
                'price' => round($price, 2),
                'qty' => round($qty, 2)
            ];
            echo json_encode(['success' => true, 'message' => '¡Producto registrado con éxito!'], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'message' => 'Por favor complete todos los datos requeridos correctamente.'], JSON_UNESCAPED_UNICODE);
        }
        exit;

    case 'add_stock':
        $prodId = intval($_POST['product_id'] ?? 0);
        $qty = floatval($_POST['qty'] ?? 0);
        $cost = floatval($_POST['cost'] ?? 0);

        if ($prodId <= 0 || $qty <= 0) {
            echo json_encode(['success' => false, 'message' => 'Ingrese una cantidad válida mayor a 0.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $found = false;
        foreach ($db['products'] as &$p) {
            if ((int)$p['id'] === $prodId) {
                $p['qty'] = round((float)$p['qty'] + $qty, 2);
                $found = true;

                $db['purchases'][] = [
                    'date' => date('d/m/Y'),
                    'product_id' => $prodId,
                    'product' => $p['name'],
                    'qty' => round($qty, 2),
                    'cost' => round(max(0, $cost), 2)
                ];

                echo json_encode([
                    'success' => true,
                    'message' => "Se añadieron {$qty} kg a {$p['name']} correctamente."
                ], JSON_UNESCAPED_UNICODE);
                break;
            }
        }
        unset($p);

        if (!$found) {
            echo json_encode(['success' => false, 'message' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
        }
        exit;

    case 'create_order':
        $client = trim($_POST['client'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $prodId = intval($_POST['product_id'] ?? 0);
        $qty = floatval($_POST['qty'] ?? 0);

        if ($client === '' || $prodId <= 0 || $qty <= 0) {
            echo json_encode(['success' => false, 'message' => 'Datos de pedido incompletos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        foreach ($db['products'] as &$p) {
            if ((int)$p['id'] === $prodId) {
                if ((float)$p['qty'] < $qty) {
                    echo json_encode([
                        'success' => false,
                        'message' => "Stock insuficiente. Solo quedan {$p['qty']} kg disponibles de {$p['name']}."
                    ], JSON_UNESCAPED_UNICODE);
                    unset($p);
                    exit;
                }

                $p['qty'] = round((float)$p['qty'] - $qty, 2);
                $total = round($qty * (float)$p['price'], 2);
                $factura = 'FAC-' . (1000 + count($db['sales']) + 1);
                $today = date('d/m/Y');

                $db['orders'][] = [
                    'factura' => $factura,
                    'client' => $client,
                    'phone' => $phone,
                    'notes' => $notes,
                    'date' => $today,
                    'product' => $p['name'],
                    'qty' => round($qty, 2),
                    'total' => $total,
                    'status' => 'Completado'
                ];

                $db['sales'][] = [
                    'factura' => $factura,
                    'client' => $client,
                    'date' => $today,
                    'product' => $p['name'],
                    'total' => $total
                ];

                echo json_encode([
                    'success' => true,
                    'message' => "Pedido completado exitosamente. Total: $" . number_format($total, 2)
                ], JSON_UNESCAPED_UNICODE);
                unset($p);
                exit;
            }
        }
        unset($p);

        echo json_encode(['success' => false, 'message' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;

    case 'process_despiece':
        $parentId = intval($_POST['parent_id'] ?? 0);
        $parentWeight = floatval($_POST['parent_weight'] ?? 0);
        $subparts = $_POST['subparts'] ?? [];

        if ($parentId <= 0 || $parentWeight <= 0) {
            echo json_encode(['success' => false, 'message' => 'Seleccione una pieza matriz e ingrese un peso mayor a 0.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!is_array($subparts) || count($subparts) === 0) {
            echo json_encode(['success' => false, 'message' => 'Debe registrar al menos un corte derivado.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $parentIndex = -1;
        foreach ($db['products'] as $idx => $p) {
            if ((int)$p['id'] === $parentId) {
                $parentIndex = $idx;
                break;
            }
        }

        if ($parentIndex === -1) {
            echo json_encode(['success' => false, 'message' => 'Pieza matriz no seleccionada o inexistente.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ((float)$db['products'][$parentIndex]['qty'] < $parentWeight) {
            echo json_encode([
                'success' => false,
                'message' => "Stock insuficiente. Solo hay {$db['products'][$parentIndex]['qty']} kg de {$db['products'][$parentIndex]['name']}."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $totalObtained = 0;
        $validatedSubparts = [];

        foreach ($subparts as $sub) {
            $subId = intval($sub['id'] ?? 0);
            $subQty = floatval($sub['qty'] ?? 0);

            if ($subId <= 0 || $subQty <= 0) {
                echo json_encode(['success' => false, 'message' => 'Complete todos los cortes derivados y cantidades mayores a 0.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $totalObtained += $subQty;
            $validatedSubparts[] = ['id' => $subId, 'qty' => $subQty];
        }

        if ($totalObtained > $parentWeight) {
            echo json_encode([
                'success' => false,
                'message' => 'Los kilos obtenidos (' . number_format($totalObtained, 2) . ' kg) no pueden superar el peso de la pieza matriz (' . number_format($parentWeight, 2) . ' kg).'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $db['products'][$parentIndex]['qty'] = round(
            (float)$db['products'][$parentIndex]['qty'] - $parentWeight,
            2
        );

        $derivedSummary = [];

        foreach ($validatedSubparts as $sub) {
            foreach ($db['products'] as &$p) {
                if ((int)$p['id'] === $sub['id']) {
                    $p['qty'] = round((float)$p['qty'] + $sub['qty'], 2);
                    $derivedSummary[] = "{$p['name']} ({$sub['qty']}kg)";
                    break;
                }
            }
            unset($p);
        }

        $merma = round(max(0, $parentWeight - $totalObtained), 2);

        $db['despiece_history'][] = [
            'date' => date('d/m/Y'),
            'parent' => $db['products'][$parentIndex]['name'],
            'processedWeight' => round($parentWeight, 2),
            'derived' => implode(', ', $derivedSummary),
            'merma' => $merma
        ];

        echo json_encode([
            'success' => true,
            'message' => 'Proceso de despiece ejecutado y stock actualizado en el servidor PHP.'
        ], JSON_UNESCAPED_UNICODE);
        exit;

    default:
        echo json_encode(['success' => false, 'message' => 'Acción no válida o no especificada.'], JSON_UNESCAPED_UNICODE);
        exit;
}
