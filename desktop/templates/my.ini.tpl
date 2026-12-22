[mysqld]
basedir="{{MARIADB_DIR}}"
datadir="{{DB_DATA_DIR}}"
tmpdir="{{TEMP_DIR}}"
bind-address=127.0.0.1
port={{DB_PORT}}
socket=""
skip-name-resolve
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
default-storage-engine=MyISAM
sql_mode="NO_ENGINE_SUBSTITUTION"

# Low-memory desktop profile
innodb_buffer_pool_size=32M
innodb_log_file_size=16M
innodb_flush_log_at_trx_commit=2
key_buffer_size=16M
sort_buffer_size=2M
read_buffer_size=1M
max_allowed_packet=64M
max_connections=30
table_open_cache=128
performance_schema=OFF
local_infile=0

log-error="{{LOGS_DIR}}/mariadb-error.log"
pid-file="{{LOGS_DIR}}/mariadb.pid"

[client]
port={{DB_PORT}}
host=127.0.0.1
default-character-set=utf8mb4
