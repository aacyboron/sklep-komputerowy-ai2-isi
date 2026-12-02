@echo off
setlocal
cd /d "%~dp0"

docker run --rm --volume "%CD%:/workspace" --workdir /workspace python:3.12-slim python setup-docker-env.py
if errorlevel 1 exit /b 1

if /I "%~1"=="--build" (
    docker compose up -d --build
) else (
    docker compose up -d
)
exit /b %errorlevel%
