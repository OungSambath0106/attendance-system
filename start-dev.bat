@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\dev-lan.ps1" start %*
set "ATTENDANCE_START_RESULT=%errorlevel%"
if not "%ATTENDANCE_START_RESULT%"=="0" pause
exit /b %ATTENDANCE_START_RESULT%
