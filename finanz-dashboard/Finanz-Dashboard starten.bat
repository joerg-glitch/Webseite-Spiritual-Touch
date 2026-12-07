@echo off
REM Windows: Doppelklick startet das Finanz-Dashboard (Fenster offen lassen).
cd /d "%~dp0"
where py >nul 2>nul && (py -3 finanz-bridge.py) || (python finanz-bridge.py)
pause
