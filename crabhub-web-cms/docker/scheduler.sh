#!/bin/sh
# DEV ONLY: penjadwal LLD §7 tanpa cron. Tiap menit: jalankan perintah yang jadwalnya tiba (sekali per hari per jadwal).
# Produksi memakai crontab/service terpisah (Task 12, butuh persetujuan).
cd /var/www/html || exit 1
now() { php -r 'date_default_timezone_set("Asia/Jakarta"); echo date($argv[1]);' "$1"; }
run() { su -s /bin/sh www-data -c "php spark $*" 2>&1 | sed "s/^/[$(now 'Y-m-d H:i')] $1: /"; }
mark=/tmp/crab-scheduler
mkdir -p "$mark"
once() { # once <HH:MM> <perintah…>: sekali per hari setelah jam itu
  at=$1; shift
  f="$mark/$(now Ymd)-$1"
  if [ ! -e "$f" ] && [ "$(now H:i)" \> "$at" ] || [ "$(now H:i)" = "$at" ]; then
    [ -e "$f" ] || { run "$@"; touch "$f"; }
  fi
}
run crab:generate-tasks # saat start: tugas hari ini s.d. +3 (aman diulang)
i=0
while true; do
  [ $((i % 10)) -eq 0 ] && run crab:evidence-gdrive # tiap 10 menit
  [ $((i % 15)) -eq 0 ] && run crab:task-reminder   # tiap 15 menit
  [ $((i % 60)) -eq 0 ] && run crab:alert-refresh   # tiap jam
  i=$((i + 1))
  once 00:05 crab:generate-tasks
  once 00:10 crab:ready-harvest
  once 23:55 crab:mark-missed
  sleep 60
done
