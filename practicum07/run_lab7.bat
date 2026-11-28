@echo off
chcp 65001 >nul
cd /d "%~dp0"
set PHP=C:\xampp\php\php.exe
set AB=C:\xampp\apache\bin\ab.exe
set URL=http://localhost/php-labs/practicum07/api.php?resource=students
set OUT=lab7_results.txt

echo Running Lab 7 measurements, please wait (1-3 min)...
echo ===== Lab 7 results, %date% %time% ===== > %OUT%

echo. >> %OUT%
echo ===== 0. Prepare ===== >> %OUT%
%PHP% lab7_prepare.php >> %OUT% 2>&1
if errorlevel 1 %PHP% seed.php 2000 >> %OUT% 2>&1

echo. >> %OUT%
echo ===== 1-3. BEFORE optimization ===== >> %OUT%
%PHP% lab7_mode.php false >> %OUT% 2>&1
curl.exe -s -D - -o NUL "%URL%" >> %OUT% 2>&1
curl.exe -s -D - -o NUL "%URL%" >> %OUT% 2>&1
"%AB%" -s 120 -n 200 -c 20 "%URL%" >> %OUT% 2>&1

echo. >> %OUT%
echo ===== 4. Index ===== >> %OUT%
%PHP% lab7_index.php >> %OUT% 2>&1

echo. >> %OUT%
echo ===== 5-7. AFTER optimization ===== >> %OUT%
%PHP% lab7_mode.php true >> %OUT% 2>&1
curl.exe -s -D - -o NUL "%URL%" >> %OUT% 2>&1
curl.exe -s -D - -o NUL "%URL%" >> %OUT% 2>&1
"%AB%" -s 120 -n 200 -c 20 "%URL%" >> %OUT% 2>&1

echo. >> %OUT%
echo ===== 6. Cache topStudent() ===== >> %OUT%
echo --- request 1 (expect MISS) >> %OUT%
curl.exe -s -D - -o NUL "%URL%&action=top" >> %OUT% 2>&1
echo --- request 2 (expect HIT) >> %OUT%
curl.exe -s -D - -o NUL "%URL%&action=top" >> %OUT% 2>&1
echo --- POST new student (should reset cache) >> %OUT%
curl.exe -s -X POST -d "name=Test Student&group_name=TEST-1&average_grade=100" "%URL%" >> %OUT% 2>&1
echo. >> %OUT%
echo --- request 3 (expect MISS again) >> %OUT%
curl.exe -s -D - -o NUL "%URL%&action=top" >> %OUT% 2>&1

echo. >> %OUT%
echo ===== DONE ===== >> %OUT%
echo Done. Results are in lab7_results.txt
timeout /t 5 >nul
