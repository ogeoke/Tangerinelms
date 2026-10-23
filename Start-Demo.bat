@echo off
cd /d "%~dp0"
docker compose -f docker-compose.demo.yml up --build
pause
