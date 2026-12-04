@echo off
if "%~1"=="backend" (
    title CARE Attendance - Backend
    php artisan serve --host=0.0.0.0 --port=%~2 --no-reload
    exit /b
)
if "%~1"=="frontend" (
    title CARE Attendance - Frontend
    if "%~2"=="5173" (
        call npm.cmd run dev -- --host 0.0.0.0 --strictPort
    ) else (
        call npm.cmd run dev -- --host 0.0.0.0 --port %~2 --strictPort --bypass-lock
    )
    exit /b
)
if "%~1"=="scheduler" (
    title CARE Attendance - Scheduler
    php artisan schedule:work
    exit /b
)
exit /b 1
