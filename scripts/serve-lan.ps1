# Laravel dev server on LAN; clears inherited DB_* so .env wins over Windows/Cursor global vars.
$vars = @(
    'DB_CONNECTION', 'DB_DATABASE', 'DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD'
)
foreach ($v in $vars) {
    Remove-Item "Env:$v" -ErrorAction SilentlyContinue
}

Set-Location (Split-Path -Parent $PSScriptRoot)
php artisan serve --host=0.0.0.0 --port=8000
