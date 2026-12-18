#!/usr/bin/env bash
# =====================================================================
# Sistem Kehadiran Siswa - instalasi otomatis (Ubuntu Server 24.04 LTS)
#
# Pemakaian (dari folder hasil clone):
#   sudo bash deploy/install.sh               # tanya-jawab
#   sudo bash deploy/install.sh --bantuan     # daftar opsi
#   sudo bash deploy/install.sh --https-saja  # aktifkan HTTPS belakangan
#
# Langkah yang dijalankan sama dengan README bagian 3 (instalasi manual).
# Aman dijalankan ulang: database yang sudah berisi tabel dan file .env
# yang sudah ada tidak pernah ditimpa.
# =====================================================================

set -Eeuo pipefail

LOG=/var/log/kehadiran-install.log
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# ---------------------------------------------------------------------
# Nilai bawaan (bisa diganti lewat opsi)
# ---------------------------------------------------------------------
DOMAIN=""
EMAIL=""
DIR="/var/www/kehadiran"
# Dijalankan dari folder yang sudah terpasang (ada .env): folder itulah instalasinya.
[[ -f "$SRC/.env" ]] && DIR="$SRC"
WEB="nginx"
DBENGINE="mysql"
DB_NAMA="kehadiran"
DB_USER="kehadiran"
HTTPS="tidak"
DEMO="tidak"
UFW="tidak"
ADMIN_USER="admin"
ADMIN_PASS="${KEHADIRAN_ADMIN_PASSWORD:-}"
TANPA_TANYA=0
HTTPS_SAJA=0
DIBERI=" "   # opsi yang diisi lewat baris perintah (tidak ditanyakan lagi)

bantuan() {
    cat <<'TXT'
Instalasi otomatis Sistem Kehadiran Siswa (Ubuntu Server 24.04 LTS).

  sudo bash deploy/install.sh [opsi]

Opsi (semua opsional; yang tidak diisi akan ditanyakan):
  --domain=NAMA          Domain aplikasi, mis. absensi.sekolah.sch.id
  --email=ALAMAT         Email untuk Let's Encrypt (pemberitahuan kedaluwarsa)
  --dir=FOLDER           Folder instalasi (bawaan /var/www/kehadiran)
  --web=nginx|apache     Web server (bawaan nginx)
  --db=mysql|mariadb     Server database bila belum terpasang (bawaan mysql)
  --db-nama=NAMA         Nama database (bawaan kehadiran)
  --db-user=NAMA         User database aplikasi (bawaan kehadiran)
  --https=ya|tidak       Buat sertifikat Let's Encrypt sekarang (bawaan tidak)
  --demo=ya|tidak        Muat data demo seed.sql (bawaan tidak; JANGAN untuk produksi)
  --ufw=ya|tidak         Aktifkan firewall ufw (bawaan tidak)
  --admin=USERNAME       Username Admin pertama (bawaan admin)
  --tanpa-tanya          Jangan bertanya; pakai opsi dan nilai bawaan.
                         Password Admin diambil dari variabel lingkungan
                         KEHADIRAN_ADMIN_PASSWORD.
  --https-saja           Hanya aktifkan HTTPS pada instalasi yang sudah ada
  --bantuan              Tampilkan bantuan ini

Contoh tanpa tanya:
  sudo KEHADIRAN_ADMIN_PASSWORD='RahasiaSekolah#1' bash deploy/install.sh \
       --domain=absensi.sekolah.sch.id --email=it@sekolah.sch.id --https=ya --tanpa-tanya

Catatan log: /var/log/kehadiran-install.log
TXT
}

for arg in "$@"; do
    case "$arg" in
        --domain=*)   DOMAIN="${arg#*=}";   DIBERI+="domain " ;;
        --email=*)    EMAIL="${arg#*=}";    DIBERI+="email " ;;
        --dir=*)      DIR="${arg#*=}";      DIBERI+="dir " ;;
        --web=*)      WEB="${arg#*=}";      DIBERI+="web " ;;
        --db=*)       DBENGINE="${arg#*=}"; DIBERI+="db " ;;
        --db-nama=*)  DB_NAMA="${arg#*=}";  DIBERI+="db_nama " ;;
        --db-user=*)  DB_USER="${arg#*=}";  DIBERI+="db_user " ;;
        --https=*)    HTTPS="${arg#*=}";    DIBERI+="https " ;;
        --demo=*)     DEMO="${arg#*=}";     DIBERI+="demo " ;;
        --ufw=*)      UFW="${arg#*=}";      DIBERI+="ufw " ;;
        --admin=*)    ADMIN_USER="${arg#*=}"; DIBERI+="admin " ;;
        --tanpa-tanya) TANPA_TANYA=1 ;;
        --https-saja)  HTTPS_SAJA=1 ;;
        --bantuan|-h|--help) bantuan; exit 0 ;;
        *) echo "Opsi tidak dikenal: $arg (lihat --bantuan)" >&2; exit 2 ;;
    esac
