<?php
// Start session with basic settings
session_start();

// Function to get current user session ID with device-based privacy
function getCurrentUserSession() {
    // Ensure session is started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Check if device ID is provided in request header or POST data
    $deviceId = null;
    
    // Try to get from custom header first
    if (isset($_SERVER['HTTP_X_DEVICE_ID'])) {
        $deviceId = $_SERVER['HTTP_X_DEVICE_ID'];
    }
    // Try to get from POST data
    elseif (isset($_POST['device_id'])) {
        $deviceId = $_POST['device_id'];
    }
    // Try to get from JSON body
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'PUT' || $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        if (isset($data['device_id'])) {
            $deviceId = $data['device_id'];
        }
    }
    
    // If device ID provided, use it as the session identifier
    if ($deviceId && !empty(trim($deviceId))) {
        // Store in session for consistency
        $_SESSION['user_session_id'] = $deviceId;
        return $deviceId;
    }
    
    // Fallback: Create session if not exists (backward compatibility)
    if (!isset($_SESSION['user_session_id'])) {
        $_SESSION['user_session_id'] = 'USER_' . date('Ymd') . '_' . uniqid();
    }
    
    return $_SESSION['user_session_id'];
}

// Function to check if user owns an order
function userOwnsOrder($pdo, $orderId, $userSession) {
    $stmt = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND user_session = ?");
    $stmt->execute([$orderId, $userSession]);
    return $stmt->fetch() !== false;
}
?>
