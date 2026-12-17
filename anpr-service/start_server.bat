@echo off
cd /d "%~dp0"
echo Starting SmartPark ANPR Testing Lab on http://127.0.0.1:8085 ...
start "" "http://127.0.0.1:8085"
".venv\Scripts\python.exe" app.py
pause
