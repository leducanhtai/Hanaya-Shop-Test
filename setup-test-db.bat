@echo off
REM Quick script to setup test database

echo Creating test database...
mysql -u root -p1104205tP -e "DROP DATABASE IF EXISTS hanaya_shop_test; CREATE DATABASE hanaya_shop_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

if errorlevel 1 (
    echo ERROR: Failed to create database
    echo Please make sure MySQL is running and credentials are correct
    pause
    exit /b 1
)

echo Running migrations...
php artisan migrate --env=testing --force

if errorlevel 1 (
    echo ERROR: Failed to run migrations
    pause
    exit /b 1
)

echo.
echo Test database setup completed successfully!
echo Database: hanaya_shop_test
echo.
pause
