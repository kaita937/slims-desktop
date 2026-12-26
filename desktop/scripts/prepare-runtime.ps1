param(
    [string]$ApacheSource = "C:\laragon\bin\apache\httpd-2.4.54-win64-VS16",
    [string]$PhpSource    = "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64",
    [string]$MariaDbUrl   = "https://archive.mariadb.org/mariadb-10.11.10/winx64-packages/mariadb-10.11.10-winx64.zip",
    [string]$MariaDbVer   = "mariadb-10.11.10-winx64",
    [switch]$FromReleaseCache,
    [string]$ReleaseCacheUrl = "https://github.com/kaita937/slims-desktop/releases/download/runtime-win64-v1/slims-runtime-win64-v1.zip"
)

$ErrorActionPreference = "Stop"

$DesktopDir = Split-Path -Parent $PSScriptRoot
$RuntimeDir = Join-Path $DesktopDir "runtime"
$TmpDir     = Join-Path $DesktopDir ".tmp"

New-Item -ItemType Directory -Force -Path $RuntimeDir | Out-Null
New-Item -ItemType Directory -Force -Path $TmpDir | Out-Null

if ($FromReleaseCache) {
    Write-Host "=== Fetching pre-packaged Windows runtime cache ==="
    $CacheZip = Join-Path $TmpDir "slims-runtime-win64-v1.zip"
    if (-not (Test-Path $CacheZip) -or (Get-Item $CacheZip).Length -lt 20MB) {
        if (Test-Path $CacheZip) { Remove-Item $CacheZip -Force }
        & curl.exe -L --fail --retry 3 --retry-delay 3 -o $CacheZip $ReleaseCacheUrl
        if ($LASTEXITCODE -ne 0) {
            throw "Failed to download runtime cache from $ReleaseCacheUrl"
        }
    }
    if (Test-Path $RuntimeDir) { Remove-Item $RuntimeDir -Recurse -Force }
    New-Item -ItemType Directory -Force -Path $RuntimeDir | Out-Null
    Expand-Archive -Path $CacheZip -DestinationPath $RuntimeDir -Force
    $caCheck = Join-Path $RuntimeDir "php\extras\ssl\cacert.pem"
    if (-not (Test-Path $caCheck)) {
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $caCheck) | Out-Null
        & curl.exe -L --fail --retry 3 -o $caCheck "https://curl.se/ca/cacert.pem"
    }
    $totalMB = [math]::Round(((Get-ChildItem $RuntimeDir -Recurse -File | Measure-Object Length -Sum).Sum / 1MB), 1)
    Write-Host "=== RUNTIME CACHE READY (Total: $totalMB MB) ==="
    exit 0
}

function Copy-VcRuntimeDlls([string]$TargetDir) {
    $dlls = @("vcruntime140.dll", "vcruntime140_1.dll", "msvcp140.dll")
    foreach ($dll in $dlls) {
        $sysPath = Join-Path $env:SystemRoot "System32\$dll"
        $dstPath = Join-Path $TargetDir $dll
        if ((Test-Path $sysPath) -and -not (Test-Path $dstPath)) {
            Copy-Item $sysPath $dstPath -Force
        }
    }
}

Write-Host "=== [1/3] Preparing PHP 8.3 Thread-Safe ==="
$PhpTarget = Join-Path $RuntimeDir "php"
if (Test-Path $PhpTarget) { Remove-Item $PhpTarget -Recurse -Force }
New-Item -ItemType Directory -Force -Path $PhpTarget | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $PhpTarget "ext") | Out-Null

if (-not (Test-Path (Join-Path $PhpSource "php8apache2_4.dll"))) {
    throw "PHP Apache module php8apache2_4.dll not found in $PhpSource"
}

$phpRootKeep = @(
    "php.exe", "php-win.exe", "php8ts.dll", "php8apache2_4.dll",
    "glib-2.dll", "gmodule-2.dll", "nghttp2.dll", "nghttp3.dll", "ngtcp2.dll",
    "icudt*.dll", "icuin*.dll", "icuio*.dll", "icuuc*.dll",
    "lib*.dll", "sqlite3.dll", "deplister.exe"
)
foreach ($pattern in $phpRootKeep) {
    Get-ChildItem -Path $PhpSource -Filter $pattern -File -ErrorAction SilentlyContinue | ForEach-Object {
        Copy-Item $_.FullName (Join-Path $PhpTarget $_.Name) -Force
    }
}

