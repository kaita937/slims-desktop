param(
    [ValidateSet("portable", "nsis-watch")][string]$Mode = "portable",
    [Parameter(Mandatory = $true)][int]$AppPid,
    [string]$StageDir = "",
    [Parameter(Mandatory = $true)][string]$TargetDir,
    [string]$ExeName = "SLiMS Desktop.exe",
    [string]$ZipPath = "",
    [string]$TargetVersion = "",
    [switch]$NoRelaunch,
    [switch]$Silent
)

$ErrorActionPreference = "Continue"
$LogFile = Join-Path $env:TEMP "slims-portable-update.log"
$ShowGui = (-not $Silent) -and (-not $NoRelaunch)
$script:Form = $null
$script:StatusLabel = $null
$script:ProgressBar = $null
$script:PctLabel = $null
$script:CloseBtn = $null

function Write-UpdateLog([string]$Msg) {
    $ts = (Get-Date).ToString("yyyy-MM-dd HH:mm:ss")
    Add-Content -Path $LogFile -Value "[$ts] [$Mode] $Msg"
}

function Pump-GuiEvents() {
    if ($script:Form -and -not $script:Form.IsDisposed) {
        [System.Windows.Forms.Application]::DoEvents()
    }
}

function Wait-WithEvents([int]$TotalMs) {
    $remaining = $TotalMs
    while ($remaining -gt 0) {
        $step = [Math]::Min(150, $remaining)
        Start-Sleep -Milliseconds $step
        Pump-GuiEvents
        $remaining -= $step
    }
}

function Initialize-OverlayWindow() {
    if (-not $ShowGui) { return }
    try {
        Add-Type -AssemblyName System.Windows.Forms
        Add-Type -AssemblyName System.Drawing
        [System.Windows.Forms.Application]::EnableVisualStyles()

        $verSuffix = if ($TargetVersion) { " ke v$TargetVersion" } else { "" }

        $form = New-Object System.Windows.Forms.Form
        $form.Text = "Memperbarui SLiMS Desktop"
        $form.Size = New-Object System.Drawing.Size(470, 215)
        $form.StartPosition = "CenterScreen"
        $form.FormBorderStyle = "FixedDialog"
        $form.ControlBox = $false
        $form.TopMost = $true
        $form.ShowInTaskbar = $true
        $form.BackColor = [System.Drawing.Color]::FromArgb(15, 23, 42)
        $form.ForeColor = [System.Drawing.Color]::FromArgb(248, 250, 252)

        $titleLbl = New-Object System.Windows.Forms.Label
        $titleLbl.Text = "Memperbarui SLiMS Desktop$verSuffix..."
        $titleLbl.Font = New-Object System.Drawing.Font("Segoe UI", 12, [System.Drawing.FontStyle]::Bold)
        $titleLbl.ForeColor = [System.Drawing.Color]::FromArgb(248, 250, 252)
        $titleLbl.Location = New-Object System.Drawing.Point(24, 20)
        $titleLbl.Size = New-Object System.Drawing.Size(410, 26)
        $form.Controls.Add($titleLbl)

        $statusLbl = New-Object System.Windows.Forms.Label
        $statusLbl.Text = "Menutup proses aplikasi lama dengan aman..."
        $statusLbl.Font = New-Object System.Drawing.Font("Segoe UI", 9.5)
        $statusLbl.ForeColor = [System.Drawing.Color]::FromArgb(148, 163, 184)
        $statusLbl.Location = New-Object System.Drawing.Point(24, 52)
        $statusLbl.Size = New-Object System.Drawing.Size(410, 22)
        $form.Controls.Add($statusLbl)

        $pbar = New-Object System.Windows.Forms.ProgressBar
        $pbar.Location = New-Object System.Drawing.Point(24, 82)
        $pbar.Size = New-Object System.Drawing.Size(408, 18)
        $pbar.Minimum = 0
        $pbar.Maximum = 100
        if ($Mode -eq "nsis-watch") {
            $pbar.Style = "Marquee"
            $pbar.MarqueeAnimationSpeed = 28
        } else {
            $pbar.Style = "Continuous"
            $pbar.Value = 5
        }
        $form.Controls.Add($pbar)

        $pctLbl = New-Object System.Windows.Forms.Label
        $pctLbl.Text = if ($Mode -eq "nsis-watch") { "Sedang berlangsung..." } else { "5%" }
        $pctLbl.Font = New-Object System.Drawing.Font("Segoe UI", 8.5)
        $pctLbl.ForeColor = [System.Drawing.Color]::FromArgb(203, 213, 225)
        $pctLbl.TextAlign = "MiddleRight"
        $pctLbl.Location = New-Object System.Drawing.Point(24, 104)
        $pctLbl.Size = New-Object System.Drawing.Size(408, 18)
        $form.Controls.Add($pctLbl)

        $warnLbl = New-Object System.Windows.Forms.Label
        $warnLbl.Text = "PENTING: Jangan buka shortcut SLiMS Desktop sampai aplikasi terbuka otomatis. Seluruh database dan koleksi Anda tetap aman."
        $warnLbl.Font = New-Object System.Drawing.Font("Segoe UI", 8.5)
        $warnLbl.ForeColor = [System.Drawing.Color]::FromArgb(251, 191, 36)
        $warnLbl.Location = New-Object System.Drawing.Point(24, 128)
        $warnLbl.Size = New-Object System.Drawing.Size(408, 36)
        $form.Controls.Add($warnLbl)

        $closeBtn = New-Object System.Windows.Forms.Button
        $closeBtn.Text = "Tutup"
        $closeBtn.Size = New-Object System.Drawing.Size(76, 24)
        $closeBtn.Location = New-Object System.Drawing.Point(356, 17)
        $closeBtn.BackColor = [System.Drawing.Color]::FromArgb(51, 65, 85)
        $closeBtn.ForeColor = [System.Drawing.Color]::White
        $closeBtn.FlatStyle = "Flat"
        $closeBtn.Visible = $false
        $closeBtn.Add_Click({
            $script:Form.Tag = "USER_CLOSED"
            $script:Form.Close()
        })
        $form.Controls.Add($closeBtn)

        $script:Form = $form
        $script:StatusLabel = $statusLbl
        $script:ProgressBar = $pbar
        $script:PctLabel = $pctLbl
        $script:CloseBtn = $closeBtn

        $form.Show()
        $form.BringToFront()
        Pump-GuiEvents
    } catch {
        Write-UpdateLog "Overlay GUI unavailable: $_"
        $script:Form = $null
    }
}

