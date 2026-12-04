@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\dev-lan.ps1" stop
set "ATTENDANCE_STOP_RESULT=%errorlevel%"
if not "%ATTENDANCE_STOP_RESULT%"=="0" pause
exit /b %ATTENDANCE_STOP_RESULT%
