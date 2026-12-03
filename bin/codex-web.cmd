@echo off
rem Codex Web launcher for Windows (CMD and PowerShell).
setlocal

where php >nul 2>nul
if errorlevel 1 (
  echo PHP was not found. Install it with:
  echo   winget install --id PHP.PHP.8.4 -e
  echo Then open a new terminal window and try again.
  exit /b 127
)

php -r "exit(PHP_VERSION_ID >= 80100 ? 0 : 1);" >nul 2>nul
if errorlevel 1 (
  echo Codex Web needs PHP 8.1 or newer.
  exit /b 1
)

php "%~dp0codex-web.php" %*
exit /b %errorlevel%
