ServerRoot "{{APACHE_DIR}}"
PidFile "{{LOGS_DIR}}/httpd.pid"

Listen {{LISTEN_HOST}}:{{HTTP_PORT}}
ServerName 127.0.0.1:{{HTTP_PORT}}
ServerTokens Prod
ServerSignature Off

Timeout 120
KeepAlive On
MaxKeepAliveRequests 100
KeepAliveTimeout 5
ThreadsPerChild 32
MaxConnectionsPerChild 0

LoadModule access_compat_module modules/mod_access_compat.so
LoadModule alias_module modules/mod_alias.so
LoadModule authn_core_module modules/mod_authn_core.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule env_module modules/mod_env.so
LoadModule headers_module modules/mod_headers.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule setenvif_module modules/mod_setenvif.so

# PHP 8.3 Thread-Safe Module
LoadFile "{{PHP_DIR}}/php8ts.dll"
LoadFile "{{PHP_DIR}}/libcrypto-3-x64.dll"
LoadFile "{{PHP_DIR}}/libssl-3-x64.dll"
LoadFile "{{PHP_DIR}}/libssh2.dll"
LoadFile "{{PHP_DIR}}/nghttp2.dll"
LoadModule php_module "{{PHP_DIR}}/php8apache2_4.dll"
PHPIniDir "{{RUNTIME_CONF_DIR}}"

<IfModule dir_module>
    DirectoryIndex index.php index.html
</IfModule>

<IfModule mime_module>
    TypesConfig "{{APACHE_DIR}}/conf/mime.types"
    AddType application/x-httpd-php .php
    AddType application/x-compress .Z
    AddType application/x-gzip .gz .tgz
</IfModule>

# Pass desktop environment directly into PHP
SetEnv SLIMS_DESKTOP "1"
SetEnv SLIMS_LAN_MODE "{{LAN_MODE}}"
SetEnv SLIMS_LAN_ALLOW_ADMIN "{{LAN_ALLOW_ADMIN}}"
SetEnv SLIMS_DATA_DIR "{{DATA_DIR}}"
SetEnv SLIMS_DB_HOST "127.0.0.1"
SetEnv SLIMS_DB_PORT "{{DB_PORT}}"
SetEnv SLIMS_DB_NAME "slims"
SetEnv SLIMS_DB_USER "root"
SetEnv SLIMS_DB_PASS ""

ErrorLog "{{LOGS_DIR}}/apache-error.log"
LogLevel warn

<IfModule log_config_module>
    LogFormat "%h %l %u %t \"%r\" %>s %b" common
    CustomLog "{{LOGS_DIR}}/apache-access.log" common
</IfModule>

# Block direct access to root by default
<Directory />
    AllowOverride none
    Require all denied
</Directory>

# Serve mutable user storage folders BEFORE DocumentRoot
Alias "/images" "{{DATA_DIR}}/storage/images"
<Directory "{{DATA_DIR}}/storage/images">
    Options -Indexes +FollowSymLinks
    AllowOverride None
    {{ACCESS_POLICY}}
</Directory>

Alias "/files" "{{DATA_DIR}}/storage/files"
<Directory "{{DATA_DIR}}/storage/files">
    Options -Indexes +FollowSymLinks
    AllowOverride None
    {{ACCESS_POLICY}}
</Directory>

Alias "/repository" "{{DATA_DIR}}/storage/repository"
<Directory "{{DATA_DIR}}/storage/repository">
    Options -Indexes +FollowSymLinks
    AllowOverride None
    {{ACCESS_POLICY}}
</Directory>

# SLiMS application DocumentRoot (read-only in Program Files)
DocumentRoot "{{SLIMS_DIR}}"
<Directory "{{SLIMS_DIR}}">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    DirectoryIndex index.php index.html
    {{ACCESS_POLICY}}
</Directory>

# Explicit access policy for /admin when WiFi/LAN sharing is active
<Directory "{{SLIMS_DIR}}/admin">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    DirectoryIndex index.php index.html
    {{ADMIN_ACCESS_POLICY}}
</Directory>

# Disable direct web access to installer and upgrade directories in desktop mode
<Directory "{{SLIMS_DIR}}/install">
    Require all denied
</Directory>
<Directory "{{SLIMS_DIR}}/upgrade">
    Require all denied
</Directory>

<Files ".ht*">
    Require all denied
</Files>
