#!/bin/sh
set -eu

USER_DIR="/var/www/html/user"
DEFAULT_USER_DIR="/usr/src/yourls-user"

mkdir -p "$USER_DIR"

# Seed default user/ files (plugins, pages, languages, config-sample.php) if missing on a fresh bind mount
for item in index.html config-sample.php plugins pages languages; do
    if [ ! -e "$USER_DIR/$item" ] && [ -e "$DEFAULT_USER_DIR/$item" ]; then
        cp -a "$DEFAULT_USER_DIR/$item" "$USER_DIR/$item"
    fi
done

# Ensure Apache worker user can write to /var/www/html/user (for SQLite WAL files and config password hashing)
if ! su -s /bin/sh apache -c "test -w '$USER_DIR'" 2>/dev/null; then
    chown -R apache:apache "$USER_DIR"
fi

# Clean stale Apache PID file on container restart
rm -f /run/apache2/httpd.pid

exec "$@"
