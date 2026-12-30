@echo off
rem Starts the site (html/) and the admin on one port: the site at http://localhost:8009/, the admin at http://127.0.0.1:8009/admin/
rem (the folder beside mili\ that holds index.php, by the name it has).
rem It only listens on this computer, unless mili\data\debugger.ini says lan=1: then other computers of the network can open
rem the site at http://<IP of this computer>:8009/, but not the admin (router.php). Close this window to stop it.
cd /d "%~dp0.."
set "PHP=php"
where php >nul 2>nul
if errorlevel 1 for /d %%d in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.3_*" "C:\php83") do if exist "%%~d\php.exe" set "PHP=%%~d\php.exe"
"%PHP%" -v >nul 2>nul
if errorlevel 1 (
  echo PHP was not found. Install PHP 8.2 or newer: unpack PHP 8.3 to C:\php83, or run: winget install PHP.PHP.NTS.8.3
  pause
  exit /b 1
)
rem OPcache keeps the compiled program in memory: the pages of the admin come several times faster. An edited file counts at once.
set "FAST="
"%PHP%" -m 2>nul | findstr /c:"Zend OPcache" >nul
if errorlevel 1 (
  "%PHP%" -d zend_extension=opcache -m 2>nul | findstr /c:"Zend OPcache" >nul
  if not errorlevel 1 set "FAST=-d zend_extension=opcache"
)
set "ADMIN=admin"
for /d %%d in (*) do if exist "%%d\index.php" if /i not "%%d"=="mili" if /i not "%%d"=="template" if /i not "%%d"=="html" set "ADMIN=%%d"
set "LISTEN=127.0.0.1"
findstr /b /c:"lan=1" mili\data\debugger.ini >nul 2>nul
if not errorlevel 1 set "LISTEN=0.0.0.0"
start "" cmd /c "timeout /t 2 >nul & start http://127.0.0.1:8009/%ADMIN%/"
echo MILICMS admin: http://127.0.0.1:8009/%ADMIN%/   Site: http://localhost:8009/
if "%LISTEN%"=="0.0.0.0" echo Other computers of the network: the site at http://IP-of-this-computer:8009/ (not the admin)
echo Close this window to stop it.
"%PHP%" %FAST% -d opcache.revalidate_freq=0 -d opcache.cache_id=milicms-%RANDOM%%RANDOM% -d upload_max_filesize=20M -d post_max_size=25M -d memory_limit=512M -S %LISTEN%:8009 -t html mili/router.php
