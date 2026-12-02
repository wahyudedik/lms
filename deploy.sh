#!/bin/bash

# =============================================================================
# Deploy Script - Laravel LMS
# =============================================================================
# Gunakan script ini untuk deploy update di VPS
# Usage: bash deploy.sh

# Pertama kali, beri permission executable
# chmod +x deploy.sh

# Setiap ada update, cukup jalankan:
# ./deploy.sh
# =============================================================================

set -e

# =============================================================================
# Self-healing: Jika script dijalankan tanpa permission execute, auto-fix
# =============================================================================
SCRIPT_PATH="$(realpath "$0")"
if [ ! -x "$SCRIPT_PATH" ]; then
    echo "[FIX] deploy.sh tidak memiliki permission execute. Memperbaiki..."
    chmod +x "$SCRIPT_PATH"
    echo "[FIX] Permission diperbaiki. Menjalankan ulang..."
    exec bash "$SCRIPT_PATH" "$@"
fi

# Pastikan git selalu simpan permission execute
git config core.fileMode true 2>/dev/null || true

# Warna untuk output
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

# Fungsi helper
info() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

warn() {
    echo -e "${YELLOW}[WARN]${NC} $1"
}

error() {
    echo -e "${RED}[ERROR]${NC} $1"
    exit 1
}

step() {
    echo -e "${CYAN}[STEP]${NC} $1"
}

# =============================================================================
# Konfigurasi - Sesuaikan dengan VPS kamu
# =============================================================================
APP_DIR=$(dirname "$(realpath "$0")")

# Auto-detect PHP binary untuk aaPanel (PHP-84 / PHP-83 / PHP-82 / system)
# Prioritas: PHP 8.4 > PHP 8.3 > PHP 8.2 > system php
if [ -f "/www/server/php/84/bin/php" ]; then
    PHP_BIN="/www/server/php/84/bin/php"
elif [ -f "/www/server/php/83/bin/php" ]; then
    PHP_BIN="/www/server/php/83/bin/php"
elif [ -f "/www/server/php/82/bin/php" ]; then
    PHP_BIN="/www/server/php/82/bin/php"
else
    PHP_BIN="php"
fi

# Tampilkan info PHP yang terdeteksi
PHP_FULL_VERSION=$($PHP_BIN -v 2>/dev/null | head -1)
if [ -n "$PHP_FULL_VERSION" ]; then
    info "[Auto-Detect] PHP Binary: $PHP_BIN ($PHP_FULL_VERSION)"
else
    warn "[Auto-Detect] PHP Binary: $PHP_BIN (tidak dapat membaca versi)"
    warn "Pastikan PHP sudah terinstall!"
fi

# Auto-detect Composer binary
# Di aaPanel, composer mungkin ada di /usr/local/bin/composer
if [ -f "/usr/local/bin/composer" ]; then
    COMPOSER_BIN="/usr/local/bin/composer"
elif [ -f "/www/server/php/84/bin/composer" ]; then
    COMPOSER_BIN="/www/server/php/84/bin/composer"
elif [ -f "/www/server/php/83/bin/composer" ]; then
    COMPOSER_BIN="/www/server/php/83/bin/composer"
elif command -v composer &>/dev/null; then
    COMPOSER_BIN="$(command -v composer)"
else
    COMPOSER_BIN="composer"
fi
info "[Auto-Detect] Composer: $COMPOSER_BIN"

