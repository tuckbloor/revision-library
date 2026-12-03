param(
    [Parameter(Mandatory)]
    [string] $Link,
    [string] $ServerOrigin = 'http://127.0.0.1:8013'
)

$ErrorActionPreference = 'Stop'
if ($Link -cnotmatch '^document-server://(libreoffice|office|acrobat)/([a-f0-9]{64})/([A-Za-z0-9._%~!()\x27-]{1,2400})$') {
    throw 'Invalid Document Server launch link.'
}
$editor = $Matches[1]
$ticket = $Matches[2]
$name = [Uri]::UnescapeDataString($Matches[3])
if ($name -match '[\\/:*?"<>|\p{C}]' -or $name -in @('.', '..')) {
    throw 'Invalid Document Server file name.'
}
if ($ServerOrigin -ne 'http://127.0.0.1:8013' -and $ServerOrigin -cnotmatch '^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$') {
    throw 'Invalid Document Server origin.'
}

$type = [IO.Path]::GetExtension($name).ToLowerInvariant()
if ($type -notin @('.docx', '.xlsx', '.odt', '.ods', '.pdf') -or ($editor -eq 'acrobat' -and $type -ne '.pdf')) {
    throw 'File type is unavailable in the selected editor.'
}

$programs = if ($editor -eq 'office') {
    $application = if ($type -eq '.docx') { 'WINWORD.EXE' } elseif ($type -eq '.xlsx') { 'EXCEL.EXE' } else { throw 'Microsoft Office is unavailable for this file type.' }
    @("Microsoft Office\root\Office16\$application", "Microsoft Office\Office16\$application", "Microsoft Office\Office15\$application")
} elseif ($editor -eq 'libreoffice') {
    @('LibreOffice\program\soffice.exe')
} else {
    @('Adobe\Acrobat DC\Acrobat\Acrobat.exe', 'Adobe\Acrobat Reader DC\Reader\AcroRd32.exe')
}

$binary = $null
$roots = @($env:ProgramFiles, ${env:ProgramFiles(x86)}, [Environment]::GetFolderPath('ProgramFiles'), [Environment]::GetFolderPath('ProgramFilesX86')) |
    Where-Object { $_ } | Select-Object -Unique
foreach ($folder in $roots) {
    foreach ($program in $programs) {
        $candidate = Join-Path $folder $program
        if (Test-Path -LiteralPath $candidate -PathType Leaf) { $binary = $candidate; break }
    }
    if ($binary) { break }
}
if (!$binary) { throw 'The selected desktop editor is not installed.' }

$address = $ServerOrigin + '/dav/edit/' + $ticket + '/' + [Uri]::EscapeDataString($name)
if ($editor -eq 'libreoffice') {
    $python = Join-Path (Split-Path -Parent $binary) 'python.exe'
    $bridge = Join-Path $PSScriptRoot 'open-libreoffice-editor.py'
    $arguments = @($bridge, $binary, $address, $ServerOrigin) | ForEach-Object { '"' + $_ + '"' }
    Start-Process -FilePath $python -ArgumentList $arguments -WindowStyle Hidden
    return
}
$arguments = if ($editor -eq 'office') { @($address) } else { @('/u', $address) }
Start-Process -FilePath $binary -ArgumentList $arguments -WindowStyle Normal

