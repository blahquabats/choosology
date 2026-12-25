@echo off
rem Start Choosology's local Windows dev/staging stack (safe to rerun):
rem   portable MariaDB on 127.0.0.1:3306 and PHP's built-in server on 127.0.0.1:8000.
rem Runtime folder: %CHOOSOLOGY_RUNTIME%, default %LOCALAPPDATA%\choosology-runtime
rem   php\php.exe, mariadb-extract\mariadb-*\bin\mysqld.exe + my.ini, logs\
rem From Git Bash / Claude Code:  cmd.exe //c scripts\\local-dev-start.cmd
setlocal
set "ROOT=%~dp0.."
for %%I in ("%ROOT%") do set "ROOT=%%~fI"
if "%CHOOSOLOGY_RUNTIME%"=="" (set "RT=%LOCALAPPDATA%\choosology-runtime") else (set "RT=%CHOOSOLOGY_RUNTIME%")
set "MDB="
for /d %%D in ("%RT%\mariadb-extract\mariadb-*") do set "MDB=%%~fD"
if not exist "%RT%\php\php.exe" (echo [local-dev] PHP not found at "%RT%\php\php.exe" & exit /b 1)
if not exist "%RT%\logs" mkdir "%RT%\logs"

netstat -ano | findstr /r /c:"127.0.0.1:3306 .*LISTENING" >nul
if errorlevel 1 (
  if "%MDB%"=="" (echo [local-dev] MariaDB not found under "%RT%\mariadb-extract" & exit /b 1)
  echo [local-dev] starting MariaDB
  start "choosology-mariadb" /min "%MDB%\bin\mysqld.exe" --defaults-file="%MDB%\my.ini"
) else (
  echo [local-dev] MariaDB already listening on 127.0.0.1:3306
)

netstat -ano | findstr /r /c:"127.0.0.1:8000 .*LISTENING" >nul
if errorlevel 1 (
  echo [local-dev] starting PHP server on http://127.0.0.1:8000
  start "choosology-php" /min cmd /c ""%RT%\php\php.exe" -d upload_max_filesize=12M -d post_max_size=13M -S 127.0.0.1:8000 -t "%ROOT%" "%ROOT%\router.php" 1>> "%RT%\logs\php-server.log" 2>&1"
) else (
  echo [local-dev] PHP server already listening on 127.0.0.1:8000
)
echo [local-dev] open http://127.0.0.1:8000/index.php  (Lite: /lite/)
endlocal
exit /b 0
