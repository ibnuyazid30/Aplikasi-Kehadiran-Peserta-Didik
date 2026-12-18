#!/usr/bin/env bash
# =====================================================================
# Sistem Kehadiran Siswa - pembaruan aplikasi
#
# Pemakaian:
#   sudo bash /var/www/kehadiran/deploy/update.sh [--dir=FOLDER]
#
# Urutan: backup database -> git pull -> composer install ->
#         penyesuaian struktur database -> atur ulang hak akses ->
#         jadwal cron (backup harian & pembersihan) -> reload PHP-FPM dan web server.
# Bila git pull membawa versi baru skrip ini, langkah sesudahnya dijalankan
# dengan versi baru (tanpa backup dan git pull ulang).
# schema.sql TIDAK PERNAH dijalankan oleh skrip ini; perubahan struktur
# hanya berupa ALTER kecil yang aman diulang dan tidak menghapus data.
# =====================================================================

set -Eeuo pipefail

LOG=/var/log/kehadiran-install.log
SIMPAN_BACKUP_UPDATE=10
LANJUTAN=0
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

for arg in "$@"; do
    case "$arg" in
        --dir=*) DIR="${arg#*=}"; DIR="${DIR%/}" ;;
        --lanjutan) LANJUTAN=1 ;;  # dipakai skrip ini sendiri setelah git pull
        --bantuan|-h|--help)
            echo "Pemakaian: sudo bash deploy/update.sh [--dir=FOLDER]"
            echo "Backup database ke folder backup, git pull, composer install, atur hak akses, reload layanan."
            exit 0 ;;
        *) echo "Opsi tidak dikenal: $arg" >&2; exit 2 ;;
    esac
done

if [[ -t 1 ]]; then HIJAU=$'\e[32m'; MERAH=$'\e[31m'; TEBAL=$'\e[1m'; BIASA=$'\e[0m'; else HIJAU=""; MERAH=""; TEBAL=""; BIASA=""; fi
LANGKAH="persiapan"
info()  { echo "${HIJAU}==>${BIASA} ${TEBAL}$*${BIASA}"; echo "==> $*" >>"$LOG"; }
mati()  { echo "${MERAH}GAGAL:${BIASA} $*" >&2; echo "GAGAL: $*" >>"$LOG"; exit 1; }
langkah() { LANGKAH="$1"; info "$1"; }
jalan() { echo "+ $*" >>"$LOG"; "$@" >>"$LOG" 2>&1; }
trap 'echo "${MERAH}GAGAL${BIASA} pada langkah: ${LANGKAH}. Lihat ${LOG}" >&2; echo "GAGAL pada langkah: ${LANGKAH}" >>"$LOG"' ERR

layanan_reload() {
    if [[ -d /run/systemd/system ]]; then jalan systemctl reload-or-restart "$1"; elif service "$1" status >/dev/null 2>&1; then jalan service "$1" reload; else jalan service "$1" start; fi
}

(( EUID == 0 )) || { echo "Jalankan sebagai root: sudo bash deploy/update.sh" >&2; exit 1; }
touch "$LOG" && chmod 600 "$LOG"
echo "===== $(date '+%F %T') update.sh $* =====" >>"$LOG"

[[ -f "$DIR/.env" && -f "$DIR/composer.json" ]] || mati "Instalasi tidak ditemukan di $DIR. Pakai --dir=FOLDER."
[[ -d "$DIR/.git" ]] || mati "$DIR bukan hasil git clone; perbarui kode secara manual (README bagian 9)."

