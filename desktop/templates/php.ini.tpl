[PHP]
engine = On
short_open_tag = Off
precision = 14
output_buffering = 4096
zlib.output_compression = Off
implicit_flush = Off
zend.enable_gc = On

max_execution_time = 120
max_input_time = 120
memory_limit = 512M

error_reporting = E_ALL & ~E_DEPRECATED & ~E_STRICT
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = "{{LOGS_DIR}}/php-error.log"

default_charset = "UTF-8"
variables_order = "GPCS"
request_order = "GP"
register_argc_argv = Off

post_max_size = 64M
file_uploads = On
upload_tmp_dir = "{{TEMP_DIR}}"
upload_max_filesize = 64M
max_file_uploads = 20

sys_temp_dir = "{{TEMP_DIR}}"
allow_url_fopen = On
allow_url_include = Off
default_socket_timeout = 60

extension_dir = "{{PHP_DIR}}/ext"
enable_dl = Off

extension=bz2
extension=curl
extension=exif
extension=fileinfo
extension=gd
extension=gettext
extension=intl
extension=mbstring
extension=mysqli
extension=openssl
extension=pdo_mysql
extension=pdo_sqlite
extension=soap
extension=sockets
extension=sodium
extension=sqlite3
extension=xsl
extension=zip

zend_extension=opcache

[Date]
date.timezone = Asia/Jakarta

[Session]
session.save_handler = files
session.save_path = "{{SESSIONS_DIR}}"
session.use_strict_mode = 0
session.use_cookies = 1
session.use_only_cookies = 1
session.name = PHPSESSID
session.auto_start = 0
session.cookie_lifetime = 0
session.cookie_path = /
session.cookie_httponly = 1
session.gc_probability = 1
session.gc_divisor = 1000
session.gc_maxlifetime = 7200

[mysqli]
mysqli.default_port = {{DB_PORT}}
mysqli.default_host = 127.0.0.1
mysqli.reconnect = Off

[opcache]
opcache.enable=1
opcache.memory_consumption=64
opcache.interned_strings_buffer=8
opcache.max_accelerated_files=4000
opcache.revalidate_freq=60
opcache.fast_shutdown=1
opcache.file_cache="{{TEMP_DIR}}/opcache"
opcache.file_cache_fallback=1

[curl]
{{CURL_CAINFO}}

[openssl]
{{OPENSSL_CAFILE}}
