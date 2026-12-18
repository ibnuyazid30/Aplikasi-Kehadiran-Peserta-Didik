#!/usr/bin/env bash
# =====================================================================
# Sistem Kehadiran Siswa - backup harian
#
# Pemakaian:
#   sudo bash /var/www/kehadiran/deploy/backup.sh [--dir=FOLDER]
#
# Dijalankan otomatis oleh cron setiap hari pukul 01.30 (deploy/cron/kehadiran).
# Hasil di folder backup (bawaan /var/backups/kehadiran, bisa diganti BACKUP_DIR di .env):
#   NAMADB-harian-TANGGAL-JAM.sql.gz  -> seluruh database
#   NAMADB-berkas-TANGGAL-JAM.tar.gz  -> .env + storage/uploads (logo)
# Backup harian yang lebih tua dari 14 hari dihapus. Hasil terakhir dicatat di
# status.json agar Beranda Admin bisa memberi peringatan bila backup gagal.
# =====================================================================

set -Eeuo pipefail

LOG=/var/log/kehadiran-backup.log
SIMPAN_HARI=14
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

for arg in "$@"; do
    case "$arg" in
        --dir=*) DIR="${arg#*=}"; DIR="${DIR%/}" ;;
        --bantuan|-h|--help)
            echo "Pemakaian: sudo bash deploy/backup.sh [--dir=FOLDER]"
            echo "Backup database + .env + storage/uploads ke folder backup; backup harian > $SIMPAN_HARI hari dihapus."
            exit 0 ;;
        *) echo "Opsi tidak dikenal: $arg" >&2; exit 2 ;;
    esac
done

(( EUID == 0 )) || { echo "Jalankan sebagai root: sudo bash deploy/backup.sh" >&2; exit 1; }
touch "$LOG" && chmod 600 "$LOG"
echo "===== $(date '+%F %T') backup.sh $* =====" >>"$LOG"

baca_env() { grep -m1 "^$1=" "$DIR/.env" 2>/dev/null | cut -d= -f2- | tr -d '"' || true; }

[[ -f "$DIR/.env" ]] || { echo "GAGAL: instalasi tidak ditemukan di $DIR (file .env tidak ada). Pakai --dir=FOLDER." | tee -a "$LOG" >&2; exit 1; }
BACKUP_DIR="$(baca_env BACKUP_DIR)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/kehadiran}"
BACKUP_DIR="${BACKUP_DIR%/}"
[[ "$BACKUP_DIR" == /* && "$BACKUP_DIR" != *..* ]] || { echo "GAGAL: BACKUP_DIR di .env harus path absolut." | tee -a "$LOG" >&2; exit 1; }
STATUS="$BACKUP_DIR/status.json"
GRUP_WEB=www-data
getent group "$GRUP_WEB" >/dev/null || GRUP_WEB=root

FILE_DB=""
FILE_BERKAS=""

# Status terakhir untuk Beranda Admin (dibaca aplikasi web; pesan tanpa tanda kutip).
tulis_status() {
    local berhasil="$1" pesan="${2//\"/\'}"
    ( umask 027
      printf '{"waktu":"%s","berhasil":%s,"pesan":"%s"}\n' "$(date '+%F %T')" "$berhasil" "$pesan" >"$STATUS.tmp"
      chgrp "$GRUP_WEB" "$STATUS.tmp" && chmod 640 "$STATUS.tmp" && mv -f "$STATUS.tmp" "$STATUS" ) || true
}

gagal() {
    rm -f "$FILE_DB" "$FILE_BERKAS" "$FILE_DB.part" "$FILE_BERKAS.part"
    echo "GAGAL: $*" | tee -a "$LOG" >&2
    tulis_status false "$*"
    exit 1
}
trap 'gagal "Kesalahan tak terduga pada baris $LINENO (lihat $LOG)."' ERR

DB_NAMA="$(baca_env DB_DATABASE)"
[[ "$DB_NAMA" =~ ^[A-Za-z0-9_]{1,64}$ ]] || { echo "GAGAL: DB_DATABASE di .env tidak valid." | tee -a "$LOG" >&2; exit 1; }

# Folder backup: hanya root yang menulis, aplikasi web (grup www-data) boleh membaca untuk unduhan Admin.
mkdir -p "$BACKUP_DIR"
chown root:"$GRUP_WEB" "$BACKUP_DIR"
chmod 750 "$BACKUP_DIR"

# Cegah dua backup berjalan bersamaan (mis. cron + manual).
exec 9>"/run/lock/kehadiran-backup.lock" 2>/dev/null || exec 9>"/tmp/kehadiran-backup.lock"
flock -n 9 || { echo "Backup lain sedang berjalan; dilewati." | tee -a "$LOG"; exit 0; }

CAP="$(date +%Y%m%d-%H%M%S)"
FILE_DB="$BACKUP_DIR/${DB_NAMA}-harian-${CAP}.sql.gz"
FILE_BERKAS="$BACKUP_DIR/${DB_NAMA}-berkas-${CAP}.tar.gz"

umask 077

# 1. Database (konsisten tanpa mengunci tabel InnoDB)
mysqldump --protocol=socket -uroot --single-transaction --triggers --routines "$DB_NAMA" 2>>"$LOG" | gzip >"$FILE_DB.part" \
    || gagal "Backup database $DB_NAMA gagal (lihat $LOG)."
gzip -t "$FILE_DB.part" 2>>"$LOG" || gagal "File backup database rusak (lihat $LOG)."
mv -f "$FILE_DB.part" "$FILE_DB"

# 2. Berkas: .env + logo (storage/uploads)
ISI=(.env)
[[ -d "$DIR/storage/uploads" ]] && ISI+=(storage/uploads)
tar -C "$DIR" -czf "$FILE_BERKAS.part" "${ISI[@]}" 2>>"$LOG" \
    || gagal "Backup berkas (.env, storage/uploads) gagal (lihat $LOG)."
mv -f "$FILE_BERKAS.part" "$FILE_BERKAS"

# 3. Hak baca untuk aplikasi web (termasuk backup lama dari update.sh)
find "$BACKUP_DIR" -maxdepth 1 -type f \( -name '*.sql.gz' -o -name '*.tar.gz' \) -exec chgrp "$GRUP_WEB" {} + -exec chmod 640 {} +

# 4. Masa simpan: backup harian & berkas lebih tua dari SIMPAN_HARI hari dihapus
DIHAPUS="$(find "$BACKUP_DIR" -maxdepth 1 -type f \( -name "${DB_NAMA}-harian-*.sql.gz" -o -name "${DB_NAMA}-berkas-*.tar.gz" \) \
    -mmin +$(( SIMPAN_HARI * 1440 )) -print -delete | wc -l)"

UKURAN="$(du -h "$FILE_DB" | cut -f1)"
echo "Selesai: $FILE_DB ($UKURAN), $FILE_BERKAS; $DIHAPUS file lama dihapus." | tee -a "$LOG"
tulis_status true "Backup database ($UKURAN) dan berkas berhasil."
