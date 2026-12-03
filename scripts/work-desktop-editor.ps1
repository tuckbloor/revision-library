$ErrorActionPreference = 'Stop'
$queue = Join-Path $PSScriptRoot '..\storage\app\private\desktop-launch'
$queue = (New-Item -ItemType Directory -Path $queue -Force).FullName
$heartbeat = Join-Path $queue 'heartbeat'
try {
    $workerLock = [IO.File]::Open((Join-Path $queue 'worker.lock'), 'OpenOrCreate', 'ReadWrite', 'None')
} catch [IO.IOException] {
    throw 'The document desktop launcher is already running.'
}
try {
    while ($true) {
        [IO.File]::WriteAllText($heartbeat, [DateTime]::UtcNow.ToString('o'))
        foreach ($request in (Get-ChildItem -LiteralPath $queue -Filter '*.request' -File)) {
            if ($request.BaseName -cnotmatch '^[a-f0-9]{32}$') { continue }
            $status = 'failed'
            try {
                if ($request.LastWriteTimeUtc -gt [DateTime]::UtcNow.AddSeconds(-20)) {
                    & (Join-Path $PSScriptRoot 'open-document.ps1') ([IO.File]::ReadAllText($request.FullName).Trim())
                    $status = 'started'
                }
            } catch {
                Write-Warning ('A document launch failed: ' + $_.Exception.GetType().Name)
            } finally {
                [IO.File]::WriteAllText((Join-Path $queue ($request.BaseName + '.result')), $status)
                Remove-Item -LiteralPath $request.FullName -ErrorAction SilentlyContinue
            }
        }
        foreach ($expired in (Get-ChildItem -LiteralPath $queue -Filter '*.result' -File)) {
            if ($expired.BaseName -cmatch '^[a-f0-9]{32}$' -and $expired.LastWriteTimeUtc -lt [DateTime]::UtcNow.AddMinutes(-1)) {
                Remove-Item -LiteralPath $expired.FullName -ErrorAction SilentlyContinue
            }
        }
        Start-Sleep -Milliseconds 250
    }
} finally {
    $workerLock.Dispose()
}