$phpExts = @(
    "php_bz2.dll", "php_curl.dll", "php_exif.dll", "php_fileinfo.dll",
    "php_gd.dll", "php_gettext.dll", "php_intl.dll", "php_mbstring.dll",
    "php_mysqli.dll", "php_opcache.dll", "php_openssl.dll", "php_pdo_mysql.dll",
    "php_pdo_sqlite.dll", "php_soap.dll", "php_sockets.dll", "php_sodium.dll",
    "php_sqlite3.dll", "php_xsl.dll", "php_zip.dll"
)
foreach ($ext in $phpExts) {
    $src = Join-Path $PhpSource "ext\$ext"
    if (Test-Path $src) {
        Copy-Item $src (Join-Path $PhpTarget "ext\$ext") -Force
    } else {
        Write-Warning "Optional PHP extension missing: $ext"
    }
}

$sslTargetDir = Join-Path $PhpTarget "extras\ssl"
New-Item -ItemType Directory -Force -Path $sslTargetDir | Out-Null
$sslDir = Join-Path $PhpSource "extras\ssl"
if (Test-Path $sslDir) {
    Copy-Item "$sslDir\*" $sslTargetDir -Recurse -Force
}
$caTarget = Join-Path $sslTargetDir "cacert.pem"
if (-not (Test-Path $caTarget)) {
    if (Test-Path "C:\laragon\etc\ssl\cacert.pem") {
        Copy-Item "C:\laragon\etc\ssl\cacert.pem" $caTarget -Force
    } else {
        Write-Host "Downloading Mozilla CA bundle (cacert.pem)..."
        & curl.exe -L --fail --retry 3 -o $caTarget "https://curl.se/ca/cacert.pem"
        if ($LASTEXITCODE -ne 0) { throw "Failed to download cacert.pem" }
    }
}
Copy-VcRuntimeDlls $PhpTarget
$phpSizeMB = [math]::Round(((Get-ChildItem $PhpTarget -Recurse -File | Measure-Object Length -Sum).Sum / 1MB), 1)
Write-Host "PHP runtime ready: $phpSizeMB MB"

Write-Host "=== [2/3] Preparing Apache 2.4 Minimal ==="
$ApacheTarget = Join-Path $RuntimeDir "apache"
if (Test-Path $ApacheTarget) { Remove-Item $ApacheTarget -Recurse -Force }
New-Item -ItemType Directory -Force -Path (Join-Path $ApacheTarget "bin") | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $ApacheTarget "modules") | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $ApacheTarget "conf") | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $ApacheTarget "logs") | Out-Null

if (-not (Test-Path (Join-Path $ApacheSource "bin\httpd.exe"))) {
    throw "Apache httpd.exe not found in $ApacheSource"
}

$apacheKeepDlls = @(
    "apr_crypto_openssl-1.dll", "jansson.dll", "libapr-1.dll",
    "libapriconv-1.dll", "libaprutil-1.dll", "libcrypto-1_1-x64.dll",
    "libcrypto-3-x64.dll", "libcurl.dll", "libhttpd.dll",
    "libssl-1_1-x64.dll", "libssl-3-x64.dll", "libxml2.dll",
    "nghttp2.dll", "pcre.dll", "pcre2-8.dll", "zlib1.dll"
)
foreach ($dll in $apacheKeepDlls) {
    $src = Join-Path $ApacheSource "bin\$dll"
    if (Test-Path $src) {
        Copy-Item $src (Join-Path $ApacheTarget "bin\$dll") -Force
    }
}
Copy-Item (Join-Path $ApacheSource "bin\httpd.exe") (Join-Path $ApacheTarget "bin\httpd.exe") -Force
Copy-VcRuntimeDlls (Join-Path $ApacheTarget "bin")

$apacheModules = @(
    "mod_access_compat.so", "mod_alias.so", "mod_authn_core.so",
    "mod_authz_core.so", "mod_authz_host.so", "mod_dir.so",
    "mod_env.so", "mod_headers.so", "mod_log_config.so",
    "mod_mime.so", "mod_rewrite.so", "mod_setenvif.so"
)
foreach ($mod in $apacheModules) {
    $src = Join-Path $ApacheSource "modules\$mod"
    if (Test-Path $src) {
        Copy-Item $src (Join-Path $ApacheTarget "modules\$mod") -Force
    } else {
        throw "Required Apache module missing: $mod"
    }
}

