<?php

/**
 * Setup Test Database Script
 * 
 * This script creates the test database for PHPUnit tests
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;

echo "========================================\n";
echo "  Setting up Test Database\n";
echo "========================================\n\n";

try {
    // Get database configuration
    $host = '127.0.0.1';
    $port = '3306';
    $username = 'root';
    $password = '1104205tP';
    $database = 'hanaya_shop_test';
    
    echo "[1/3] Connecting to MySQL...\n";
    
    // Connect to MySQL without database
    $pdo = new PDO(
        "mysql:host={$host};port={$port}",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    
    echo "✓ Connected to MySQL\n\n";
    
    echo "[2/3] Creating database '{$database}'...\n";
    
    // Drop and create database
    $pdo->exec("DROP DATABASE IF EXISTS {$database}");
    $pdo->exec("CREATE DATABASE {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    
    // Close and reconnect to the new database
    $pdo = null;
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database}",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    
    echo "✓ Database created successfully\n\n";
    
    echo "[3/3] Running migrations...\n";
    
    // Run migrations
    putenv('APP_ENV=testing');
    exec('php artisan migrate --env=testing --force', $output, $returnCode);
    
    if ($returnCode === 0) {
        echo "✓ Migrations completed successfully\n\n";
        echo "========================================\n";
        echo "  Test Database Ready!\n";
        echo "  Database: {$database}\n";
        echo "========================================\n";
    } else {
        echo "✗ Migration failed\n";
        echo implode("\n", $output);
        exit(1);
    }
    
} catch (PDOException $e) {
    echo "\n✗ ERROR: " . $e->getMessage() . "\n";
    echo "\nPlease check:\n";
    echo "  1. MySQL is running\n";
    echo "  2. Credentials are correct in .env file\n";
    echo "  3. User has permission to create databases\n";
    exit(1);
}
