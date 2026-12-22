@echo off
cd /d "%~dp0"
setlocal
title Digital Lab Hybrid Pilot
python\python.exe -E -s -B -X utf8 station.py
if errorlevel 1 pause