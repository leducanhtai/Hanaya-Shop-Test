@echo off
REM Script to run tests and SonarScanner for Hanaya Shop

echo ========================================
echo   Hanaya Shop - Test & SonarScanner
echo ========================================
echo.

REM Step 1: Create test database
echo [1/5] Creating test database...
mysql -u root -p1104205tP -e "DROP DATABASE IF EXISTS hanaya_shop_test; CREATE DATABASE hanaya_shop_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 (
    echo ERROR: Failed to create test database
    pause
    exit /b 1
)
echo Database created successfully
echo.

REM Step 2: Run migrations
echo [2/5] Running migrations...
php artisan migrate --env=testing --force
if errorlevel 1 (
    echo ERROR: Failed to run migrations
    pause
    exit /b 1
)
echo Migrations completed
echo.

REM Step 3: Run tests with coverage
echo [3/5] Running PHPUnit tests with coverage...
php artisan test --coverage-clover=storage/coverage.xml --log-junit=storage/phpunit-report.xml
if errorlevel 1 (
    echo WARNING: Some tests failed, but continuing with SonarScanner...
)
echo.

REM Step 4: Run SonarScanner
echo [4/5] Running SonarScanner...
if exist "C:\sonar-scanner\bin\sonar-scanner.bat" (
    C:\sonar-scanner\bin\sonar-scanner.bat
) else if exist "sonar-scanner.bat" (
    sonar-scanner.bat
) else if exist "sonar-scanner" (
    sonar-scanner
) else (
    echo ERROR: SonarScanner not found!
    echo Please install SonarScanner and add it to PATH
    pause
    exit /b 1
)
echo.

REM Step 5: Complete
echo [5/5] Complete!
echo.
echo ========================================
echo   Results:
echo   - Test Coverage: storage\coverage.xml
echo   - Test Report: storage\phpunit-report.xml
echo   - SonarQube: Check your SonarQube dashboard
echo ========================================
echo.
pause
