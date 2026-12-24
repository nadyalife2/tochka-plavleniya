@echo off
chcp 65001 >nul
title Точка Плавления — Локальное превью (theme4)
echo Запуск локального превью сайта на http://127.0.0.1:8088/ ...
start "" "http://127.0.0.1:8088/"
"C:\Users\nadya\php_portable\php.exe" -S 127.0.0.1:8088 -t "%~dp0theme4" "%~dp0theme4\router.php"
pause