$mimeTypes = Join-Path $ApacheSource "conf\mime.types"
if (Test-Path $mimeTypes) {
    Copy-Item $mimeTypes (Join-Path $ApacheTarget "conf\mime.types") -Force
} else {
    throw "Apache conf\mime.types missing"
}
$apacheSizeMB = [math]::Round(((Get-ChildItem $ApacheTarget -Recurse -File | Measure-Object Length -Sum).Sum / 1MB), 1)
Write-Host "Apache runtime ready: $apacheSizeMB MB"

Write-Host "=== [3/3] Preparing MariaDB 10.11 Portable ==="
$MariaTarget = Join-Path $RuntimeDir "mariadb"
$MariaZip    = Join-Path $TmpDir "$MariaDbVer.zip"
$MariaExtDir = Join-Path $TmpDir "$MariaDbVer-extract"

if (-not (Test-Path $MariaZip) -or (Get-Item $MariaZip).Length -lt 50MB) {
    Write-Host "Downloading $MariaDbUrl ..."
    if (Test-Path $MariaZip) { Remove-Item $MariaZip -Force }
    & curl.exe -L --fail --retry 3 --retry-delay 3 -o $MariaZip $MariaDbUrl
    if ($LASTEXITCODE -ne 0) {
        throw "Failed to download MariaDB ZIP from $MariaDbUrl"
    }
} else {
    Write-Host "Using cached archive: $MariaZip"
}

if (Test-Path $MariaExtDir) { Remove-Item $MariaExtDir -Recurse -Force }
Write-Host "Extracting MariaDB archive..."
Expand-Archive -Path $MariaZip -DestinationPath $MariaExtDir -Force

$ExtractedRoot = Join-Path $MariaExtDir $MariaDbVer
if (-not (Test-Path $ExtractedRoot)) {
    $sub = Get-ChildItem $MariaExtDir -Directory | Select-Object -First 1
    if ($sub) { $ExtractedRoot = $sub.FullName }
}

if (Test-Path $MariaTarget) { Remove-Item $MariaTarget -Recurse -Force }
New-Item -ItemType Directory -Force -Path (Join-Path $MariaTarget "bin") | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $MariaTarget "share\english") | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $MariaTarget "share\charsets") | Out-Null

$mariaBins = @(
    "mariadbd.exe", "mysqld.exe",
    "mariadb.exe", "mysql.exe",
    "mariadb-admin.exe", "mysqladmin.exe",
    "mariadb-dump.exe", "mysqldump.exe",
    "mariadb-install-db.exe", "mysql_install_db.exe"
)
foreach ($bin in $mariaBins) {
    $src = Join-Path $ExtractedRoot "bin\$bin"
    if (Test-Path $src) {
        Copy-Item $src (Join-Path $MariaTarget "bin\$bin") -Force
    }
}

Get-ChildItem -Path (Join-Path $ExtractedRoot "bin") -Filter "*.dll" -File | ForEach-Object {
    Copy-Item $_.FullName (Join-Path $MariaTarget "bin\$($_.Name)") -Force
}
Copy-VcRuntimeDlls (Join-Path $MariaTarget "bin")

$englishMsg = Join-Path $ExtractedRoot "share\english\errmsg.sys"
if (Test-Path $englishMsg) {
    Copy-Item $englishMsg (Join-Path $MariaTarget "share\english\errmsg.sys") -Force
} else {
    throw "MariaDB share\english\errmsg.sys missing"
}

$charsetsDir = Join-Path $ExtractedRoot "share\charsets"
if (Test-Path $charsetsDir) {
    Copy-Item "$charsetsDir\*" (Join-Path $MariaTarget "share\charsets") -Recurse -Force
}

Remove-Item $MariaExtDir -Recurse -Force -ErrorAction SilentlyContinue

$mariaSizeMB = [math]::Round(((Get-ChildItem $MariaTarget -Recurse -File | Measure-Object Length -Sum).Sum / 1MB), 1)
Write-Host "MariaDB runtime ready: $mariaSizeMB MB"

$totalMB = [math]::Round(($phpSizeMB + $apacheSizeMB + $mariaSizeMB), 1)
Write-Host "=== ALL RUNTIMES READY (Total: $totalMB MB) ==="
