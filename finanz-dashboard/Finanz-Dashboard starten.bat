@echo off
REM Windows: Doppelklick startet das Finanz-Dashboard (Fenster offen lassen).
chcp 65001 >nul
cd /d "%~dp0"
set "PY="
py -3 --version >nul 2>&1 && set "PY=py -3"
if not defined PY python --version >nul 2>&1 && set "PY=python"
if not defined PY (
  echo.
  echo  Python ist auf diesem PC noch nicht installiert.
  echo.
  echo  So geht es (einmalig, ca. 3 Minuten^):
  echo   1. Gleich oeffnet sich der Microsoft Store mit "Python 3.13".
  echo   2. Dort auf "Herunterladen" bzw. "Installieren" klicken.
  echo   3. Danach diese Datei erneut doppelklicken.
  echo.
  pause
  start "" "ms-windows-store://pdp/?ProductId=9PNRBTZXMB4Z"
  exit /b
)
%PY% finanz-bridge.py
pause
