@echo off
chcp 65001 >nul
title Точка Плавления — WordPress в Docker (:8040)
echo Запуск контейнеров WordPress + MySQL...
cd /d "%~dp0"
docker compose --profile wp up -d
echo.
echo Активные контейнеры и порты:
docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
echo.
echo Ссылки:
echo   Сайт WordPress:      http://127.0.0.1:8040/
echo   Админка (статьи):    http://127.0.0.1:8040/wp-admin/
echo   Локальное превью:    http://127.0.0.1:8088/
echo   8 калькуляторов:     http://127.0.0.1:8088/interactive.php
echo.
start "" "http://127.0.0.1:8040/"
pause
