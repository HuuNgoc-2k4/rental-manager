#!/usr/bin/env bash
# Chạy trên VPS: ./deploy.sh  (kéo code mới từ GitHub và áp dụng)
set -euo pipefail

cd "$(dirname "$0")"

# Bật bảo trì trong lúc cập nhật, luôn tắt lại kể cả khi lỗi giữa chừng
php artisan down --retry=10 || true
trap 'php artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize:clear
php artisan optimize

# Nhắc tự động cần scheduler chạy mỗi phút; cài một lần, chạy lại deploy không nhân đôi
if ! crontab -l 2>/dev/null | grep -qF "artisan schedule:run"; then
    (crontab -l 2>/dev/null; echo "* * * * * cd $(pwd) && php artisan schedule:run >> /dev/null 2>&1") | crontab -
    echo "Đã cài cron schedule:run"
fi

echo "Deploy xong: $(git log -1 --format='%h %s')"
