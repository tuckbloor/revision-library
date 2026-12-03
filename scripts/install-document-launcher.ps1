param([string] $Gateway = '')
if ($Gateway -and $Gateway -cnotmatch '^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$') {
    throw 'Set Gateway to the approved internal HTTPS origin, without a path.'
}

$ErrorActionPreference = 'Stop'
$script = Join-Path $PSScriptRoot 'open-document.ps1'
if (!(Test-Path -LiteralPath $script -PathType Leaf)) { throw 'The Document Server launcher is missing.' }
$handler = 'HKCU:\Software\Classes\document-server'
$powerShell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$command = '"' + $powerShell + '" -NoLogo -NoProfile -NonInteractive -WindowStyle Hidden -File "' + $script + '" "%1"'
if ($Gateway) { $command += ' -ServerOrigin "' + $Gateway + '"' }
$commandKey = Join-Path $handler 'shell\open\command'
if ((Test-Path -LiteralPath $commandKey) -and ((Get-Item -LiteralPath $commandKey).GetValue('') -ne $command)) {
    throw 'This Windows account already has a different Document Server launcher.'
}
New-Item -Path $commandKey -Force | Out-Null
Set-Item -LiteralPath $handler -Value 'URL:Document Server editor'
New-ItemProperty -LiteralPath $handler -Name 'URL Protocol' -Value '' -PropertyType String -Force | Out-Null
Set-Item -LiteralPath $commandKey -Value $command
Write-Output 'Document Server editor launcher registered for this Windows account.'

