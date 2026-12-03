$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$php = (Get-Command php -ErrorAction Stop).Source
$router = Join-Path $root 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
Set-Location -LiteralPath (Join-Path $root 'public')
& $php -d upload_max_filesize=16M -d post_max_size=18M -S 127.0.0.1:8013 $router
exit $LASTEXITCODE