DB_NAMA="$(grep -m1 '^DB_DATABASE=' "$DIR/.env" | cut -d= -f2- | tr -d '"')"
[[ "$DB_NAMA" =~ ^[A-Za-z0-9_]{1,64}$ ]] || mati "DB_DATABASE di .env tidak valid."
BACKUP_DIR="$(grep -m1 '^BACKUP_DIR=' "$DIR/.env" | cut -d= -f2- | tr -d '"' || true)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/kehadiran}"
BACKUP_DIR="${BACKUP_DIR%/}"
[[ "$BACKUP_DIR" == /* && "$BACKUP_DIR" != *..* ]] || mati "BACKUP_DIR di .env harus path absolut."
GRUP_WEB=www-data
getent group "$GRUP_WEB" >/dev/null || GRUP_WEB=root

if (( LANJUTAN == 0 )); then
    # 1. Backup database
    langkah "Backup database $DB_NAMA"
    mkdir -p "$BACKUP_DIR"
    chown root:"$GRUP_WEB" "$BACKUP_DIR"
    chmod 750 "$BACKUP_DIR"
    FILE_BACKUP="$BACKUP_DIR/${DB_NAMA}-$(date +%Y%m%d-%H%M%S).sql.gz"
    ( umask 077
      mysqldump --protocol=socket -uroot --single-transaction --triggers --routines "$DB_NAMA" 2>>"$LOG" | gzip >"$FILE_BACKUP" ) \
        || { rm -f "$FILE_BACKUP"; mati "Backup database gagal; pembaruan dibatalkan (lihat $LOG)."; }
    # Bisa dibaca aplikasi web (halaman Backup, hanya Admin), termasuk backup lama (dulu mode 600).
    find "$BACKUP_DIR" -maxdepth 1 -type f \( -name '*.sql.gz' -o -name '*.tar.gz' \) -exec chgrp "$GRUP_WEB" {} + -exec chmod 640 {} +
    echo "    Backup: $FILE_BACKUP"
    # Masa simpan: hanya SIMPAN_BACKUP_UPDATE backup pembaruan terakhir (backup harian diatur backup.sh).
    find "$BACKUP_DIR" -maxdepth 1 -type f -regextype posix-extended -regex ".*/${DB_NAMA}-[0-9]{8}-[0-9]{6}\.sql\.gz" -printf '%f\n' \
        | sort -r | tail -n +$(( SIMPAN_BACKUP_UPDATE + 1 )) | while read -r LAMA; do rm -f -- "$BACKUP_DIR/$LAMA"; done

    # 2. Kode terbaru
    langkah "Mengambil kode terbaru (git pull)"
    SKRIP_LAMA="$(sha256sum "$DIR/deploy/update.sh" | cut -d' ' -f1)"
    SEBELUM="$(git -c safe.directory="$DIR" -C "$DIR" rev-parse --short HEAD)"
    jalan git -c safe.directory="$DIR" -C "$DIR" pull --ff-only \
        || mati "git pull gagal (ada perubahan lokal atau riwayat bercabang). Kode tidak diubah; lihat $LOG."
    SESUDAH="$(git -c safe.directory="$DIR" -C "$DIR" rev-parse --short HEAD)"
    echo "    Versi: $SEBELUM -> $SESUDAH"

    # Skrip ini ikut berubah: lanjutkan langkah berikutnya dengan versi baru.
    if [[ "$(sha256sum "$DIR/deploy/update.sh" | cut -d' ' -f1)" != "$SKRIP_LAMA" ]]; then
        echo "    Skrip pembaruan ikut diperbarui; melanjutkan dengan versi baru."
        trap - ERR
        export KEHADIRAN_SEBELUM="$SEBELUM" KEHADIRAN_SESUDAH="$SESUDAH" KEHADIRAN_BACKUP="$FILE_BACKUP"
        exec bash "$DIR/deploy/update.sh" --dir="$DIR" --lanjutan
    fi
else
    SEBELUM="${KEHADIRAN_SEBELUM:-?}"
    SESUDAH="${KEHADIRAN_SESUDAH:-$(git -c safe.directory="$DIR" -C "$DIR" rev-parse --short HEAD)}"
    FILE_BACKUP="${KEHADIRAN_BACKUP:-$BACKUP_DIR}"
fi

# 3. Dependensi
langkah "Memasang dependensi PHP (composer install)"
( cd "$DIR" && COMPOSER_ALLOW_SUPERUSER=1 jalan composer install --no-dev --optimize-autoloader --no-interaction ) \
    || mati "composer install gagal (lihat $LOG)."

# 4. Struktur database
langkah "Menyesuaikan struktur database"
sql_root() { mysql --protocol=socket -uroot -N -B "$DB_NAMA" -e "$1" 2>>"$LOG"; }
JENIS_IMPORT="$(sql_root "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'import_log' AND COLUMN_NAME = 'jenis'")" \
    || mati "Struktur tabel import_log tidak dapat dibaca (lihat $LOG)."
if [[ "$JENIS_IMPORT" != *"'kelas'"* ]]; then
    sql_root "ALTER TABLE import_log MODIFY jenis ENUM('guru','siswa','mapel','kelas') NOT NULL" \
        || mati "Gagal menambah jenis import 'kelas' pada import_log (lihat $LOG)."
    echo "    import_log.jenis: ditambah 'kelas' (import CSV kelas)."
    BERUBAH=1
fi
# Jadwal mingguan: rentang berlaku jadwal + bentrok diperiksa per rentang tanggal oleh aplikasi.
# Jadwal yang sudah ada tetap berlaku sepanjang semester (kedua kolom NULL).
ADA_BERLAKU="$(sql_root "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jadwal' AND COLUMN_NAME IN ('berlaku_mulai','berlaku_sampai')")" \
    || mati "Struktur tabel jadwal tidak dapat dibaca (lihat $LOG)."
if [[ "$ADA_BERLAKU" != "2" ]]; then
    sql_root "ALTER TABLE jadwal ADD COLUMN berlaku_mulai DATE NULL AFTER guru_id, ADD COLUMN berlaku_sampai DATE NULL AFTER berlaku_mulai" \
        || mati "Gagal menambah kolom berlaku_mulai/berlaku_sampai pada jadwal (lihat $LOG)."
    echo "    jadwal: ditambah kolom berlaku_mulai & berlaku_sampai (jadwal mingguan)."
    BERUBAH=1
fi
ada_index() {
    sql_root "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jadwal' AND INDEX_NAME = '$1'"
}
for IDX in "idx_jadwal_slot_kelas:semester_id, kelas_id, hari, jam_ke" "idx_jadwal_slot_guru:semester_id, guru_id, hari, jam_ke"; do
    NAMA="${IDX%%:*}"
    if [[ "$(ada_index "$NAMA")" == "0" ]]; then
        sql_root "ALTER TABLE jadwal ADD KEY $NAMA (${IDX#*:})" || mati "Gagal menambah index $NAMA (lihat $LOG)."
        BERUBAH=1
    fi
done
for NAMA in uk_jadwal_kelas uk_jadwal_guru; do
    if [[ "$(ada_index "$NAMA")" != "0" ]]; then
        sql_root "ALTER TABLE jadwal DROP INDEX $NAMA" || mati "Gagal menghapus unique key $NAMA (lihat $LOG)."
        echo "    jadwal: unique key $NAMA diganti pemeriksaan bentrok per rentang tanggal."
        BERUBAH=1
    fi
done
if [[ -z "${BERUBAH:-}" ]]; then
    echo "    Struktur database sudah sesuai."
fi

# 5. Hak akses
langkah "Mengatur ulang hak akses folder"
chown -R root:www-data "$DIR"
find "$DIR" -path "$DIR/.git" -prune -o -type d -exec chmod 750 {} +
find "$DIR" -path "$DIR/.git" -prune -o -type f -exec chmod 640 {} +
chmod 750 "$DIR/deploy/install.sh" "$DIR/deploy/update.sh" "$DIR/deploy/backup.sh"
mkdir -p "$DIR/storage/logs" "$DIR/storage/uploads" "$DIR/storage/imports" "$DIR/storage/cache"
chown -R www-data:www-data "$DIR/storage"
find "$DIR/storage" -type d -exec chmod 770 {} +
chmod 640 "$DIR/.env"

# 6. Jadwal cron: backup harian 01.30 & pembersihan berkala
langkah "Memasang jadwal backup harian & pembersihan (cron)"
sed "s|/var/www/kehadiran|$DIR|g" "$DIR/deploy/cron/kehadiran" >/etc/cron.d/kehadiran
chmod 644 /etc/cron.d/kehadiran
if [[ -d /run/systemd/system ]]; then
    systemctl is-active --quiet cron || jalan systemctl enable --now cron || echo "    Layanan cron tidak aktif; backup harian tidak akan berjalan."
elif ! service cron status >/dev/null 2>&1; then
    jalan service cron start || echo "    Layanan cron tidak aktif; backup harian tidak akan berjalan."
fi
echo "    Backup harian pukul 01.30 ke $BACKUP_DIR (simpan 14 hari). Uji sekarang: sudo bash $DIR/deploy/backup.sh"

# 7. Layanan
langkah "Reload PHP-FPM dan web server"
layanan_reload php8.3-fpm
# Hanya web server yang melayani folder ini (dipasang oleh install.sh).
if [[ -e /etc/nginx/sites-enabled/kehadiran.conf ]] \
        && grep -qs "$DIR/public" /etc/nginx/sites-enabled/kehadiran.conf /etc/nginx/snippets/kehadiran-app.conf; then
    jalan nginx -t || mati "Konfigurasi Nginx tidak valid (lihat $LOG)."
    layanan_reload nginx
elif grep -qs "$DIR/public" /etc/apache2/sites-enabled/kehadiran.conf; then
    jalan apache2ctl configtest || mati "Konfigurasi Apache tidak valid (lihat $LOG)."
    layanan_reload apache2
else
    echo "    Web server untuk $DIR tidak ditemukan; reload web server secara manual."
fi

LANGKAH="selesai"
info "Pembaruan selesai ($SEBELUM -> $SESUDAH)."
echo "    Bila ada masalah, pulihkan database: gunzip -c $FILE_BACKUP | sudo mysql $DB_NAMA"