done

# ---------------------------------------------------------------------
# Tampilan & penanganan error
# ---------------------------------------------------------------------
if [[ -t 1 ]]; then
    HIJAU=$'\e[32m'; KUNING=$'\e[33m'; MERAH=$'\e[31m'; TEBAL=$'\e[1m'; BIASA=$'\e[0m'
else
    HIJAU=""; KUNING=""; MERAH=""; TEBAL=""; BIASA=""
fi
LANGKAH="persiapan"

info()  { echo "${HIJAU}==>${BIASA} ${TEBAL}$*${BIASA}"; echo "==> $*" >>"$LOG"; }
catat() { echo "    $*"; echo "    $*" >>"$LOG"; }
awas()  { echo "${KUNING}PERINGATAN:${BIASA} $*"; echo "PERINGATAN: $*" >>"$LOG"; }
tampil_log() { # 15 baris terakhir log, supaya penyebab langsung terlihat
    echo "---- 15 baris terakhir $LOG ----" >&2
    tail -n 15 "$LOG" >&2
    echo "----" >&2
}
mati()  { echo "GAGAL: $*" >>"$LOG"; trap - ERR; tampil_log; echo "${MERAH}GAGAL:${BIASA} $*" >&2; exit 1; }

trap 'echo "GAGAL pada langkah: ${LANGKAH}" >>"$LOG"; tampil_log; echo "${MERAH}GAGAL${BIASA} pada langkah: ${LANGKAH}. Lihat ${LOG}" >&2' ERR

langkah() { LANGKAH="$1"; info "$1"; }

# Menjalankan perintah; keluarannya hanya masuk log.
jalan() {
    echo "+ $*" >>"$LOG"
    "$@" >>"$LOG" 2>&1
}

tanya() { # tanya VAR "Label" ; memakai nilai VAR sekarang sebagai bawaan
    local var="$1" label="$2" kunci="$3" nilai
    if (( TANPA_TANYA )) || [[ "$DIBERI" == *" $kunci "* ]]; then return; fi
    read -r -p "$label [${!var}]: " nilai || nilai=""
    [[ -n "$nilai" ]] && printf -v "$var" '%s' "$nilai"
    return 0
}

tanya_yt() { # tanya_yt VAR "Label" kunci ; nilai "ya"/"tidak"
    local var="$1" label="$2" kunci="$3" nilai bawaan
    if (( TANPA_TANYA )) || [[ "$DIBERI" == *" $kunci "* ]]; then return; fi
    [[ "${!var}" == "ya" ]] && bawaan="Y/t" || bawaan="y/T"
    read -r -p "$label ($bawaan): " nilai || nilai=""
    case "${nilai,,}" in
        y|ya)    printf -v "$var" 'ya' ;;
        t|tidak|n) printf -v "$var" 'tidak' ;;
    esac
    return 0
}

ada_systemd() { [[ -d /run/systemd/system ]]; }

layanan() { # layanan start|restart|reload|enable NAMA ; reload = start bila belum berjalan
    local aksi="$1" nama="$2"
    if ada_systemd; then
        case "$aksi" in
            enable) jalan systemctl enable "$nama" && jalan systemctl start "$nama" ;;
            reload) jalan systemctl reload-or-restart "$nama" ;;
            *)      jalan systemctl "$aksi" "$nama" ;;
        esac
    else
        case "$aksi" in
            enable|start) jalan service "$nama" status || jalan service "$nama" start ;;
            reload)       if jalan service "$nama" status; then jalan service "$nama" reload; else jalan service "$nama" start; fi ;;
            *)            jalan service "$nama" "$aksi" ;;
        esac
    fi
}

layanan_aktif() {
    if ada_systemd; then systemctl is-active --quiet "$1"; else service "$1" status >/dev/null 2>&1; fi
}

