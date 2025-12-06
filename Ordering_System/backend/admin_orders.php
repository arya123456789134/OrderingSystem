<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

// Include session management
require_once 'session.php';

try {
    require_once 'config.php';
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

switch($method) {
    case 'GET':
        // Admin should see ALL orders, not filtered by user session
        $stmt = $pdo->query("
            SELECT o.*
            FROM orders o
            ORDER BY o.created_at DESC
        ");
        $orders = $stmt->fetchAll();
        
        foreach ($orders as &$order) {
            $itemsStmt = $pdo->prepare("
                SELECT f.name, oi.size, oi.quantity, oi.price, oi.toppings
                FROM order_items oi
                LEFT JOIN foods f ON oi.food_id = f.id
                WHERE oi.order_id = ?
            ");
            $itemsStmt->execute([$order['id']]);
            $orderItems = $itemsStmt->fetchAll();
            
            $itemsList = [];
            foreach ($orderItems as $item) {
                $itemStr = $item['name'];
                
                if (!empty($item['size'])) {
                    $itemStr .= ' (' . ucfirst($item['size']) . ')';
                }
                
                if (!empty($item['toppings'])) {
                    $toppings = json_decode($item['toppings'], true);
                    if (is_array($toppings) && count($toppings) > 0) {
                        $toppingNames = [];
                        foreach ($toppings as $topping) {
                            if (is_array($topping) && isset($topping['name'])) {
                                $toppingNames[] = $topping['name'];
                            }
                        }
                        if (count($toppingNames) > 0) {
                            $itemStr .= ' +' . implode(', ', $toppingNames);
                        }
                    }
                }
                
                $itemStr .= ' x ' . $item['quantity'] . ' - ₱' . number_format($item['price'] * $item['quantity'], 2);
                $itemsList[] = $itemStr;
            }
            
            $order['items'] = implode(', ', $itemsList);
        }
        unset($order);
        
        echo json_encode($orders);
        break;
        
    case 'PUT':
        // Admin can update any order
        $data = json_decode(file_get_contents('php://input'), true);
        $orderId = $data['order_id'] ?? null;
        $status = $data['status'] ?? null;
        
        if (!$orderId || !$status) {
            http_response_code(400);
            echo json_encode(['error' => 'Order ID and status required']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();
            
            // Admin can access any order (no user_session filter)
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            
            if (!$order) {
                throw new Exception('Order not found');
            }
            
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([$status, $orderId]);
            
            if ($status === 'completed') {
                $checkStmt = $pdo->prepare("SELECT id FROM order_history WHERE original_order_id = ?");
                $checkStmt->execute([$orderId]);
                $existingHistory = $checkStmt->fetch();
                
                if (!$existingHistory) {
                    // Check if user_session column exists in order_history, if not add it
                    try {
                        $checkHistoryColumn = $pdo->query("SHOW COLUMNS FROM order_history LIKE 'user_session'");
                        if ($checkHistoryColumn->rowCount() == 0) {
                            $pdo->exec("ALTER TABLE order_history ADD COLUMN user_session VARCHAR(100) NULL AFTER customer_name");
                        }
                    } catch (Exception $e) {
                        // Column might already exist or there might be permission issues
                    }
                    
                    $historyStmt = $pdo->prepare("
                        INSERT INTO order_history 
                        (original_order_id, tracking_number, customer_name, user_session, total_amount, status, order_date, completed_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $historyStmt->execute([
                        $order['id'],
                        $order['tracking_number'],
                        $order['customer_name'],
                        $order['user_session'] ?? null,
                        $order['total_amount'],
                        'completed',
                        $order['created_at']
                    ]);
                    $historyId = $pdo->lastInsertId();
                    
                    $itemsStmt = $pdo->prepare("
                        SELECT oi.*, f.name as food_name
                        FROM order_items oi
                        JOIN foods f ON oi.food_id = f.id
                        WHERE oi.order_id = ?
                    ");
                    $itemsStmt->execute([$orderId]);
                    $items = $itemsStmt->fetchAll();
                    
                    $itemHistoryStmt = $pdo->prepare("
                        INSERT INTO order_history_items 
                        (order_history_id, food_id, food_name, quantity, price)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    
                    foreach ($items as $item) {
                        $itemHistoryStmt->execute([
                            $historyId,
                            $item['food_id'],
                            $item['food_name'],
                            $item['quantity'],
                            $item['price']
                        ]);
                    }
                }
            }
            
            $pdo->commit();
            echo json_encode(['success' => true]);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => 'Failed to update order: ' . $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        // Admin can delete any order
        $data = json_decode(file_get_contents('php://input'), true);
        $orderId = $data['order_id'] ?? null;
        $action = $data['action'] ?? 'delete';
        
        if (!$orderId) {
            http_response_code(400);
            echo json_encode(['error' => 'Order ID required']);
            exit;
        }
        
        try {
            if ($action === 'cancel') {
                $stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
                $stmt->execute([$orderId]);
                echo json_encode(['success' => true, 'message' => 'Order cancelled successfully']);
            } else {
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
                $stmt->execute([$orderId]);
                
                $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
                $stmt->execute([$orderId]);
                
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Order deleted successfully']);
            }
        } catch (Exception $e) {
            if ($action !== 'cancel') {
                $pdo->rollBack();
            }
            http_response_code(500);
            echo json_encode(['error' => 'Failed to ' . ($action === 'cancel' ? 'cancel' : 'delete') . ' order']);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
?>
