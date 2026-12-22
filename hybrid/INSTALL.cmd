@echo off
setlocal
cd /d "%~dp0"
set "pilotTarget=%LOCALAPPDATA%\DigitalLab\PilotApp"
if exist "%pilotTarget%\station.py" (
 echo Already installed. No changes made.
 pause
 exit /b 1
)
robocopy "%~dp0." "%pilotTarget%" /E /R:1 /W:1 /XF INSTALL.cmd
if errorlevel 8 (
 echo Installation failed
 pause
 exit /b 1
)
powershell -NoProfile -Command "$w=New-Object -ComObject WScript.Shell; $s=$w.CreateShortcut([IO.Path]::Combine([Environment]::GetFolderPath('Desktop'),'Digital Lab Hybrid Pilot.lnk')); $s.TargetPath=[IO.Path]::Combine($env:pilotTarget,'START.cmd'); $s.WorkingDirectory=$env:pilotTarget; $s.Save()"
echo Installed to %pilotTarget%
pause