# Nginx dan Apache tidak bisa sama-sama memakai port 80/443. Bila web server yang
# TIDAK dipilih masih berjalan dan hanya melayani aplikasi ini (atau situs bawaannya),
# web server itu dihentikan dan dinonaktifkan. Bila ia melayani situs lain, berhenti.
bebaskan_port_web() {
    local lain lain_nama situs_dir lain_situs
    if [[ "$WEB" == "nginx" ]]; then
        lain="apache2"; lain_nama="Apache"; situs_dir=/etc/apache2/sites-enabled
    else
        lain="nginx"; lain_nama="Nginx"; situs_dir=/etc/nginx/sites-enabled
    fi
    command -v "$lain" >/dev/null 2>&1 || [[ -x "/usr/sbin/$lain" ]] || return 0
    layanan_aktif "$lain" || { rm -f "$situs_dir/kehadiran.conf"; return 0; }
    lain_situs="$(find "$situs_dir" -mindepth 1 -maxdepth 1 ! -name kehadiran.conf ! -name default ! -name 000-default.conf -printf '%f ' 2>/dev/null || true)"; lain_situs="${lain_situs% }"
    if [[ -n "$lain_situs" ]]; then
        mati "$lain_nama sedang berjalan dan melayani situs lain ($lain_situs) di port 80/443, sehingga $WEB tidak bisa dipakai. Pakai --web=${lain/apache2/apache} atau pindahkan situs tersebut lebih dulu."
    fi
    awas "$lain_nama sedang berjalan di port 80/443; dihentikan dan dinonaktifkan karena web server yang dipilih adalah $WEB."
    rm -f "$situs_dir/kehadiran.conf"
    layanan stop "$lain" || mati "$lain_nama tidak bisa dihentikan (lihat $LOG)."
    if ada_systemd; then jalan systemctl disable "$lain" || true; fi
}

ganti_env() { # ganti_env KUNCI NILAI  (nilai tanpa karakter khusus sed)
    local kunci="$1" nilai="$2" file="$DIR/.env"
    if grep -q "^${kunci}=" "$file"; then
        sed -i "s|^${kunci}=.*|${kunci}=${nilai}|" "$file"
    else
        printf '%s=%s\n' "$kunci" "$nilai" >>"$file"
    fi
}

baca_env() { # baca_env KUNCI -> nilai tanpa tanda kutip
    local v
    v="$(grep -m1 "^$1=" "$DIR/.env" 2>/dev/null | cut -d= -f2-)" || true
    v="${v%\"}"; v="${v#\"}"
    printf '%s' "$v"
}

sql() { mysql --protocol=socket -uroot -N -B -e "$1"; }

# ---------------------------------------------------------------------
# Pemeriksaan awal
# ---------------------------------------------------------------------
(( EUID == 0 )) || { echo "Jalankan sebagai root: sudo bash deploy/install.sh" >&2; exit 1; }
touch "$LOG" && chmod 600 "$LOG"
echo "===== $(date '+%F %T') install.sh $* =====" >>"$LOG"

if [[ -r /etc/os-release ]]; then . /etc/os-release; fi
if [[ "${ID:-}" != "ubuntu" || "${VERSION_ID:-}" != "24.04" ]]; then
    mati "Skrip ini hanya untuk Ubuntu Server 24.04 LTS (terdeteksi: ${PRETTY_NAME:-tidak diketahui}). Gunakan instalasi manual di README."
fi
[[ -f "$SRC/composer.json" && -f "$SRC/database/schema.sql" ]] || mati "Jalankan skrip dari folder aplikasi (folder hasil clone)."

deteksi_web() { # web server yang melayani $DIR dari pemasangan sebelumnya
    if grep -qs "$DIR/public" /etc/nginx/sites-enabled/kehadiran.conf /etc/nginx/snippets/kehadiran-app.conf \
            && [[ -e /etc/nginx/sites-enabled/kehadiran.conf ]]; then
        WEB="nginx"
    elif grep -qs "$DIR/public" /etc/apache2/sites-enabled/kehadiran.conf; then
        WEB="apache"
    else
        return 1
    fi
}

