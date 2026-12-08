#!/usr/bin/env python3
"""Verify favorite locking on disposable MySQL; never uses Compose/demo volumes."""
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import time

BACKEND = Path(__file__).resolve().parents[1]
if (BACKEND / 'bootstrap/cache/config.php').exists():
    raise SystemExit('Refusing cached application configuration')


def run(args, **kwargs):
    return subprocess.run(args, check=True, **kwargs)


def envfile(values):
    file = tempfile.NamedTemporaryFile(mode='w', prefix='uts-t8-concurrency-', delete=False)
    os.chmod(file.name, 0o600)
    with file:
        file.write(''.join(f'{key}={value}\n' for key, value in values.items()))
    return file.name


name = 'uts-t8-concurrency-' + secrets.token_hex(4)
password = secrets.token_hex(24)
server = envfile(dict(MYSQL_ROOT_PASSWORD=secrets.token_hex(24), MYSQL_DATABASE='uts_t8_concurrency_test',
                      MYSQL_USER='favorites_test', MYSQL_PASSWORD=password))
client = envfile(dict(APP_ENV='testing', APP_DEBUG='false', DB_CONNECTION='mysql', DB_HOST='127.0.0.1',
                      DB_PORT='3306', DB_DATABASE='uts_t8_concurrency_test', DB_USERNAME='favorites_test',
                      DB_PASSWORD=password, DB_URL='', CACHE_STORE='array', SESSION_DRIVER='array', LOG_CHANNEL='null'))
created = False
try:
    print('Isolated MySQL: tmpfs, network none, no demo volumes, no published ports', flush=True)
    run(['docker', 'run', '--rm', '-d', '--pull=never', '--name', name, '--network', 'none',
         '--tmpfs', '/var/lib/mysql:rw,noexec,nosuid,size=512m', '--env-file', server,
         'mysql:8.0', '--innodb-buffer-pool-size=64M'], stdout=subprocess.DEVNULL)
    created = True
    deadline = time.monotonic() + 100
    while True:
        ready = subprocess.run(['docker', 'exec', name, 'sh', '-c',
                                'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=TCP -h127.0.0.1 -u"$MYSQL_USER" "$MYSQL_DATABASE" -Nse "SELECT 1"'],
                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        if ready.returncode == 0:
            break
        if time.monotonic() > deadline:
            raise RuntimeError('Isolated MySQL readiness timed out')
        time.sleep(2)
    run(['docker', 'run', '--rm', '--pull=never', '--entrypoint', 'php', '--network', 'container:' + name,
         '--env-file', client, '--mount', f'type=bind,source={BACKEND},target=/app,readonly',
         'uts-pl-24-544597-sv-25468-backend', '/app/tests/Support/check_favorite_concurrency.php'])
finally:
    if created:
        run(['docker', 'stop', name], stdout=subprocess.DEVNULL)
        print('Removed isolated MySQL and tmpfs test data', flush=True)
    for filename in (server, client):
        os.unlink(filename)
