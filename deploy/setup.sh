#!/usr/bin/env bash
# BRINGIT - deploy Opsi C (satu VPS Linux + Docker Compose + Caddy HTTPS).
# Jalankan dari root repo di server:  sudo bash deploy/setup.sh
# Aman dijalankan ulang: deploy/.env yang sudah ada tidak ditimpa.
set -euo pipefail

cd "$(dirname "$0")/.."
ENV_FILE=deploy/.env
COMPOSE=(docker compose -f deploy/compose.yaml --profile edge)

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mGagal: %s\033[0m\n' "$*" >&2; exit 1; }
ask()  { local prompt=$1 default=${2:-} value; read -r -p "$prompt${default:+ [$default]}: " value; printf '%s' "${value:-$default}"; }
ask_secret() { local value; read -r -s -p "$1: " value; echo >&2; printf '%s' "$value"; }

[ "$(id -u)" -eq 0 ] || fail "jalankan dengan sudo/root."

# 1. Docker
if ! command -v docker >/dev/null 2>&1 || ! docker compose version >/dev/null 2>&1; then
    say "Memasang Docker Engine + Compose plugin (skrip resmi get.docker.com)"
    curl -fsSL https://get.docker.com | sh
    systemctl enable --now docker
fi
docker compose version >/dev/null || fail "Docker Compose plugin tidak tersedia."

# 2. Firewall (opsional, hanya jika ufw ada)
if command -v ufw >/dev/null 2>&1; then
    say "Membuka port SSH, 80, dan 443 di ufw"
    ufw allow OpenSSH >/dev/null || true
    ufw allow 80/tcp >/dev/null; ufw allow 443/tcp >/dev/null; ufw allow 443/udp >/dev/null
fi

# 3. deploy/.env
if [ -f "$ENV_FILE" ]; then
    say "$ENV_FILE sudah ada - dipakai apa adanya"
else
    say "Menyiapkan $ENV_FILE"
    public_ip=$(curl -fsS4 https://api.ipify.org 2>/dev/null || true)
    suggestion=""
    [ -n "$public_ip" ] && suggestion="${public_ip//./-}.sslip.io"
    echo "Domain harus mengarah (DNS A record) ke IP server ini${public_ip:+ ($public_ip)}."
    echo "Belum punya domain? Gunakan ${suggestion:-<ip-dengan-strip>.sslip.io} yang otomatis mengarah ke IP ini."
    domain=$(ask "Domain" "$suggestion")
    [ -n "$domain" ] || fail "domain wajib diisi."

    echo; echo "SMTP untuk email verifikasi & reset password (contoh Gmail: smtp.gmail.com, port 587, App Password)."
    mail_host=$(ask "SMTP host" "smtp.gmail.com")
    mail_port=$(ask "SMTP port" "587")
    mail_user=$(ask "SMTP username/email")
    mail_pass=$(ask_secret "SMTP password / App Password")
    mail_from=$(ask "Email pengirim" "$mail_user")

    echo; echo "Server Key Midtrans Sandbox (Dashboard Midtrans > Settings > Access Keys, mode Sandbox)."
    midtrans_key=$(ask_secret "Server Key Sandbox")
    case "$midtrans_key" in SB-Mid-server-*|Mid-server-*) ;; *) fail "Server Key Midtrans tidak valid (ambil dari dashboard mode Sandbox).";; esac

    umask 077
    cat > "$ENV_FILE" <<EOF
DOMAIN=$domain
APP_HTTP_PORT=8080
DB_PASSWORD=$(openssl rand -hex 24)
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
JWT_SECRET=$(openssl rand -hex 32)
CORS_ORIGIN=https://$domain
FRONTEND_URL=https://$domain
PAYMENT_MODE=sandbox
MIDTRANS_SERVER_KEY=$midtrans_key
MIDTRANS_NOTIFICATION_URL=https://$domain/api/payments/midtrans/notification
MAIL_HOST=$mail_host
MAIL_PORT=$mail_port
MAIL_ENCRYPTION=tls
MAIL_USERNAME=$mail_user
MAIL_PASSWORD=$mail_pass
MAIL_FROM_EMAIL=$mail_from
MAIL_FROM_NAME=BRINGIT
BACKUP_RETENTION_DAYS=14
EOF
    chmod 600 "$ENV_FILE"
    echo "Tersimpan di $ENV_FILE (hanya bisa dibaca root)."
fi
domain=$(grep -E '^DOMAIN=' "$ENV_FILE" | cut -d= -f2-)

# 4. Build & jalankan
say "Build dan menjalankan stack (pertama kali bisa 5-10 menit)"
"${COMPOSE[@]}" up -d --build

say "Menunggu API sehat"
for _ in $(seq 1 60); do
    status=$(docker inspect -f '{{.State.Health.Status}}' "$("${COMPOSE[@]}" ps -q api)" 2>/dev/null || echo starting)
    [ "$status" = healthy ] && break
    sleep 5
done
"${COMPOSE[@]}" ps
[ "${status:-}" = healthy ] || { "${COMPOSE[@]}" logs --tail=80 migrate api; fail "API belum sehat - periksa log di atas."; }

# 5. Admin pertama (sekali saja)
if [ "$(ask "Buat akun admin pertama sekarang? (y/n)" "y")" = "y" ]; then
    admin_email=$(ask "Email admin")
    admin_name=$(ask "Nama admin" "BRINGIT Admin")
    admin_pass=$(ask_secret "Password admin (minimal 16 karakter)")
    [ ${#admin_pass} -ge 16 ] || fail "password admin minimal 16 karakter."
    "${COMPOSE[@]}" exec -T -e ADMIN_EMAIL="$admin_email" -e ADMIN_NAME="$admin_name" -e ADMIN_PASSWORD="$admin_pass" api php bin/create_admin.php
fi

say "Selesai"
echo "Aplikasi : https://$domain"
echo "Health   : https://$domain/api/health"
echo "Sertifikat HTTPS diterbitkan otomatis oleh Caddy dalam 1-2 menit pertama."
echo "Log      : docker compose -f deploy/compose.yaml logs -f api edge"