valid_domain() { [[ "$1" =~ ^([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,63}$ ]]; }

# =====================================================================
# Mode --https-saja: aktifkan HTTPS pada instalasi yang sudah ada
# =====================================================================
pasang_web_https() {
    if [[ "$WEB" == "nginx" ]]; then
        sed -e "s|/var/www/kehadiran|$DIR|g" -e "s|absensi\.sekolah\.sch\.id|$DOMAIN|g" \
            "$DIR/deploy/nginx/kehadiran.conf" >/etc/nginx/sites-available/kehadiran.conf
        [[ -e /proc/net/if_inet6 ]] || sed -i '/listen \[::\]/d' /etc/nginx/sites-available/kehadiran.conf
        jalan nginx -t || mati "Konfigurasi Nginx HTTPS tidak valid (lihat $LOG)."
        layanan reload nginx || mati "Nginx tidak bisa dijalankan (lihat $LOG)."
    else
        jalan a2enmod ssl
        sed -e "s|/var/www/kehadiran|$DIR|g" -e "s|absensi\.sekolah\.sch\.id|$DOMAIN|g" \
            "$DIR/deploy/apache/kehadiran.conf" >/etc/apache2/sites-available/kehadiran.conf
        jalan apache2ctl configtest || mati "Konfigurasi Apache HTTPS tidak valid (lihat $LOG)."
        layanan reload apache2 || mati "Apache tidak bisa dijalankan (lihat $LOG)."
    fi
}

aktifkan_https() { # mengembalikan 0 bila HTTPS aktif
    local hook
    [[ "$WEB" == "nginx" ]] && hook="systemctl reload nginx" || hook="systemctl reload apache2"
    if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
        catat "Sertifikat untuk $DOMAIN sudah ada, tidak dibuat ulang."
    else
        local akun=(--register-unsafely-without-email)
        [[ -n "$EMAIL" ]] && akun=(--email "$EMAIL")
        if ! jalan certbot certonly --webroot -w "$DIR/public" -d "$DOMAIN" "${akun[@]}" \
                --agree-tos --non-interactive --deploy-hook "$hook"; then
            return 1
        fi
    fi
    pasang_web_https
    ganti_env SESSION_SECURE_COOKIE true
    ganti_env APP_URL "https://$DOMAIN"
    return 0
}

if (( HTTPS_SAJA )); then
    [[ -f "$DIR/.env" ]] || mati "Instalasi tidak ditemukan di $DIR (file .env tidak ada). Pakai --dir=FOLDER."
    if [[ -z "$DOMAIN" ]]; then
        DOMAIN="$(baca_env APP_URL)"; DOMAIN="${DOMAIN#*://}"; DOMAIN="${DOMAIN%%/*}"
    fi
    valid_domain "$DOMAIN" || mati "Domain tidak valid: '$DOMAIN'. Pakai --domain=NAMA."
    [[ "$DIBERI" == *" web "* ]] || deteksi_web || mati "Web server untuk $DIR tidak terdeteksi. Pakai --web=nginx|apache."
    [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]] || tanya EMAIL "Email untuk Let's Encrypt (boleh kosong)" email
    langkah "Mengaktifkan HTTPS (Let's Encrypt) untuk $DOMAIN"
    if aktifkan_https; then
        info "HTTPS aktif: https://$DOMAIN"
        exit 0
    fi
    mati "certbot gagal membuat sertifikat. Pastikan domain $DOMAIN mengarah ke server ini dan port 80 terbuka. Rincian di $LOG."
fi

# =====================================================================
# Tanya-jawab
# =====================================================================
echo "${TEBAL}Instalasi Sistem Kehadiran Siswa${BIASA} (log: $LOG)"
echo "Tekan Enter untuk memakai nilai dalam [kurung]."
echo

