# Server produksi — https://urbanguard.my.id

VPS Rumahweb (Ubuntu 20.04, dipakai bersama proyek lain). Urban Guard berjalan **terisolasi di Docker**,
tidak memakai PHP 7.4 / MySQL 8 milik server.

| Bagian | Isi |
|---|---|
| Folder | `/opt/urbanguard` — `.env` (rahasia), `.db.env` (password DB), `writable/` (foto, log), `db/` (data MariaDB), `backup/` |
| Container | `urbanguard-app` (PHP 8.2 + Apache, `127.0.0.1:8082`), `urbanguard-db` (MariaDB 10.11), jaringan `urbanguard-net` |
| Nginx | `/etc/nginx/sites-available/urbanguard` → proxy ke 8082; HTTPS Let's Encrypt (perpanjang otomatis oleh certbot) |
| Cron | `/etc/cron.d/urbanguard`: `ug:tick` & `ug:arsip` tiap menit, `backup.sh` 02.30 (DB harian simpan 14 hari; foto = hardlink di `backup/foto`, foto terhapus bisa dipulihkan 14 hari) |

**Update aplikasi** (dari Mac, setelah commit): `deploy/update.sh`.
**Migrasi DB baru**: `ssh vps` → `cd /opt/urbanguard && . ./.db.env && docker exec -i urbanguard-db mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" --default-character-set=utf8mb4 urbanguard < src/database/migrasi/<file>.sql`
**Log galat**: `/opt/urbanguard/writable/logs/`, `docker logs urbanguard-app`, `/var/log/nginx/urbanguard.error.log`.
**Pulihkan backup DB**: `gunzip -c backup/db-<tgl>.sql.gz | docker exec -i urbanguard-db mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" urbanguard`.
