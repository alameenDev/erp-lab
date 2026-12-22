@echo off
cd /d "%~dp0"
python\python.exe -E -s -B -X utf8 station.py --demo
if errorlevel 1 pause