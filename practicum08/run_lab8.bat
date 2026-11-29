@echo off
cd /d "%~dp0"
echo Running Lab 8 security checks, please wait...
C:\xampp\php\php.exe setup.php > lab8_results.txt 2>&1
C:\xampp\php\php.exe lab8_tests.php >> lab8_results.txt 2>&1
echo Done. Results are in lab8_results.txt
timeout /t 5 >nul