tanya DIR "Folder instalasi" dir
[[ "$DIR" == /* ]] || mati "Folder instalasi harus path absolut."
DIR="${DIR%/}"

if [[ -f "$DIR/.env" ]]; then
    # Instalasi ulang: nama database, user, domain, dan web server diambil dari yang sudah ada.
    echo "Instalasi yang sudah ada ditemukan di $DIR; pengaturannya dipakai ulang."
    DB_NAMA="$(baca_env DB_DATABASE)"; DB_USER="$(baca_env DB_USERNAME)"
    DIBERI+="db_nama db_user "
    if [[ "$DIBERI" != *" domain "* ]]; then
        DOMAIN="$(baca_env APP_URL)"; DOMAIN="${DOMAIN#*://}"; DOMAIN="${DOMAIN%%/*}"
    fi
    if [[ "$DIBERI" != *" web "* ]] && deteksi_web; then DIBERI+="web "; fi
fi

while :; do
    tanya DOMAIN "Domain aplikasi (mis. absensi.sekolah.sch.id)" domain
    valid_domain "$DOMAIN" && break
    (( TANPA_TANYA )) || [[ "$DIBERI" == *" domain "* ]] && mati "Domain tidak valid: '$DOMAIN'."
    echo "Domain tidak valid, ulangi."
done
if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then HTTPS="sudah aktif"; DIBERI+="https email "; fi
tanya WEB "Web server (nginx/apache)" web
tanya DB_NAMA "Nama database" db_nama
tanya DB_USER "User database aplikasi" db_user
tanya_yt HTTPS "Buat sertifikat HTTPS (Let's Encrypt) sekarang? Domain harus sudah mengarah ke server ini" https
[[ "$HTTPS" == "ya" ]] && tanya EMAIL "Email untuk Let's Encrypt (boleh kosong)" email
tanya_yt DEMO "Muat data demo? (HANYA untuk server uji/pelatihan)" demo
tanya_yt UFW "Aktifkan firewall ufw (SSH + HTTP/HTTPS)?" ufw

[[ "$WEB" == "nginx" || "$WEB" == "apache" ]] || mati "Web server harus nginx atau apache."
[[ "$DBENGINE" == "mysql" || "$DBENGINE" == "mariadb" ]] || mati "Database harus mysql atau mariadb."
[[ "$DB_NAMA" =~ ^[A-Za-z0-9_]{1,64}$ ]] || mati "Nama database hanya boleh huruf, angka, dan garis bawah."
[[ "$DB_USER" =~ ^[A-Za-z0-9_]{1,32}$ ]] || mati "User database hanya boleh huruf, angka, dan garis bawah."
[[ "$ADMIN_USER" =~ ^[A-Za-z0-9._-]{3,50}$ ]] || mati "Username Admin tidak valid."

if ! command -v mysqld >/dev/null 2>&1 && ! command -v mariadbd >/dev/null 2>&1; then
    tanya DBENGINE "Server database yang dipasang (mysql/mariadb)" db
fi

echo
echo "Ringkasan:"
echo "  Domain       : $DOMAIN"
echo "  Folder       : $DIR"
echo "  Web server   : $WEB"
echo "  Database     : $DB_NAMA (user $DB_USER)"
echo "  HTTPS        : $HTTPS"
echo "  Data demo    : $DEMO"
echo "  Firewall ufw : $UFW"
if (( ! TANPA_TANYA )); then
    read -r -p "Lanjutkan instalasi? (Y/t): " lanjut || lanjut=""
    [[ "${lanjut,,}" == "t" || "${lanjut,,}" == "tidak" || "${lanjut,,}" == "n" ]] && { echo "Dibatalkan."; exit 0; }
fi
echo

# =====================================================================
# 1. Paket
# =====================================================================
langkah "Memasang paket sistem (bisa beberapa menit)"
export DEBIAN_FRONTEND=noninteractive
PAKET=(php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-gd php8.3-xml php8.3-zip
       composer unzip git certbot cron openssl)
if [[ "$WEB" == "nginx" ]]; then PAKET+=(nginx); else PAKET+=(apache2); fi
if command -v mysqld >/dev/null 2>&1 || command -v mariadbd >/dev/null 2>&1; then
    catat "Server database sudah terpasang, tidak dipasang ulang."
else
    if [[ "$DBENGINE" == "mysql" ]]; then PAKET+=(mysql-server); else PAKET+=(mariadb-server); fi
fi
[[ "$UFW" == "ya" ]] && PAKET+=(ufw)
jalan apt-get update
jalan apt-get install -y "${PAKET[@]}"

langkah "Menyalakan layanan"
bebaskan_port_web
if [[ -e /lib/systemd/system/mariadb.service || -e /etc/init.d/mariadb ]]; then layanan enable mariadb; else layanan enable mysql; fi
layanan enable php8.3-fpm
if [[ "$WEB" == "nginx" ]]; then
    layanan enable nginx || mati "Nginx tidak bisa dijalankan; periksa apakah port 80/443 dipakai program lain (lihat $LOG)."
else
    layanan enable apache2 || mati "Apache tidak bisa dijalankan; periksa apakah port 80/443 dipakai program lain (lihat $LOG)."
fi
layanan enable cron || awas "Layanan cron tidak bisa dinyalakan; pembersihan berkala tidak berjalan."
for _ in $(seq 1 20); do mysqladmin --protocol=socket -uroot ping >/dev/null 2>&1 && break; sleep 1; done
mysqladmin --protocol=socket -uroot ping >/dev/null 2>&1 || mati "Server database tidak merespons."

# =====================================================================
# 2. Kode aplikasi
# =====================================================================
langkah "Menyiapkan kode aplikasi di $DIR"
if [[ "$SRC" != "$DIR" ]]; then
    if [[ -f "$DIR/composer.json" ]]; then
        awas "$DIR sudah berisi aplikasi; kode TIDAK disalin ulang. Untuk memperbarui kode pakai deploy/update.sh."
    elif [[ -d "$DIR" && -n "$(ls -A "$DIR" 2>/dev/null)" ]]; then
        mati "$DIR sudah berisi file lain. Kosongkan atau pilih folder lain (--dir=FOLDER)."
    else
        mkdir -p "$DIR"
        if [[ -d "$SRC/.git" ]]; then
            jalan git -c safe.directory='*' clone "$SRC" "$DIR"
            asal="$(git -c safe.directory='*' -C "$SRC" remote get-url origin 2>/dev/null || true)"
            [[ -n "$asal" ]] && jalan git -C "$DIR" remote set-url origin "$asal"
        else
            tar -C "$SRC" --exclude=./vendor --exclude=./.env -cf - . | tar -C "$DIR" -xf -
        fi
        catat "Kode disalin dari $SRC."
    fi
fi
[[ -f "$DIR/composer.json" ]] || mati "Kode aplikasi tidak ditemukan di $DIR."

langkah "Memasang dependensi PHP (composer install)"
( cd "$DIR" && COMPOSER_ALLOW_SUPERUSER=1 jalan composer install --no-dev --optimize-autoloader --no-interaction ) \
    || mati "composer install gagal (lihat $LOG)."

# =====================================================================
# 3. Database & .env
# =====================================================================
langkah "Menyiapkan database $DB_NAMA"
ENV_BARU=0
if [[ -f "$DIR/.env" ]]; then
    catat ".env sudah ada; dipakai apa adanya (tidak ditimpa)."
    DB_NAMA="$(baca_env DB_DATABASE)"
    DB_USER="$(baca_env DB_USERNAME)"
else
    ENV_BARU=1
    DB_PASS="$(openssl rand -base64 33 | tr -dc 'A-Za-z0-9' | head -c 32)"
fi

jalan sql "CREATE DATABASE IF NOT EXISTS \`$DB_NAMA\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if (( ENV_BARU )); then
    # Password dikirim lewat stdin agar tidak tercatat di log maupun daftar proses.
    echo "+ CREATE/ALTER USER '$DB_USER'@'localhost' (password disembunyikan)" >>"$LOG"
    mysql --protocol=socket -uroot >>"$LOG" 2>&1 <<SQL || mati "User database $DB_USER gagal dibuat (lihat $LOG)."
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
SQL
    jalan sql "GRANT SELECT, INSERT, UPDATE, DELETE ON \`$DB_NAMA\`.* TO '$DB_USER'@'localhost'"
    jalan sql "FLUSH PRIVILEGES"
fi

JUMLAH_TABEL="$(sql "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_NAMA'")"
if [[ "$JUMLAH_TABEL" != "0" ]]; then
    awas "Database $DB_NAMA sudah berisi $JUMLAH_TABEL tabel: schema.sql dan seed.sql TIDAK dijalankan agar data tidak terhapus."
    [[ "$DEMO" == "ya" ]] && awas "Data demo tidak dimuat karena database tidak kosong."
else
    catat "Mengimpor struktur database (schema.sql)."
    mysql --protocol=socket -uroot "$DB_NAMA" <"$DIR/database/schema.sql" >>"$LOG" 2>&1 || mati "Import schema.sql gagal (lihat $LOG)."
    if [[ "$DEMO" == "ya" ]]; then
        catat "Memuat data demo (seed.sql)."
        mysql --protocol=socket -uroot "$DB_NAMA" <"$DIR/database/seed.sql" >>"$LOG" 2>&1 || mati "Import seed.sql gagal (lihat $LOG)."
    fi
fi

if (( ENV_BARU )); then
    langkah "Menulis konfigurasi .env"
    cp "$DIR/.env.example" "$DIR/.env"
    ganti_env APP_ENV production
    ganti_env APP_DEBUG false
    ganti_env APP_URL "http://$DOMAIN"
    ganti_env DB_HOST 127.0.0.1
    ganti_env DB_PORT 3306
    ganti_env DB_DATABASE "$DB_NAMA"
    ganti_env DB_USERNAME "$DB_USER"
    ganti_env DB_PASSWORD "\"$DB_PASS\""
    ganti_env SESSION_SECURE_COOKIE false
    unset DB_PASS
fi

# =====================================================================
# 4. Hak akses folder
# =====================================================================
langkah "Mengatur hak akses folder"
chown -R root:www-data "$DIR"
find "$DIR" -path "$DIR/.git" -prune -o -type d -exec chmod 750 {} +
find "$DIR" -path "$DIR/.git" -prune -o -type f -exec chmod 640 {} +
chmod 750 "$DIR/deploy/install.sh" "$DIR/deploy/update.sh" "$DIR/deploy/backup.sh" 2>/dev/null || true
mkdir -p "$DIR/storage/logs" "$DIR/storage/uploads" "$DIR/storage/imports" "$DIR/storage/cache"
chown -R www-data:www-data "$DIR/storage"
find "$DIR/storage" -type d -exec chmod 770 {} +
chmod 640 "$DIR/.env"

# =====================================================================
# 5. PHP-FPM, web server, cron, firewall
# =====================================================================
langkah "Mengatur PHP-FPM"
cp "$DIR/deploy/php/99-kehadiran.ini" /etc/php/8.3/fpm/conf.d/99-kehadiran.ini
layanan restart php8.3-fpm

if [[ "$WEB" == "nginx" ]]; then
    langkah "Mengatur Nginx"
    sed "s|/var/www/kehadiran|$DIR|g" "$DIR/deploy/nginx/kehadiran-app.conf" >/etc/nginx/snippets/kehadiran-app.conf
    if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
        SUMBER_WEB="$DIR/deploy/nginx/kehadiran.conf"
    else
        SUMBER_WEB="$DIR/deploy/nginx/kehadiran-http.conf"
    fi
    sed -e "s|/var/www/kehadiran|$DIR|g" -e "s|absensi\.sekolah\.sch\.id|$DOMAIN|g" \
        "$SUMBER_WEB" >/etc/nginx/sites-available/kehadiran.conf
    [[ -e /proc/net/if_inet6 ]] || { sed -i '/listen \[::\]/d' /etc/nginx/sites-available/kehadiran.conf; catat "IPv6 tidak tersedia; baris listen [::] dilewati."; }
    ln -sf /etc/nginx/sites-available/kehadiran.conf /etc/nginx/sites-enabled/kehadiran.conf
    if [[ -L /etc/nginx/sites-enabled/default ]]; then rm -f /etc/nginx/sites-enabled/default; catat "Situs bawaan Nginx dinonaktifkan."; fi
    jalan nginx -t || mati "Konfigurasi Nginx tidak valid (lihat $LOG)."
    layanan reload nginx || mati "Nginx tidak bisa dijalankan; periksa apakah port 80/443 dipakai program lain (lihat $LOG)."
else
    langkah "Mengatur Apache"
    jalan a2enmod rewrite headers deflate expires proxy_fcgi setenvif || mati "a2enmod gagal (lihat $LOG)."
    if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
        jalan a2enmod ssl || mati "a2enmod ssl gagal (lihat $LOG)."
        SUMBER_WEB="$DIR/deploy/apache/kehadiran.conf"
    else
        SUMBER_WEB="$DIR/deploy/apache/kehadiran-http.conf"
    fi
    sed -e "s|/var/www/kehadiran|$DIR|g" -e "s|absensi\.sekolah\.sch\.id|$DOMAIN|g" \
        "$SUMBER_WEB" >/etc/apache2/sites-available/kehadiran.conf
    jalan a2ensite kehadiran || mati "a2ensite kehadiran gagal (lihat $LOG)."
    if [[ -L /etc/apache2/sites-enabled/000-default.conf ]]; then jalan a2dissite 000-default; catat "Situs bawaan Apache dinonaktifkan."; fi
    sed -i -e 's/^ServerTokens .*/ServerTokens Prod/' -e 's/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf
    jalan apache2ctl configtest || mati "Konfigurasi Apache tidak valid (lihat $LOG)."
    layanan reload apache2 || mati "Apache tidak bisa dijalankan; periksa apakah port 80/443 dipakai program lain (lihat $LOG)."
fi

langkah "Memasang jadwal backup harian & pembersihan berkala (cron)"
sed "s|/var/www/kehadiran|$DIR|g" "$DIR/deploy/cron/kehadiran" >/etc/cron.d/kehadiran
chmod 644 /etc/cron.d/kehadiran
# Folder backup: ditulis root (cron), dibaca aplikasi web (halaman Backup, hanya Admin).
BACKUP_DIR="$(baca_env BACKUP_DIR)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/kehadiran}"
mkdir -p "$BACKUP_DIR"
chown root:www-data "$BACKUP_DIR"
chmod 750 "$BACKUP_DIR"
catat "Backup harian pukul 01.30 ke $BACKUP_DIR (simpan 14 hari)."

if [[ "$UFW" == "ya" ]]; then
    langkah "Mengaktifkan firewall ufw"
    if [[ "$WEB" == "nginx" ]]; then PROFIL="Nginx Full"; else PROFIL="Apache Full"; fi
    if jalan ufw allow OpenSSH && jalan ufw allow "$PROFIL" && jalan ufw --force enable; then
        catat "ufw aktif: SSH, HTTP, HTTPS diizinkan."
    else
        awas "ufw gagal diaktifkan (lihat $LOG). Atur firewall secara manual."
    fi
fi

# =====================================================================
# 6. HTTPS
# =====================================================================
HTTPS_AKTIF=0
if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
    ganti_env SESSION_SECURE_COOKIE true
    ganti_env APP_URL "https://$DOMAIN"
    HTTPS_AKTIF=1
elif [[ "$HTTPS" == "ya" ]]; then
    langkah "Membuat sertifikat Let's Encrypt untuk $DOMAIN"
    if aktifkan_https; then
        HTTPS_AKTIF=1
    else
        awas "certbot gagal (domain belum mengarah ke server ini atau port 80 tertutup). Aplikasi tetap berjalan lewat HTTP."
    fi
fi

# =====================================================================
# 7. Akun Admin
# =====================================================================
langkah "Akun Admin"
ADA_ADMIN="$(sql "SELECT COUNT(*) FROM \`$DB_NAMA\`.users WHERE tipe = 'admin'")"
if [[ "$ADA_ADMIN" != "0" ]]; then
    catat "Sudah ada akun Admin; tidak dibuat baru. (Lupa password? jalankan: cd $DIR && sudo -u www-data php bin/buat-admin.php)"
else
    tanya ADMIN_USER "Username Admin" admin
    while :; do
        if [[ -z "$ADMIN_PASS" ]]; then
            (( TANPA_TANYA )) && mati "Isi variabel lingkungan KEHADIRAN_ADMIN_PASSWORD untuk mode --tanpa-tanya."
            read -r -s -p "Password Admin (min. 8 karakter): " ADMIN_PASS || mati "Input berakhir sebelum password Admin diisi."; echo
            read -r -s -p "Ulangi password Admin: " ulang || mati "Input berakhir sebelum password Admin diisi."; echo
            if [[ "$ADMIN_PASS" != "$ulang" ]]; then echo "Kedua password tidak sama, ulangi."; ADMIN_PASS=""; continue; fi
        fi
        if printf '%s\n%s\n%s\n' "$ADMIN_USER" "$ADMIN_PASS" "$ADMIN_PASS" \
                | (cd "$DIR" && runuser -u www-data -- php bin/buat-admin.php) >"$LOG.tmp" 2>&1; then
            cat "$LOG.tmp" >>"$LOG"; rm -f "$LOG.tmp"
            catat "Akun Admin '$ADMIN_USER' dibuat."
            break
        fi
        pesan="$(tail -n 1 "$LOG.tmp")"; cat "$LOG.tmp" >>"$LOG"; rm -f "$LOG.tmp"
        (( TANPA_TANYA )) && mati "Akun Admin gagal dibuat: $pesan"
        echo "Akun Admin gagal dibuat: $pesan"
        ADMIN_PASS=""
    done
fi
unset ADMIN_PASS ulang

# =====================================================================
# Selesai
# =====================================================================
LANGKAH="selesai"
if (( HTTPS_AKTIF )); then URL="https://$DOMAIN"; else URL="http://$DOMAIN"; fi
echo
info "Instalasi selesai."
echo "  Alamat aplikasi : $URL"
echo "  Folder          : $DIR"
echo "  Log instalasi   : $LOG"
if [[ "$DEMO" == "ya" && "$JUMLAH_TABEL" == "0" ]]; then
    echo "  Data demo dimuat. Akun demo ada di README bagian 4 (admin / admin123)."
    echo "  ${KUNING}Jangan pakai data demo untuk produksi.${BIASA}"
fi
if (( ! HTTPS_AKTIF )); then
    echo
    awas "HTTPS belum aktif. Setelah domain $DOMAIN mengarah ke server ini, jalankan:"
    echo "    sudo bash $DIR/deploy/install.sh --https-saja"
fi
echo
echo "Langkah berikutnya: login sebagai Admin, buka Pengaturan Sekolah (nama, logo, Kepala Sekolah,"
echo "Password Default Guru & Sekretaris), lalu Semester & Kenaikan -> + Buka Semester Baru (README bagian 5)."
echo "Pembaruan aplikasi: sudo bash $DIR/deploy/update.sh"
echo "Backup manual (otomatis tiap hari 01.30): sudo bash $DIR/deploy/backup.sh"
