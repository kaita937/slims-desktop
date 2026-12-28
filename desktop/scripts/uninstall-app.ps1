param(
    [Parameter(Mandatory = $true)][int]$AppPid,
    [Parameter(Mandatory = $true)][ValidateSet("nsis", "portable")][string]$Mode,
    [Parameter(Mandatory = $true)][string]$TargetDir,
    [string]$DataDir = "",
    [string]$ElectronAppDataDir = "",
    [switch]$DeleteData,
    [switch]$Silent
)

$ErrorActionPreference = "Continue"
Set-Location $env:TEMP

$LogFile = Join-Path $env:TEMP "slims-uninstall.log"
function Write-UninstallLog([string]$Msg) {
    $ts = (Get-Date).ToString("yyyy-MM-dd HH:mm:ss")
    Add-Content -Path $LogFile -Value "[$ts] $Msg"
}

Write-UninstallLog "Starting uninstall: PID=$AppPid Mode=$Mode Target=$TargetDir DataDir=$DataDir DeleteData=$DeleteData"

# 1. Wait up to 35 seconds for main Electron PID to exit
if ($AppPid -gt 0) {
    for ($i = 0; $i -lt 70; $i++) {
        $proc = Get-Process -Id $AppPid -ErrorAction SilentlyContinue
        if (-not $proc) { break }
        Start-Sleep -Milliseconds 500
    }
}

# Stop any lingering httpd / mariadbd / SLiMS Desktop processes strictly inside TargetDir
$normTarget = [System.IO.Path]::GetFullPath($TargetDir).TrimEnd('\', '/').ToLowerInvariant()
Get-Process httpd, mariadbd, mysqld, "SLiMS Desktop" -ErrorAction SilentlyContinue | ForEach-Object {
    try {
        if ($_.Path -and $_.Path.ToLowerInvariant().StartsWith($normTarget)) {
            Write-UninstallLog "Stopping lingering process $($_.Name) ($($_.Id))"
            Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue
        }
    } catch {}
}
Start-Sleep -Milliseconds 700

# 2. Best-effort cleanup of Windows Firewall rule (if current user has rights)
try {
    & netsh.exe advfirewall firewall delete rule name="SLiMS Desktop WiFi HTTP" *> $null
} catch {}

function Remove-SafeDirectory([string]$DirPath) {
    if ([string]::IsNullOrWhiteSpace($DirPath)) { return }
    if (-not (Test-Path -LiteralPath $DirPath)) { return }
    $full = [System.IO.Path]::GetFullPath($DirPath).TrimEnd('\', '/')
    # Guardrail: never delete drive root or top-level user profile
    if ($full.Length -le 10) {
        Write-UninstallLog "Refusing to delete suspiciously short path: $full"
        return
    }
    try {
        Remove-Item -LiteralPath $full -Recurse -Force -ErrorAction Stop
    } catch {
        Start-Sleep -Milliseconds 800
        & cmd.exe /c "rmdir /s /q `"$full`"" *> $null
    }
}

function Remove-MatchingShortcuts([string]$NormalizedTargetRoot) {
    $locations = @(
        [Environment]::GetFolderPath("Desktop"),
        [Environment]::GetFolderPath("Programs")
    )
    try {
        $wsh = New-Object -ComObject WScript.Shell
        foreach ($loc in $locations) {
            if (-not $loc -or -not (Test-Path -LiteralPath $loc)) { continue }
            Get-ChildItem -LiteralPath $loc -Filter "*.lnk" -Recurse -ErrorAction SilentlyContinue | ForEach-Object {
                try {
                    $sc = $wsh.CreateShortcut($_.FullName)
                    if ($sc.TargetPath -and $sc.TargetPath.ToLowerInvariant().StartsWith($NormalizedTargetRoot)) {
                        Remove-Item -LiteralPath $_.FullName -Force -ErrorAction SilentlyContinue
                    }
                } catch {}
            }
        }
    } catch {}
}

# 3. Execute mode-specific removal
$UninstallerExe = Join-Path $TargetDir "Uninstall SLiMS Desktop.exe"
if ($Mode -eq "nsis" -and (Test-Path -LiteralPath $UninstallerExe)) {
    $unArgs = @("/S")
    if ($DeleteData) {
        $unArgs += "--delete-app-data"
    }
    Write-UninstallLog "Running NSIS uninstaller: $UninstallerExe $($unArgs -join ' ')"
    Start-Process -FilePath $UninstallerExe -ArgumentList $unArgs -WorkingDirectory $env:TEMP -Wait

    # NSIS /S spawns a temp copy in %TEMP% and returns early; wait until main exe is removed
    $MainExe = Join-Path $TargetDir "SLiMS Desktop.exe"
    for ($w = 0; $w -lt 60; $w++) {
        if (-not (Test-Path -LiteralPath $MainExe)) { break }
        Start-Sleep -Milliseconds 500
    }

    if ($DeleteData) {
        Remove-SafeDirectory $DataDir
        Remove-SafeDirectory $ElectronAppDataDir
    }
} else {
    Write-UninstallLog "Running portable file removal on $TargetDir (DeleteData=$DeleteData)"
    if (-not $Silent) {
        Remove-MatchingShortcuts $normTarget
    }

    if ($ElectronAppDataDir) {
        Remove-SafeDirectory $ElectronAppDataDir
    }

    if ($DeleteData) {
        Remove-SafeDirectory $TargetDir
        if ($DataDir -and ($DataDir -ne (Join-Path $TargetDir "data"))) {
            Remove-SafeDirectory $DataDir
        }
    } else {
        if (Test-Path -LiteralPath $TargetDir) {
            Get-ChildItem -LiteralPath $TargetDir -Force -ErrorAction SilentlyContinue | ForEach-Object {
                if ($_.Name -ieq "data") {
                    Write-UninstallLog "Preserving portable data directory: $($_.FullName)"
                    return
                }
                try {
                    Remove-Item -LiteralPath $_.FullName -Recurse -Force -ErrorAction Stop
                } catch {
                    Start-Sleep -Milliseconds 600
                    Remove-Item -LiteralPath $_.FullName -Recurse -Force -ErrorAction SilentlyContinue
                }
            }
        }
    }
}

Write-UninstallLog "Uninstall completed."

if (-not $Silent) {
    try {
        Add-Type -AssemblyName System.Windows.Forms
        if ($DeleteData) {
            $msg = "SLiMS Desktop beserta seluruh data perpustakaan telah berhasil dihapus sepenuhnya dari komputer ini."
        } else {
            $msg = "Aplikasi SLiMS Desktop telah berhasil di-uninstall.`n`nData perpustakaan Anda (buku, anggota, transaksi, sampul, dan PDF) tetap tersimpan aman di:`n$DataDir"
        }
        [System.Windows.Forms.MessageBox]::Show(
            $msg,
            "Uninstall SLiMS Desktop Selesai",
            [System.Windows.Forms.MessageBoxButtons]::OK,
            [System.Windows.Forms.MessageBoxIcon]::Information
        ) | Out-Null
    } catch {}
}
