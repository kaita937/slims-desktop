param(
    [Parameter(Mandatory = $true, Position = 0)][string]$Version,
    [Parameter(Position = 1)][string]$Message = ""
)

$ErrorActionPreference = "Stop"

$CleanVer = $Version.Trim().TrimStart("v", "V")
if ($CleanVer -notmatch "^\d+\.\d+\.\d+$") {
    throw "Format versi tidak valid: '$Version'. Gunakan format semver seperti 9.8.1 atau 9.9.0"
}

$DesktopDir = Split-Path -Parent $PSScriptRoot
$RepoRoot   = Split-Path -Parent $DesktopDir
$PkgPath    = Join-Path $DesktopDir "package.json"

$pkgRaw = [System.IO.File]::ReadAllText($PkgPath, [System.Text.Encoding]::UTF8).TrimStart([char]0xFEFF)
$pkgUpdated = [regex]::Replace($pkgRaw, '"version"\s*:\s*"[^"]+"', "`"version`": `"$CleanVer`"", 1)
[System.IO.File]::WriteAllText($PkgPath, $pkgUpdated, (New-Object System.Text.UTF8Encoding($false)))

Set-Location $RepoRoot
git add -A

$CommitMsg = if ($Message) { "release: v$CleanVer - $Message" } else { "release: v$CleanVer" }
git commit -m $CommitMsg
if ($LASTEXITCODE -ne 0) { throw "git commit gagal" }

$TagName = "v$CleanVer"
git tag -f -a $TagName -m $CommitMsg
if ($LASTEXITCODE -ne 0) { throw "git tag gagal" }

git push origin main --follow-tags
if ($LASTEXITCODE -ne 0) {
    throw "git push gagal. Jika mengubah .github/workflows, jalankan: gh auth refresh -h github.com -s workflow"
}

Write-Host "=== Rilis $TagName berhasil di-push ke GitHub! ==="
Write-Host "GitHub Actions kini sedang mem-build Installer (.exe), Portable (.zip), dan latest.yml secara otomatis."
Write-Host "Pantau progres di: https://github.com/kaita937/slims-desktop/actions"
