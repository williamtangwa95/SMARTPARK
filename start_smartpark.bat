@echo off
cd /d "%~dp0"
if not exist "web\storage\app\tmp" mkdir "web\storage\app\tmp"
start "SmartPark ANPR (8085)" cmd /k "cd /d "%~dp0anpr-service" && ..\.venv\Scripts\python.exe app.py"
start "SmartPark Laravel (8000)" cmd /k "cd /d "%~dp0web" && php -d upload_tmp_dir="%~dp0web\storage\app\tmp" -S 127.0.0.1:8000 -t public"
timeout /t 3 /nobreak >nul
start "" "http://127.0.0.1:8000/login"