function Set-OverlayStatus([string]$Text, [int]$Percent = -1, [string]$RightText = "") {
    if (-not $script:Form -or $script:Form.IsDisposed) { return }
    try {
        if ($Text) { $script:StatusLabel.Text = $Text }
        if ($Percent -ge 0) {
            $clamped = [Math]::Max(0, [Math]::Min(100, $Percent))
            if ($script:ProgressBar.Style -ne "Continuous") {
                $script:ProgressBar.Style = "Continuous"
            }
            $script:ProgressBar.Value = $clamped
            $script:PctLabel.Text = if ($RightText) { $RightText } else { "$clamped%" }
        } elseif ($RightText) {
            $script:PctLabel.Text = $RightText
        }
        Pump-GuiEvents
    } catch {}
}

function Close-OverlayWindow() {
    if ($script:Form -and -not $script:Form.IsDisposed) {
        try {
            $script:Form.Close()
            $script:Form.Dispose()
        } catch {}
    }
    $script:Form = $null
}

Initialize-OverlayWindow

try {
    if ($Mode -eq "nsis-watch") {
        Write-UpdateLog "Starting NSIS update overlay: PID=$AppPid Target=$TargetDir Exe=$ExeName Ver=$TargetVersion"
        $normTarget = [System.IO.Path]::GetFullPath($TargetDir).TrimEnd('\', '/').ToLowerInvariant()
        $exeBaseName = [System.IO.Path]::GetFileNameWithoutExtension($ExeName)

        # 1. Wait up to 35s for old Electron PID to exit
        if ($AppPid -gt 0) {
            for ($i = 0; $i -lt 140; $i++) {
                if ($script:Form -and $script:Form.Tag -eq "USER_CLOSED") { break }
                $oldProc = Get-Process -Id $AppPid -ErrorAction SilentlyContinue
                if (-not $oldProc) { break }
                Wait-WithEvents 250
            }
        }

        Set-OverlayStatus "Memasang file aplikasi baru ke komputer (15-45 detik)..." -1 "Mohon tunggu..."

        # 2. Keep overlay visible until the newly installed app launches and opens a window (max 180s)
        $sw = [System.Diagnostics.Stopwatch]::StartNew()
        $newProcFoundAt = $null
        while ($sw.Elapsed.TotalSeconds -lt 180) {
            if ($script:Form -and $script:Form.Tag -eq "USER_CLOSED") {
                Write-UpdateLog "Overlay closed manually by user"
                break
            }

            if ($sw.Elapsed.TotalSeconds -ge 45 -and $script:CloseBtn -and -not $script:CloseBtn.Visible) {
                $script:CloseBtn.Visible = $true
            }

            $elapsedSec = [int]$sw.Elapsed.TotalSeconds
            $newProc = Get-Process -Name $exeBaseName -ErrorAction SilentlyContinue | Where-Object {
                $_.Id -ne $AppPid
            } | ForEach-Object {
                $pMatch = $false
                try {
                    if ($_.Path -and $_.Path.ToLowerInvariant().StartsWith($normTarget)) {
                        $pMatch = $true
                    }
                } catch {
                    # Ignore access-denied when checking elevated process path
                    $pMatch = $true
                }
                if ($pMatch) { $_ }
            } | Select-Object -First 1

            if ($newProc) {
                if (-not $newProcFoundAt) {
                    $newProcFoundAt = $sw.Elapsed.TotalSeconds
                    Write-UpdateLog "Detected updated process PID=$($newProc.Id)"
                    Set-OverlayStatus "Pembaruan selesai! Membuka SLiMS Desktop..." 100 "Selesai"
                }
                if ($newProc.MainWindowHandle -ne [IntPtr]::Zero -or ($sw.Elapsed.TotalSeconds - $newProcFoundAt) -ge 4) {
                    Wait-WithEvents 1000
                    break
                }
            } else {
                Set-OverlayStatus "Memasang file aplikasi baru ke komputer..." -1 "Berjalan ($elapsedSec dtk)"
            }

            Wait-WithEvents 250
        }

        Write-UpdateLog "NSIS overlay exiting after $([int]$sw.Elapsed.TotalSeconds)s"
        exit 0
    }

    # --- PORTABLE UPDATE MODE ---
    if (-not $StageDir) {
        throw "StageDir wajib diisi pada mode portable."
    }

    Write-UpdateLog "Starting portable update: PID=$AppPid Stage=$StageDir Target=$TargetDir"
    Set-OverlayStatus "Menutup proses aplikasi lama dengan aman..." 10

    # 1. Wait up to 35 seconds for main Electron PID to exit
    if ($AppPid -gt 0) {
        for ($i = 0; $i -lt 70; $i++) {
            $proc = Get-Process -Id $AppPid -ErrorAction SilentlyContinue
            if (-not $proc) { break }
            Wait-WithEvents 500
        }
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
    Wait-WithEvents 800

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
    $oldItems = @(Get-ChildItem -Path $TargetDir -Force -ErrorAction SilentlyContinue | Where-Object { $ProtectedNames -notcontains $_.Name })
    $oldCount = [Math]::Max(1, $oldItems.Count)
    $oldIdx = 0

    Set-OverlayStatus "Menyiapkan folder aplikasi (data tetap aman)..." 20
    foreach ($item in $oldItems) {
        $oldIdx++
        $pct = 20 + [int](($oldIdx / $oldCount) * 20)
        Set-OverlayStatus "Menghapus file versi lama ($oldIdx/$oldCount)..." $pct
        try {
            Remove-Item -LiteralPath $item.FullName -Recurse -Force -ErrorAction Stop
        } catch {
            Write-UpdateLog "Retry delete on $($item.Name): $_"
            Wait-WithEvents 800
            Remove-Item -LiteralPath $item.FullName -Recurse -Force -ErrorAction SilentlyContinue
        }
        Pump-GuiEvents
    }

    $newItems = @(Get-ChildItem -Path $SourceRoot -Force | Where-Object { $ProtectedNames -notcontains $_.Name })
    $newCount = [Math]::Max(1, $newItems.Count)
    $newIdx = 0
    foreach ($item in $newItems) {
        $newIdx++
        $pct = 40 + [int](($newIdx / $newCount) * 48)
        Set-OverlayStatus "Memasang file aplikasi baru ($newIdx/$newCount)..." $pct
        $dest = Join-Path $TargetDir $item.Name
        Copy-Item -LiteralPath $item.FullName -Destination $dest -Recurse -Force
        Pump-GuiEvents
    }

    # Guarantee portable.flag stays present
    $flagFile = Join-Path $TargetDir "portable.flag"
    if (-not (Test-Path $flagFile)) {
        Set-Content -Path $flagFile -Value "portable" -NoNewline
    }

    # 3. Cleanup staging files (and any older interrupted portable-staged-* / portable-update-* leftovers)
    Set-OverlayStatus "Membersihkan file sementara..." 92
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
        Set-OverlayStatus "Pembaruan selesai! Membuka kembali SLiMS Desktop..." 98
        $launched = Start-Process -FilePath $NewExe -WorkingDirectory $TargetDir -PassThru
        if ($launched) {
            for ($w = 0; $w -lt 40; $w++) {
                $launched.Refresh()
                if ($launched.MainWindowHandle -ne [IntPtr]::Zero) { break }
                Wait-WithEvents 250
            }
        }
        Set-OverlayStatus "SLiMS Desktop siap digunakan." 100
        Wait-WithEvents 600
    } else {
        Write-UpdateLog "Update complete (NoRelaunch specified)."
    }
} finally {
    Close-OverlayWindow
}
