@echo off
setlocal
title LIB-DataStorm
cd /d "%~dp0"

set "TOOLS=%~dp0..\tools"
for %%I in ("%TOOLS%") do set "TOOLS=%%~fI"
set "PHP=%TOOLS%\php\php.exe"
set "DBBIN=%TOOLS%\mariadb\bin"
set "IMPORT_PORT=9090"
set "PMA_PORT=9091"
if not "%~1"=="" set "IMPORT_PORT=%~1"

if not exist "%PHP%" goto nophp
if not exist "%DBBIN%\mariadbd.exe" goto nodb

netstat -ano | findstr /R /C:":3306 .*LISTENING" >nul 2>&1
if not errorlevel 1 goto dbup
echo [run] starting MariaDB...
start "MariaDB" /min "%DBBIN%\mariadbd.exe" --defaults-file="%TOOLS%\mariadb\my.ini" --log-error="%TOOLS%\mariadb\data\mariadb.err"
set "TRIES=0"
:waitdb
"%DBBIN%\mariadb-admin.exe" --host=127.0.0.1 --port=3306 --user=root --protocol=tcp --connect-timeout=2 ping >nul 2>&1
if not errorlevel 1 goto dbup
set /a TRIES+=1
if %TRIES% geq 30 goto dbfail
ping -n 2 127.0.0.1 >nul
goto waitdb

:dbfail
echo [run] MariaDB is not reachable. Check "%TOOLS%\mariadb\data\mariadb.err".
goto end

:dbup
"%DBBIN%\mariadb.exe" --host=127.0.0.1 --port=3306 --user=root --protocol=tcp --connect-timeout=5 < "%TOOLS%\setup.sql" >nul 2>&1
"%DBBIN%\mariadb.exe" --host=127.0.0.1 --port=3306 --user=datastorm --password=datastorm --protocol=tcp --connect-timeout=3 -e "select 1" >nul 2>&1
if errorlevel 1 goto dbfail

netstat -ano | findstr /R /C:":%PMA_PORT% .*LISTENING" >nul 2>&1
if not errorlevel 1 goto pmaup
start "phpMyAdmin" /min "%PHP%" -S 127.0.0.1:%PMA_PORT% -t "%TOOLS%\phpmyadmin"
:pmaup

set "DB_HOST=127.0.0.1"
set "DB_PORT=3306"
set "DB_USER=datastorm"
set "DB_PASS=datastorm"
set "DB_NAME=datastorm"

echo.
echo   importer    http://127.0.0.1:%IMPORT_PORT%/php/imports.php
echo   phpMyAdmin  http://127.0.0.1:%PMA_PORT%/
echo.
start "" cmd /c "timeout /t 2>nul&start http://127.0.0.1:%IMPORT_PORT%/php/imports.php"
"%PHP%" -S 127.0.0.1:%IMPORT_PORT% -t "%~dp0"
goto end

:nodb
echo [run] MariaDB not found in "%TOOLS%\mariadb".
exit /b 1

:nophp
echo [run] PHP not found at "%PHP%".
exit /b 1

:end
endlocal