# Pastikan PHP_BIN berupa path absolut agar tetap valid ketika dijalankan
# lewat `sudo -u "$WEB_USER"` (PATH milik user web bisa berbeda).
if [[ "$PHP_BIN" != /* ]]; then
    PHP_BIN_RESOLVED="$(command -v "$PHP_BIN" 2>/dev/null || true)"
    if [ -n "$PHP_BIN_RESOLVED" ]; then
        PHP_BIN="$PHP_BIN_RESOLVED"
    fi
fi

NPM_BIN="npm"
GIT_BRANCH="main"

# Izinkan Composer berjalan sebagai root tanpa warning
export COMPOSER_ALLOW_SUPERUSER=1

# =============================================================================
# Deteksi user web server (www-data untuk Ubuntu/Debian, www untuk aaPanel/BT)
# =============================================================================
WEB_USER="www-data"
if id "www" &>/dev/null; then
    WEB_USER="www"
fi
info "[Auto-Detect] Web User: $WEB_USER"

# Script ini WAJIB dijalankan sebagai root (apt-get/systemctl/chown).
# Perintah artisan otomatis di-drop ke $WEB_USER oleh run_artisan().
# JANGAN jalankan git/npm sebagai $WEB_USER — .git dan node_modules milik root.
if [ "$(id -u)" -ne 0 ]; then
    error "Jalankan sebagai root: sudo bash deploy.sh"
    exit 1
fi

# =============================================================================
# Helper: jalankan artisan sebagai user web server
# -----------------------------------------------------------------------------
# File yang ditulis artisan (config/route/view/event cache) HARUS dimiliki user
# web. Jika dijalankan sebagai root, file cache menjadi milik root dan web
# server gagal menulis/membacanya (penyebab HTTP 500 pada rate limiter).
# =============================================================================
run_artisan() {
    if [ "$(id -un)" = "$WEB_USER" ]; then
        "$PHP_BIN" artisan "$@"
    else
        sudo -u "$WEB_USER" "$PHP_BIN" artisan "$@"
    fi
}

# =============================================================================
# Helper: pastikan .env bisa dibaca oleh user web
# -----------------------------------------------------------------------------
# Sejak artisan dijalankan via `sudo -u "$WEB_USER"`, file .env yang hanya
# readable oleh root akan membuat artisan gagal memuat konfigurasi.
# Perbaikan minimal: beri group-read untuk user web (640 root:$WEB_USER),
# TANPA mengubah isi/kredensial.
# =============================================================================
ensure_env_readable() {
    local runner=()
    if [ "$(id -un)" != "$WEB_USER" ]; then
        runner=(sudo -u "$WEB_USER")
    fi

    if [ ! -f .env ]; then
        warn ".env belum ada. Salin dari .env.production sebelum deploy!"
        return 0
    fi

    if ! "${runner[@]}" test -r .env; then
        warn ".env tidak terbaca oleh $WEB_USER. Memperbaiki permission (640, group $WEB_USER)..."
        chgrp "$WEB_USER" .env 2>/dev/null || true
        chmod 640 .env 2>/dev/null || true
        if ! "${runner[@]}" test -r .env; then
            error ".env tidak bisa dibaca oleh $WEB_USER. Jalankan: chown root:$WEB_USER .env && chmod 640 .env"
        fi
    fi
}

# =============================================================================
# Helper: permission storage/bootstrap/cache + gate verifikasi writable
# =============================================================================
fix_permissions() {
    mkdir -p storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache
    chmod -R 775 storage bootstrap/cache
    chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache 2>/dev/null \
        || warn "Gagal chown storage/bootstrap/cache. Periksa permission secara manual."
}

# Pastikan .git/node_modules/vendor milik root (pemilik yang menjalankan deploy).
# Mencegah EACCES saat git pull / npm ci bila sebelumnya pernah dijalankan
# dengan user lain (mis. sudo -u www-data).
ensure_repo_permissions() {
    if [ -d .git ]; then
        chown -R root:root .git 2>/dev/null || warn "Gagal chown .git"
    fi
    if [ -d node_modules ]; then
        chown -R root:root node_modules 2>/dev/null || true
    fi
    if [ -d vendor ]; then
        chown -R root:root vendor 2>/dev/null || true
    fi
    info "✅ .git/node_modules/vendor milik root"
}

# Pastikan direktori benar-benar bisa ditulis oleh user web sebelum artisan
# menulis cache. Jika gagal, hentikan deploy agar tidak meninggalkan aplikasi
# dalam kondisi cache tak terbaca (HTTP 500).
check_storage_writable() {
    local runner=()
    if [ "$(id -un)" != "$WEB_USER" ]; then
        runner=(sudo -u "$WEB_USER")
    fi

    if ! "${runner[@]}" test -w storage/framework/cache/data; then
        error "storage/framework/cache/data tidak writable oleh $WEB_USER"
    fi
    if ! "${runner[@]}" test -w bootstrap/cache; then
        error "bootstrap/cache tidak writable oleh $WEB_USER"
    fi
    if ! "${runner[@]}" test -w storage/framework/views; then
        error "storage/framework/views tidak writable oleh $WEB_USER"
    fi
    info "✅ storage/ & bootstrap/cache writable oleh $WEB_USER"
}

# =============================================================================
# Trap error: pastikan aplikasi TIDAK tertinggal di maintenance mode
# =============================================================================
# Jika salah satu step gagal (set -e akan exit), trap ini berjalan:
# menjalankan `artisan up` + memberi pesan instruksi perbaikan.
DEPLOY_ERROR_LINE=0

on_deploy_error() {
    DEPLOY_ERROR_LINE=$1
    echo ""
    echo -e "${RED}[ERROR]${NC} Deploy GAGAL di baris ${DEPLOY_ERROR_LINE}."
    echo -e "${RED}[ERROR]${NC} Aplikasi mungkin masih dalam MAINTENANCE MODE."
    echo ""
    if [ -f "$APP_DIR/artisan" ]; then
        echo "[FIX] Mencoba melepas maintenance mode (artisan up)..."
        if declare -F run_artisan >/dev/null 2>&1; then
            (cd "$APP_DIR" && run_artisan up) 2>/dev/null \
                || echo -e "${YELLOW}[FIX]${NC} Gagal menjalankan artisan up otomatis. Jalankan manual:"
            echo -e "${YELLOW}[FIX]${NC}   cd $APP_DIR && sudo -u $WEB_USER $PHP_BIN artisan up"
        else
            (cd "$APP_DIR" && $PHP_BIN artisan up) 2>/dev/null \
                || echo -e "${YELLOW}[FIX]${NC} Gagal menjalankan artisan up otomatis. Jalankan manual:"
            echo -e "${YELLOW}[FIX]${NC}   cd $APP_DIR && $PHP_BIN artisan up"
        fi
    fi
    echo ""
    echo -e "${YELLOW}[FIX]${NC} Setelah memperbaiki penyebab error, jalankan ulang:"
    echo -e "${YELLOW}[FIX]${NC}   bash deploy.sh"
    exit 1
}

trap 'on_deploy_error $LINENO' ERR

# =============================================================================
# Mulai Deploy
# =============================================================================
echo ""
echo "============================================="
echo "  🚀 Deploy Laravel LMS"
echo "============================================="
echo ""

cd "$APP_DIR" || error "Gagal masuk ke direktori aplikasi: $APP_DIR"
info "Direktori: $APP_DIR"
info "Branch: $GIT_BRANCH"
echo ""

# =============================================================================
# Fungsi: Deteksi Versi PHP
# =============================================================================
detect_php_version() {
    local php_version
    php_version=$($PHP_BIN -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null)
    if [ -z "$php_version" ]; then
        error "PHP tidak ditemukan. Pastikan PHP sudah terinstall."
    fi
    echo "$php_version"
}

# =============================================================================
# Fungsi: Deteksi Package Manager
# =============================================================================
detect_package_manager() {
    if command -v apt-get &>/dev/null; then
        echo "apt"
    elif command -v dnf &>/dev/null; then
        echo "dnf"
    elif command -v yum &>/dev/null; then
        echo "yum"
    else
        echo "unknown"
    fi
}

# =============================================================================
# Fungsi: Cek apakah PHP extension terinstall
# =============================================================================
check_php_extension() {
    local ext_name="$1"
    $PHP_BIN -m 2>/dev/null | grep -qi "^${ext_name}$"
}

# =============================================================================
# Fungsi: Install PHP extension berdasarkan OS
# =============================================================================
install_php_extension() {
    local ext_name="$1"
    local php_version="$2"
    local pkg_mgr="$3"

    # Mapping nama extension ke nama package
    local pkg_name=""
    case "$ext_name" in
        pdo_mysql)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-mysql" ;;
                dnf)  pkg_name="php-mysqlnd" ;;
                yum)  pkg_name="php-mysqlnd" ;;
            esac
            ;;
        curl)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-curl" ;;
                dnf)  pkg_name="php-curl" ;;
                yum)  pkg_name="php-curl" ;;
            esac
            ;;
        gd)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-gd" ;;
                dnf)  pkg_name="php-gd" ;;
                yum)  pkg_name="php-gd" ;;
            esac
            ;;
        mbstring)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-mbstring" ;;
                dnf)  pkg_name="php-mbstring" ;;
                yum)  pkg_name="php-mbstring" ;;
            esac
            ;;
        xml)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-xml" ;;
                dnf)  pkg_name="php-xml" ;;
                yum)  pkg_name="php-xml" ;;
            esac
            ;;
        zip)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-zip" ;;
                dnf)  pkg_name="php-zip" ;;
                yum)  pkg_name="php-zip" ;;
            esac
            ;;
        bcmath)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-bcmath" ;;
                dnf)  pkg_name="php-bcmath" ;;
                yum)  pkg_name="php-bcmath" ;;
            esac
            ;;
        intl)
            case "$pkg_mgr" in
                apt)  pkg_name="php${php_version}-intl" ;;
                dnf)  pkg_name="php-intl" ;;
                yum)  pkg_name="php-intl" ;;
            esac
            ;;
    esac

    if [ -z "$pkg_name" ]; then
        warn "Tidak ditemukan package untuk extension '$ext_name' pada package manager '$pkg_mgr'"
        return 1
    fi

    info "  Menginstall $pkg_name..."
    case "$pkg_mgr" in
        apt)
            apt-get install -y "$pkg_name" 2>/dev/null
            ;;
        dnf)
            dnf install -y "$pkg_name" 2>/dev/null
            ;;
        yum)
            yum install -y "$pkg_name" 2>/dev/null
            ;;
        *)
            warn "  Package manager tidak dikenal. Install manual: $pkg_name"
            return 1
            ;;
    esac
}

# =============================================================================
# 0. Pengecekan & Installasi PHP Extensions
# =============================================================================
step "0. Pengecekan PHP Extensions..."

PHP_VERSION=$(detect_php_version)
PKG_MGR=$(detect_package_manager)

info "PHP Version: $PHP_VERSION"
info "Package Manager: $PKG_MGR"

# Daftar extensions yang dibutuhkan
REQUIRED_EXTENSIONS=("pdo_mysql" "curl" "gd" "mbstring" "xml" "zip" "bcmath" "intl")

MISSING_EXTENSIONS=()
FAILED_INSTALL=()

for ext in "${REQUIRED_EXTENSIONS[@]}"; do
    if check_php_extension "$ext"; then
        info "  ✅ $ext - sudah terinstall"
    else
        warn "  ❌ $ext - belum terinstall"
        MISSING_EXTENSIONS+=("$ext")

        if [ "$PKG_MGR" != "unknown" ]; then
            if install_php_extension "$ext" "$PHP_VERSION" "$PKG_MGR"; then
                # Verifikasi apakah berhasil
                if check_php_extension "$ext"; then
                    info "  ✅ $ext - berhasil diinstall"
                else
                    warn "  ⚠️  $ext - install selesai tapi belum terdeteksi (mungkin perlu restart php-fpm)"
                    FAILED_INSTALL+=("$ext")
                fi
            else
                warn "  ⚠️  $ext - gagal diinstall otomatis"
                FAILED_INSTALL+=("$ext")
            fi
        else
            warn "  ⚠️  Package manager tidak dikenal, tidak bisa install otomatis"
            FAILED_INSTALL+=("$ext")
        fi
    fi
done

echo ""

# Jika masih ada extension yang gagal diinstall, tampilkan instruksi manual
if [ ${#FAILED_INSTALL[@]} -gt 0 ]; then
    warn "==========================================="
    warn "  Extension yang perlu diinstall MANUAL:"
    warn "==========================================="
    for ext in "${FAILED_INSTALL[@]}"; do
        warn "  - $ext"
    done
    echo ""
    warn "Lihat SERVER_SETUP.md untuk instruksi lengkap install manual."
    warn "Atau jalankan:"
    echo ""
    if [ "$PKG_MGR" = "apt" ]; then
        echo -e "  ${CYAN}sudo apt-get update${NC}"
        for ext in "${FAILED_INSTALL[@]}"; do
            local pkg=""
            case "$ext" in
                pdo_mysql) pkg="php${PHP_VERSION}-mysql" ;;
                curl)      pkg="php${PHP_VERSION}-curl" ;;
                gd)        pkg="php${PHP_VERSION}-gd" ;;
                mbstring)  pkg="php${PHP_VERSION}-mbstring" ;;
                xml)       pkg="php${PHP_VERSION}-xml" ;;
                zip)       pkg="php${PHP_VERSION}-zip" ;;
                bcmath)    pkg="php${PHP_VERSION}-bcmath" ;;
                intl)      pkg="php${PHP_VERSION}-intl" ;;
            esac
            if [ -n "$pkg" ]; then
                echo -e "  ${CYAN}sudo apt-get install -y $pkg${NC}"
            fi
        done
    elif [ "$PKG_MGR" = "dnf" ] || [ "$PKG_MGR" = "yum" ]; then
        echo -e "  ${CYAN}sudo $PKG_MGR update${NC}"
        for ext in "${FAILED_INSTALL[@]}"; do
            local pkg=""
            case "$ext" in
                pdo_mysql) pkg="php-mysqlnd" ;;
                curl)      pkg="php-curl" ;;
                gd)        pkg="php-gd" ;;
                mbstring)  pkg="php-mbstring" ;;
                xml)       pkg="php-xml" ;;
                zip)       pkg="php-zip" ;;
                bcmath)    pkg="php-bcmath" ;;
                intl)      pkg="php-intl" ;;
            esac
            if [ -n "$pkg" ]; then
                echo -e "  ${CYAN}sudo $PKG_MGR install -y $pkg${NC}"
            fi
        done
    fi
    echo ""
    warn "Setelah install manual, jalankan ulang deploy script."
    warn "Atau lanjutkan dengan --ignore-platform-reqs (tidak disarankan)."
    echo ""
fi

# =============================================================================
# 1. Siapkan permission & aktifkan Maintenance Mode
# =============================================================================
# Permission WAJIB benar SEBELUM artisan dijalankan, karena artisan (sebagai
# user web) menulis storage/framework/* dan bootstrap/cache.
info "Mengatur permission storage & bootstrap/cache..."
fix_permissions
check_storage_writable
ensure_env_readable

info "Mengaktifkan maintenance mode..."
run_artisan down --refresh=15 --retry=60 || true

# =============================================================================
# 2. Reset local changes & pull perubahan terbaru dari Git
# =============================================================================
info "Mereset perubahan lokal..."
ensure_repo_permissions
git checkout -- .
git clean -fd -e public/.user.ini -e public/.well-known

info "Pulling perubahan terbaru dari git..."
git pull origin "$GIT_BRANCH" || error "Gagal pull dari git"
info "✅ HEAD: $(git log -1 --oneline)"

# Pastikan deploy.sh tetap executable setelah pull
chmod +x "$APP_DIR/deploy.sh"

# =============================================================================
# 3. Install/update dependencies PHP
# =============================================================================
info "Menginstall dependencies PHP (production)..."

# Coba install normal terlebih dahulu
if ! $PHP_BIN $COMPOSER_BIN install --no-dev --optimize-autoloader --no-interaction 2>/dev/null; then
    warn "Composer install gagal. Kemungkinan ada extension yang belum terinstall."

    if [ ${#FAILED_INSTALL[@]} -gt 0 ]; then
        warn "Beberapa extension belum terinstall: ${FAILED_INSTALL[*]}"
        warn ""
        warn "Mencoba composer install dengan --ignore-platform-reqs..."
        warn "⚠️  PERINGATAN: Ini hanya sementara. Install extension yang missing sesegera mungkin!"
        warn ""

        $PHP_BIN $COMPOSER_BIN install --no-dev --optimize-autoloader --no-interaction --ignore-platform-reqs \
            || error "Composer install gagal bahkan dengan --ignore-platform-reqs. Periksa SERVER_SETUP.md"
    else
        error "Composer install gagal. Periksa log error di atas."
    fi
else
    info "✅ Composer install berhasil"
fi

# =============================================================================
# 4. Install/update dependencies Node.js & build assets
# =============================================================================
info "Menginstall dependencies Node.js..."
$NPM_BIN ci

info "Building assets (Vite)..."
$NPM_BIN run build

# =============================================================================
# 4b. Backup database SEBELUM migrasi
# =============================================================================
BACKUP_DIR="/var/backups/koneksi"
mkdir -p "$BACKUP_DIR" 2>/dev/null || true
DB_NAME=$(grep -E '^DB_DATABASE=' .env 2>/dev/null | cut -d= -f2- | tr -d '"' | tr -d "'")
if [ -n "$DB_NAME" ]; then
    DUMP_FILE="$BACKUP_DIR/pre-deploy-$(date +%F-%H%M%S).sql.gz"
    if mysqldump --single-transaction --routines --triggers "$DB_NAME" 2>/dev/null | gzip > "$DUMP_FILE"; then
        info "✅ Backup DB: $DUMP_FILE"
    else
        error "Backup DB GAGAL. Deploy dihentikan sebelum migrate (data aman)."
    fi
else
    warn "DB_DATABASE tidak ditemukan di .env — backup DB dilewati (RISIKO)."
fi

# =============================================================================
# 5. Jalankan migrasi database
# =============================================================================
info "Menjalankan migrasi database..."
run_artisan migrate --force

# =============================================================================
# 5b. Seed setting anti-cheat Opsi C (idempoten: Setting::updateOrCreate)
# =============================================================================
# Tanpa ini, 9 setting grup 'anti_cheat' tidak ada dan auto-block/pause-resume
# berperilaku default yang salah. Seeder ini aman dijalankan berulang.
info "Menjalankan seeder AntiCheatSettingSeeder (Opsi C)..."
run_artisan db:seed --class=AntiCheatSettingSeeder --force
info "✅ Setting anti-cheat tersinkron"

# =============================================================================
# 6. Sinkronkan ulang permission SEBELUM menulis cache Laravel
# =============================================================================
# File hasil composer/npm/git bisa saja membuat sebagian path kembali
# root-owned; pastikan user web tetap bisa menulis sebelum config:cache.
info "Menyinkronkan permission sebelum cache..."
fix_permissions
check_storage_writable
ensure_env_readable

# =============================================================================
# 7. Optimasi Laravel
# =============================================================================
info "Mengoptimasi aplikasi..."
run_artisan config:cache
run_artisan route:cache
run_artisan view:cache
run_artisan event:cache

# =============================================================================
# 8. Clear cache lama
# =============================================================================
info "Membersihkan cache lama..."
run_artisan cache:clear

# =============================================================================
# 9. Link storage (jika belum)
# =============================================================================
info "Memastikan storage link..."
# Cek dulu: `artisan storage:link` mengembalikan exit non-zero bila link SUDAH
# ada ("The [public/storage] link already exists"), yang bukan kondisi fatal.
# Karena itu link yang sudah ada dilewati sepenuhnya agar langkah ini tidak
# pernah menggagalkan deploy.
if [ -L "public/storage" ] || [ -e "public/storage" ]; then
    info "✅ storage link sudah ada, dilewati"
else
    # public/ umumnya milik root, jadi fallback ke root bila user web tidak bisa.
    run_artisan storage:link 2>/dev/null || $PHP_BIN artisan storage:link 2>/dev/null || true
fi

# =============================================================================
# 10. Restart queue worker
# =============================================================================
info "Merestart queue worker..."
run_artisan queue:restart

# =============================================================================
# 11. Restart PHP-FPM jika extension baru diinstall
# =============================================================================
if [ ${#FAILED_INSTALL[@]} -eq 0 ] && [ ${#MISSING_EXTENSIONS[@]} -gt 0 ]; then
    info "Merestart PHP-FPM karena ada extension baru..."
    if command -v systemctl &>/dev/null; then
        systemctl restart "php${PHP_VERSION}-fpm" 2>/dev/null \
            || systemctl restart php-fpm 2>/dev/null \
            || warn "Gagal restart PHP-FPM. Restart manual jika diperlukan."
    fi
fi

# =============================================================================
# 12. Sinkronkan & verifikasi permission akhir
# =============================================================================
info "Menyinkronkan permission akhir..."
fix_permissions
check_storage_writable

# =============================================================================
# 13. Nonaktifkan Maintenance Mode
# =============================================================================
info "Menonaktifkan maintenance mode..."
run_artisan up

# =============================================================================
# 13b. Verifikasi pasca-deploy
# =============================================================================
info "Verifikasi pasca-deploy..."
# Verifikasi berdasarkan KEY spesifik yang ditulis AntiCheatSettingSeeder, BUKAN
# jumlah baris per group: tabel settings di production bisa berisi ratusan baris
# lama dengan group 'anti_cheat', sehingga count() per group menyesatkan.
# Daftar 9 key WAJIB sama persis dengan database/seeders/AntiCheatSettingSeeder.php.
# Tinker mencetak "OK:" bila lengkap, atau "OK:key1,key2" berisi key yang MISSING.
AC_KEYS="'anti_cheat_auto_block','max_inactivity_triggers','max_multiple_screens','anti_cheat_tab_switch_threshold','anti_cheat_window_blur_threshold','anti_cheat_fullscreen_threshold','anti_cheat_key_block_threshold','anti_cheat_self_resume','anti_cheat_guest_pause_autosubmit'"
AC_RESULT=$(run_artisan tinker --no-ansi --execute="\$keys=[$AC_KEYS]; echo 'OK:' . implode(',', array_values(array_diff(\$keys, \App\Models\Setting::whereIn('key', \$keys)->pluck('key')->all())));" 2>/dev/null \
    | tr -d '\r' \
    | sed -E 's/\x1b\[[0-9;]*[A-Za-z]//g' \
    | grep -o 'OK:[^[:space:]]*' \
    | tail -1 || true)
case "$AC_RESULT" in
    "OK:")
        info "✅ 9 setting anti_cheat lengkap"
        ;;
    OK:*)
        AC_MISSING="${AC_RESULT#OK:}"
        warn "⚠️  Setting anti_cheat belum lengkap. Key MISSING: $AC_MISSING"
        warn "    Jalankan manual:"
        warn "    sudo -u $WEB_USER $PHP_BIN artisan db:seed --class=AntiCheatSettingSeeder --force"
        ;;
    *)
        warn "⚠️  Verifikasi setting anti_cheat gagal dijalankan. Jalankan manual:"
        warn "    sudo -u $WEB_USER $PHP_BIN artisan db:seed --class=AntiCheatSettingSeeder --force"
        ;;
esac

# =============================================================================
# Selesai
# =============================================================================
echo ""
echo "============================================="
echo -e "  ${GREEN}✅ Deploy selesai!${NC}"
echo "============================================="
echo ""
info "Jangan lupa cek:"
echo "  - Website bisa diakses"
echo "  - Queue worker berjalan (supervisord)"
echo "  - Log error: storage/logs/laravel.log"

# Ringkasan extension status
if [ ${#FAILED_INSTALL[@]} -gt 0 ]; then
    echo ""
    warn "⚠️  PERINGATAN: Beberapa PHP extension belum terinstall:"
    for ext in "${FAILED_INSTALL[@]}"; do
        warn "  - $ext"
    done
    warn "Lihat SERVER_SETUP.md untuk instruksi install manual."
fi
echo ""
