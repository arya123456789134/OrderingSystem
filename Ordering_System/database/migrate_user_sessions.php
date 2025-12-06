<?php
/**
 * Database Migration Script for User Sessions
 * This script adds user_session columns to existing orders and order_history tables
 * Run this once to upgrade existing installations
 */

require_once '../backend/config.php';

echo "Starting database migration for user sessions...\n";

try {
    $pdo->beginTransaction();
    
    // Check and add user_session column to orders table
    $checkOrders = $pdo->query("SHOW COLUMNS FROM orders LIKE 'user_session'");
    if ($checkOrders->rowCount() == 0) {
        echo "Adding user_session column to orders table...\n";
        $pdo->exec("ALTER TABLE orders ADD COLUMN user_session VARCHAR(100) NULL AFTER customer_name");
        $pdo->exec("ALTER TABLE orders ADD INDEX idx_user_session (user_session)");
        echo "✓ Added user_session column to orders table\n";
    } else {
        echo "✓ user_session column already exists in orders table\n";
    }
    
    // Check and add user_session column to order_history table
    $checkHistory = $pdo->query("SHOW COLUMNS FROM order_history LIKE 'user_session'");
    if ($checkHistory->rowCount() == 0) {
        echo "Adding user_session column to order_history table...\n";
        $pdo->exec("ALTER TABLE order_history ADD COLUMN user_session VARCHAR(100) NULL AFTER customer_name");
        $pdo->exec("ALTER TABLE order_history ADD INDEX idx_user_session_history (user_session)");
        echo "✓ Added user_session column to order_history table\n";
    } else {
        echo "✓ user_session column already exists in order_history table\n";
    }
    
    // Update existing orders with a default session (optional - you may want to remove this)
    $existingOrders = $pdo->query("SELECT COUNT(*) as count FROM orders WHERE user_session IS NULL")->fetch();
    if ($existingOrders['count'] > 0) {
        echo "Found {$existingOrders['count']} existing orders without user sessions.\n";
        echo "Note: These orders will not be visible to users until they have a user_session.\n";
        echo "You may want to assign them to a default session or handle them separately.\n";
    }
    
    $pdo->commit();
    echo "\n✅ Migration completed successfully!\n";
    echo "Users will now only see their own orders and receipts.\n";
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo "\n❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>
