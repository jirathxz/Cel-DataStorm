"""
Modal.com deployment for DATASTORM (PHP 5.6 + Apache + MySQL + phpMyAdmin).

Deploy:
    modal deploy modal_app.py

Serve temporarily (dev):
    modal serve modal_app.py
"""
import os
import subprocess
import time
import modal

APP_NAME = "cel-datastorm-php56"
PMA_VERSION = "4.9.11"  # Last LTS branch supporting PHP 5.6

app = modal.App(APP_NAME)
data_volume = modal.Volume.from_name(f"{APP_NAME}-data", create_if_missing=True)

image = (
    modal.Image.from_registry("php:5.6-apache", add_python="3.11")
    .run_commands(
        # Debian Jessie/Stretch repos were moved to archive.debian.org
        "printf 'deb http://archive.debian.org/debian/ stretch main\\n"
        "deb http://archive.debian.org/debian-security stretch/updates main\\n' > /etc/apt/sources.list "
        "|| true",
        "printf 'Acquire::Check-Valid-Until \"false\";\\nAPT::Get::AllowUnauthenticated \"true\";\\n' "
        "> /etc/apt/apt.conf.d/99archive",
        "apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --force-yes "
        "zlib1g-dev curl ca-certificates mysql-server && rm -rf /var/lib/apt/lists/*",
        "docker-php-ext-install pdo_mysql mysqli mbstring zip",
        "a2enmod rewrite headers",
        # Configure PHP defaults for DATASTORM
        "printf 'date.timezone = Asia/Bangkok\\nupload_max_filesize = 32M\\npost_max_size = 32M\\n"
        "memory_limit = 256M\\nmax_execution_time = 60\\n' > /usr/local/etc/php/conf.d/datastorm.ini",
        # Install phpMyAdmin 4.9.11 (compatible with PHP 5.6)
        f"curl -fsSL https://files.phpmyadmin.net/phpMyAdmin/{PMA_VERSION}/phpMyAdmin-{PMA_VERSION}-all-languages.tar.gz -o /tmp/pma.tar.gz",
        "mkdir -p /var/www/phpmyadmin",
        f"tar -xzf /tmp/pma.tar.gz -C /var/www/phpmyadmin --strip-components=1",
        "rm -f /tmp/pma.tar.gz",
        # Configure phpMyAdmin
        "printf \"<?php\\n"
        "\\$cfg['blowfish_secret'] = 'cel-datastorm-pma-56-secret-key-2026!';\\n"
        "\\$i = 1;\\n"
        "\\$cfg['Servers'][\\$i]['auth_type'] = 'cookie';\\n"
        "\\$cfg['Servers'][\\$i]['host'] = '127.0.0.1';\\n"
        "\\$cfg['Servers'][\\$i]['port'] = '3306';\\n"
        "\\$cfg['Servers'][\\$i]['AllowNoPassword'] = false;\\n"
        "\\$cfg['TempDir'] = '/tmp/pma_tmp';\\n\" > /var/www/phpmyadmin/config.inc.php",
        "mkdir -p /tmp/pma_tmp && chmod 1777 /tmp/pma_tmp",
        # Configure Apache DocumentRoot + /phpmyadmin alias + DB env vars
        "printf 'ServerName localhost\\n"
        "Alias /phpmyadmin /var/www/phpmyadmin\\n"
        "<Directory /var/www/phpmyadmin>\\n"
        "  Options FollowSymLinks\\n"
        "  AllowOverride All\\n"
        "  Require all granted\\n"
        "</Directory>\\n"
        "SetEnv DB_HOST 127.0.0.1\\n"
        "SetEnv DB_PORT 3306\\n"
        "SetEnv DB_USER datastorm\\n"
        "SetEnv DB_PASS datastorm\\n"
        "SetEnv DB_NAME datastorm\\n' > /etc/apache2/conf-enabled/datastorm.conf",
    )
    .add_local_dir("php56", remote_path="/opt/datastorm-php56", copy=True)
    .run_commands(
        "rm -rf /var/www/html/* && cp -a /opt/datastorm-php56/. /var/www/html/ && chown -R www-data:www-data /var/www/html && "
        "err=0; for f in $(find /var/www/html -name '*.php'); do php -l \"$f\" >/dev/null || { php -l \"$f\"; err=1; }; done; exit $err"
    )
)


def _init_services() -> None:
    os.makedirs("/data/mysql", exist_ok=True)
    os.makedirs("/data/storage", exist_ok=True)
    os.makedirs("/var/run/mysqld", exist_ok=True)
    subprocess.run(["chown", "-R", "mysql:mysql", "/data/mysql", "/var/run/mysqld"], check=True)
    subprocess.run(["chown", "-R", "www-data:www-data", "/data/storage"], check=True)

    # Link persistent storage directory into /var/www/html/php/storage
    storage_link = "/var/www/html/php/storage"
    if os.path.islink(storage_link):
        os.unlink(storage_link)
    elif os.path.isdir(storage_link):
        subprocess.run(f"cp -an {storage_link}/. /data/storage/ 2>/dev/null || true", shell=True, check=False)
        subprocess.run(["rm", "-rf", storage_link], check=True)
    os.symlink("/data/storage", storage_link)

    # Initialize MySQL datadir on first boot if empty
    if not os.path.exists("/data/mysql/mysql"):
        if os.path.exists("/var/lib/mysql/mysql"):
            subprocess.run("cp -a /var/lib/mysql/. /data/mysql/", shell=True, check=True)
        else:
            subprocess.run(["mysql_install_db", "--user=mysql", "--datadir=/data/mysql"], check=True)
        subprocess.run(["chown", "-R", "mysql:mysql", "/data/mysql"], check=True)

    # Start MySQL daemon bound to 127.0.0.1
    subprocess.Popen(
        [
            "mysqld",
            "--user=mysql",
            "--datadir=/data/mysql",
            "--bind-address=127.0.0.1",
            "--port=3306",
            "--socket=/var/run/mysqld/mysqld.sock",
        ],
        stdout=open("/tmp/mysqld.log", "ab"),
        stderr=subprocess.STDOUT,
    )

    for _ in range(40):
        res = subprocess.run(["mysqladmin", "ping", "--silent"], check=False)
        if res.returncode == 0:
            break
        time.sleep(0.5)
    else:
        raise RuntimeError("MySQL failed to start within 20s")

    # Ensure database and user exist (safe to run on every container boot)
    sql = """
    CREATE DATABASE IF NOT EXISTS `datastorm` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    GRANT ALL PRIVILEGES ON `datastorm`.* TO 'datastorm'@'127.0.0.1' IDENTIFIED BY 'datastorm';
    GRANT ALL PRIVILEGES ON `datastorm`.* TO 'datastorm'@'localhost' IDENTIFIED BY 'datastorm';
    FLUSH PRIVILEGES;
    """
    subprocess.run(["mysql", "-u", "root", "-e", sql], check=False)


@app.function(
    image=image,
    volumes={"/data": data_volume},
    max_containers=1,  # Single writer for embedded MySQL + Volume
    scaledown_window=300,
)
@modal.concurrent(max_inputs=100)
@modal.web_server(80, startup_timeout=120)
def web():
    _init_services()
    subprocess.Popen(["apache2-foreground"])
