@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\dev-lan.ps1" stop
exit /b %errorlevel%
