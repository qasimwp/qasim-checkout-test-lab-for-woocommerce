@echo off
rem DEV ONLY. Replaces every OWNER_ placeholder in the plugin files in one pass.
rem
rem 1. Check or change the four values below.
rem 2. Run from the plugin folder:
rem      cd /d D:\xampp\htdocs\demo\wp-content\plugins\checkout-test-lab-for-woocommerce
rem      tools\fill-placeholders.bat
rem 3. Then build:  tools\build-zip.bat   (it stops if any OWNER_ placeholder is left)
rem
rem Files are written as UTF-8 without a byte-order mark (a BOM would break PHP output).

setlocal
cd /d "%~dp0.."

rem ---- Values (updated for the WordPress.org review: no own-domain URLs) ----
rem Only WordPress.org URLs here. The plugin has no Plugin URI, contact link or landing-page link,
rem and this script only replaces OWNER_ tokens, so it cannot add any of them back.
set "OWNER_NAME=Muhammad Qasim"
set "OWNER_WPORG_USERNAME=qasimwp"
set "OWNER_SITE_URL=https://profiles.wordpress.org/qasimwp/"
set "OWNER_SUPPORT_URL=https://wordpress.org/support/plugin/qasim-checkout-test-lab-for-woocommerce/"
rem ---------------------------------------------------------------------------

powershell -NoProfile -ExecutionPolicy Bypass -Command ^
  "$enc = New-Object System.Text.UTF8Encoding($false);" ^
  "$map = @{ 'OWNER_WPORG_USERNAME' = $env:OWNER_WPORG_USERNAME; 'OWNER_SUPPORT_URL' = $env:OWNER_SUPPORT_URL; 'OWNER_SITE_URL' = $env:OWNER_SITE_URL; 'OWNER_NAME' = $env:OWNER_NAME };" ^
  "$files = @('qasim-checkout-test-lab-for-woocommerce.php', 'uninstall.php', 'readme.txt') + (Get-ChildItem -Recurse -File -Path includes, assets | ForEach-Object { $_.FullName });" ^
  "foreach ($f in $files) { $p = (Resolve-Path $f).Path; $t = [System.IO.File]::ReadAllText($p); $n = $t; foreach ($k in @('OWNER_WPORG_USERNAME','OWNER_SUPPORT_URL','OWNER_SITE_URL','OWNER_NAME')) { $n = $n.Replace($k, $map[$k]) }; if ($n -ne $t) { [System.IO.File]::WriteAllText($p, $n, $enc); Write-Output ('Filled: ' + $f) } }"

echo.
echo Placeholders still present (should list nothing):
rem Same file list as above, so nothing outside the shipped files (spec, tools, vendor, .git) is reported.
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
  "$files = @('qasim-checkout-test-lab-for-woocommerce.php', 'uninstall.php', 'readme.txt') + (Get-ChildItem -Recurse -File -Path includes, assets | ForEach-Object { $_.FullName });" ^
  "$hits = Select-String -Path $files -SimpleMatch 'OWNER_';" ^
  "if ($hits) { $hits | ForEach-Object { Write-Output ($_.Path + ':' + $_.LineNumber + ': ' + $_.Line.Trim()) }; exit 1 } else { exit 0 }"
if errorlevel 1 (
	echo Some placeholders are left; see above.
	exit /b 1
)
echo None.
exit /b 0
