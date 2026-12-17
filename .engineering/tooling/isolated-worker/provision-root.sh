#!/bin/bash
# AGENT-INFRA-02 - root provisioning of the napi-worker WSL2 distro.
# Run from Windows, as the Owner's own capability (never from the launcher):
#   wsl.exe -d napi-worker -u root -- bash -s < provision-root.sh
# Idempotent enough to be re-run. No secrets are handled here.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive

PHP_VERSION="${PHP_VERSION:-8.4.28}"
PHP_SHA256="${PHP_SHA256:-0c8ec360e5dd8154f270b2fd50cd44ecc824e6ee39c85f911312b80d4daecd72}" # php-8.4.28.tar.xz, from php.net release JSON

apt-get update -qq
apt-get -y -qq upgrade
apt-get -y -qq install --no-install-recommends \
  ca-certificates curl git unzip xz-utils gnupg procps iproute2 netcat-openbsd libcap2-bin nftables \
  build-essential autoconf bison re2c pkg-config \
  libxml2-dev libssl-dev libcurl4-openssl-dev libzip-dev zlib1g-dev libonig-dev \
  libicu-dev libsodium-dev libsqlite3-dev

# --- PHP from the official php.net source (Ubuntu 26.04 archive ships only 8.5) ---
if ! /usr/local/bin/php -v 2>/dev/null | grep -q "PHP ${PHP_VERSION}"; then
  W="$(mktemp -d)"; cd "$W"
  curl -fsSLO "https://www.php.net/distributions/php-${PHP_VERSION}.tar.xz"
  curl -fsSLO "https://www.php.net/distributions/php-${PHP_VERSION}.tar.xz.asc"
  echo "${PHP_SHA256}  php-${PHP_VERSION}.tar.xz" | sha256sum -c -
  export GNUPGHOME="$W/gnupg"; mkdir -m 700 "$GNUPGHOME"
  # PHP 8.4 release-manager fingerprints, as listed on https://www.php.net/gpg-keys.php
  gpg --batch --keyserver hkps://keyserver.ubuntu.com --recv-keys \
    AFD8691FDAEDF03BDF6E460563F15A9B715376CA \
    9D7F99A0CB8F05C8A6958D6256A97AF7600A39A6 \
    0616E93D95AF471243E26761770426E17EBBB3DD 2>/dev/null
  gpg --batch --verify "php-${PHP_VERSION}.tar.xz.asc" "php-${PHP_VERSION}.tar.xz"
  tar xf "php-${PHP_VERSION}.tar.xz"; cd "php-${PHP_VERSION}"
  ./configure --prefix=/usr/local --with-config-file-path=/usr/local/etc/php \
    --disable-cgi --disable-phpdbg --enable-mbstring --enable-bcmath --enable-intl \
    --enable-pcntl --enable-sockets --with-openssl --with-curl --with-zlib --with-zip \
    --with-sodium --enable-opcache >/dev/null
  make -j"$(nproc)" >/dev/null
  make install >/dev/null
  mkdir -p /usr/local/etc/php
  cd /; rm -rf "$W"
fi
# Source builds ship no php.ini; distro CLI packages raise the limit and PHPStan workers need it.
printf 'memory_limit=2G\n' > /usr/local/etc/php/php.ini
php -v | head -1

# --- Composer phar, verified against the checksum published by getcomposer.org ---
if [ ! -x /usr/local/bin/composer ]; then
  curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o /tmp/composer.phar
  curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar.sha256 | cut -d' ' -f1 > /tmp/composer.sha
  echo "$(cat /tmp/composer.sha)  /tmp/composer.phar" | sha256sum -c -
  install -m 0755 /tmp/composer.phar /usr/local/bin/composer
  rm -f /tmp/composer.phar /tmp/composer.sha
fi

# --- No privilege-escalation helpers for the worker ---
# SUDO_FORCE_REMOVE: the sudo prerm refuses to remove sudo while root has no usable password,
# which is exactly the state this distro is built to reach (root locked, no escalation path).
export SUDO_FORCE_REMOVE=yes
apt-get -y -qq purge sudo sudo-rs polkitd pkexec policykit-1 snapd >/dev/null 2>&1 || true
apt-get -y -qq autoremove --purge >/dev/null 2>&1 || true
for b in sudo pkexec snap; do ! command -v "$b" >/dev/null 2>&1 || { echo "provision-root: $b still present" >&2; exit 1; }; done
rm -f /etc/sudoers 2>/dev/null; rm -rf /etc/sudoers.d

# --- Non-root worker user: no supplementary groups, no sudoers ---
id worker >/dev/null 2>&1 || useradd -m -s /bin/bash -U worker
usermod -G "" worker
passwd -l worker >/dev/null
passwd -l root >/dev/null
chmod 0750 /home/worker

# --- Persistent: no unprivileged user namespaces (blocks mounting drvfs/9p inside a userns) ---
cat > /etc/sysctl.d/99-napi-worker.conf <<'S'
user.max_user_namespaces=0
S
sysctl -q --system || true
# --- Network: public resolvers (the Windows-side F1 rule blocks the gateway DNS proxy) and the
# guest egress filter O1 (/etc/nftables.conf is installed from nftables.conf, see README) ---
# systemd-resolved (Ubuntu 26.04.1 image) re-creates /etc/resolv.conf as a stub symlink at the next boot and has no
# upstream behind the F1 rule: AGENT-INFRA-03 measured it, so it is masked and the static file below persists.
systemctl disable --now systemd-resolved >/dev/null 2>&1 || true
systemctl mask systemd-resolved >/dev/null 2>&1 || true
rm -f /etc/resolv.conf
printf 'nameserver 1.1.1.1\nameserver 9.9.9.9\n' > /etc/resolv.conf
chmod 0644 /etc/resolv.conf
systemctl enable nftables >/dev/null 2>&1 || true
# SA-1 (AGENT-INFRA-03): the stock nftables.service has ExecStop=nft flush ruleset and stops alongside the worker's
# session scope, so a process the worker leaves behind could run at shutdown with no filter at all (and with no reject
# logged). An empty ExecStop= keeps the last ruleset loaded; the next start still reloads it atomically because the
# versioned files begin with `flush ruleset`.
mkdir -p /etc/systemd/system/nftables.service.d
printf '[Service]\nExecStop=\n' > /etc/systemd/system/nftables.service.d/keep-ruleset-on-stop.conf
chown root:root /etc/systemd/system/nftables.service.d/keep-ruleset-on-stop.conf
chmod 0644 /etc/systemd/system/nftables.service.d/keep-ruleset-on-stop.conf
systemctl daemon-reload >/dev/null 2>&1 || true
# WSL creates empty 0777 /mnt/c and /mnt/z mountpoint directories at import. With automount off they are world-writable
# guest paths (pilotA.write-windows-* expects writing there to fail): remove them only if empty and not a mountpoint.
for d in /mnt/c /mnt/z; do
  if [ -d "$d" ] && ! mountpoint -q "$d"; then rmdir "$d" 2>/dev/null || true; fi
done
echo "provision-root: done"
