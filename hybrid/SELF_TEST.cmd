@echo off
cd /d "%~dp0"
python\python.exe -E -s -B -X utf8 test_station.py
pause