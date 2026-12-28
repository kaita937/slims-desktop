param(
    [Parameter(Mandatory = $true)][int]$AppPid,
    [Parameter(Mandatory = $true)][string]$StageDir,
    [Parameter(Mandatory = $true)][string]$TargetDir,
    [string]$ExeName = "SLiMS Desktop.exe",
    [string]$ZipPath = "",
    [switch]$NoRelaunch
)

$ErrorActionPreference = "Continue"
$LogFile = Join-Path $env:TEMP "slims-portable-update.log"

function Write-UpdateLog([string]$Msg) {
    $ts = (Get-Date).ToString("yyyy-MM-dd HH:mm:ss")
    Add-Content -Path $LogFile -Value "[$ts] $Msg"
}

Write-UpdateLog "Starting portable update: PID=$AppPid Stage=$StageDir Target=$TargetDir"

# 1. Wait up to 35 seconds for main Electron PID to exit
for ($i = 0; $i -lt 70; $i++) {
    $proc = Get-Process -Id $AppPid -ErrorAction SilentlyContinue
    if (-not $proc) { break }
    Start-Sleep -Milliseconds 500
}

# Ensure no child httpd.exe / mariadbd.exe running from TargetDir holds file locks
$normTarget = [System.IO.Path]::GetFullPath($TargetDir).ToLowerInvariant()
Get-Process httpd, mariadbd, mysqld, "SLiMS Desktop" -ErrorAction SilentlyContinue | ForEach-Object {
    try {
        if ($_.Path -and $_.Path.ToLowerInvariant().StartsWith($normTarget)) {
            Write-UpdateLog "Stopping lingering process $($_.Name) ($($_.Id))"
            Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue
        }
    } catch {}
}
Start-Sleep -Milliseconds 800

# Detect if extracted archive placed files inside a single subfolder
$SourceRoot = $StageDir
if (-not (Test-Path (Join-Path $SourceRoot $ExeName))) {
    $sub = Get-ChildItem -Path $StageDir -Directory -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($sub -and (Test-Path (Join-Path $sub.FullName $ExeName))) {
        $SourceRoot = $sub.FullName
    }
}

if (-not (Test-Path (Join-Path $SourceRoot $ExeName))) {
    Write-UpdateLog "ERROR: $ExeName not found inside $SourceRoot"
    exit 1
}

# 2. Replace application files while strictly preserving user data/ and portable.flag
$ProtectedNames = @("data", "portable.flag")

Get-ChildItem -Path $TargetDir -Force -ErrorAction SilentlyContinue | ForEach-Object {
    if ($ProtectedNames -contains $_.Name) {
        Write-UpdateLog "Preserving protected item: $($_.Name)"
        return
    }
    try {
        Remove-Item -LiteralPath $_.FullName -Recurse -Force -ErrorAction Stop
    } catch {
        Write-UpdateLog "Retry delete on $($_.Name): $_"
        Start-Sleep -Seconds 1
        Remove-Item -LiteralPath $_.FullName -Recurse -Force -ErrorAction SilentlyContinue
    }
}

Get-ChildItem -Path $SourceRoot -Force | ForEach-Object {
    if ($ProtectedNames -contains $_.Name) { return }
    $dest = Join-Path $TargetDir $_.Name
    Copy-Item -LiteralPath $_.FullName -Destination $dest -Recurse -Force
}

# Guarantee portable.flag stays present
$flagFile = Join-Path $TargetDir "portable.flag"
if (-not (Test-Path $flagFile)) {
    Set-Content -Path $flagFile -Value "portable" -NoNewline
}

# 3. Cleanup staging files (and any older interrupted portable-staged-* / portable-update-* leftovers)
try {
    if (Test-Path $StageDir) {
        Remove-Item -LiteralPath $StageDir -Recurse -Force -ErrorAction SilentlyContinue
        if (Test-Path $StageDir) {
            & cmd.exe /d /c "rmdir /s /q `"$StageDir`"" *> $null
        }
    }
    if ($ZipPath -and (Test-Path $ZipPath)) {
        Remove-Item -LiteralPath $ZipPath -Force -ErrorAction SilentlyContinue
    }
    $TempParent = Split-Path -Parent $StageDir
    if ($TempParent -and (Test-Path $TempParent)) {
        Get-ChildItem -Path $TempParent -Force -ErrorAction SilentlyContinue | Where-Object {
            $_.Name -like "portable-staged-*" -or $_.Name -like "portable-update-*.zip" -or $_.Name -like "portable-update-*.part"
        } | ForEach-Object {
            if ($_.PSIsContainer) {
                Remove-Item -LiteralPath $_.FullName -Recurse -Force -ErrorAction SilentlyContinue
                if (Test-Path $_.FullName) { & cmd.exe /d /c "rmdir /s /q `"$($_.FullName)`"" *> $null }
            } else {
                Remove-Item -LiteralPath $_.FullName -Force -ErrorAction SilentlyContinue
            }
        }
    }
} catch {}

# 4. Relaunch updated SLiMS Desktop.exe
$NewExe = Join-Path $TargetDir $ExeName
if (-not $NoRelaunch) {
    Write-UpdateLog "Update complete! Relaunching $NewExe"
    Start-Process -FilePath $NewExe -WorkingDirectory $TargetDir
} else {
    Write-UpdateLog "Update complete (NoRelaunch specified)."
}
