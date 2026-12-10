@echo off
rem DEV ONLY. Builds qasim-checkout-test-lab-for-woocommerce.zip for WordPress.org.
rem
rem Run from the plugin folder:
rem   cd /d D:\xampp\htdocs\demo\wp-content\plugins\checkout-test-lab-for-woocommerce
rem   tools\build-zip.bat
rem
rem The ZIP has one top-level folder and only: the main file, uninstall.php, readme.txt, includes\ and assets\.
rem The build stops if any OWNER_ placeholder or dev-only code is left in those files.
rem   tools\build-zip.bat --dev   builds anyway when only OWNER_ placeholders are left (a check copy,
rem                               NOT for submission; the ZIP is named ...-DEV-NOT-FOR-SUBMISSION.zip).
rem Needs Windows 10 or later (tar.exe and findstr.exe are part of Windows).

setlocal
cd /d "%~dp0.."

rem Use Windows' own tar.exe (bsdtar). Another tar on PATH, for example Git's GNU tar, cannot write ZIP files.
set "TAR=%SystemRoot%\System32\tar.exe"
if not exist "%TAR%" (
	echo Windows tar.exe not found. Windows 10 or later is needed.
	exit /b 1
)

set SLUG=qasim-checkout-test-lab-for-woocommerce
set ZIP=%SLUG%.zip
if /i "%~1"=="--dev" set ZIP=%SLUG%-DEV-NOT-FOR-SUBMISSION.zip

if exist build rmdir /s /q build
if exist "%ZIP%" del /q "%ZIP%"

mkdir "build\%SLUG%" || goto :fail
copy /y "%SLUG%.php" "build\%SLUG%\" >nul || goto :fail
copy /y "uninstall.php" "build\%SLUG%\" >nul || goto :fail
copy /y "readme.txt" "build\%SLUG%\" >nul || goto :fail
xcopy /e /i /q /y "includes" "build\%SLUG%\includes" >nul || goto :fail
xcopy /e /i /q /y "assets" "build\%SLUG%\assets" >nul || goto :fail

rem Dev-only code must never ship.
findstr /s /n /i /r /c:"TEMP-SPIKE" /c:"TODO" /c:"var_dump" /c:"error_log" /c:"print_r" /c:"console\.log" "build\%SLUG%\*.php" "build\%SLUG%\*.js" "build\%SLUG%\*.css" "build\%SLUG%\*.txt"
if %errorlevel%==0 (
	echo.
	echo BUILD STOPPED: dev-only code found above.
	goto :fail
)

rem Owner placeholders must be filled in first (tools\fill-placeholders.bat).
findstr /s /n /c:"OWNER_" "build\%SLUG%\*"
if %errorlevel%==0 (
	echo.
	if /i "%~1"=="--dev" (
		echo WARNING: OWNER_ placeholders found above. Building a DEV check copy that must NOT be submitted.
	) else (
		echo BUILD STOPPED: OWNER_ placeholders found above. Run tools\fill-placeholders.bat first.
		goto :fail
	)
)

"%TAR%" -a -c -f "%ZIP%" -C build %SLUG% || goto :fail
echo.
echo Built %ZIP%
for %%F in ("%ZIP%") do echo Size: %%~zF bytes
echo.
echo Contents (tar -tf):
"%TAR%" -tf "%ZIP%"
rmdir /s /q build
exit /b 0

:fail
if exist build rmdir /s /q build
if exist "%ZIP%" del /q "%ZIP%"
exit /b 1
