# คู่มือติดตั้ง KNW Admission V4.1 Complete Integration

## 1. ความต้องการระบบ

- Linux Server, HTTPS และเวลาระบบถูกต้อง
- PHP 8.2 ขึ้นไป แนะนำ PHP 8.4
- PHP extensions: `pdo_mysql`, `sodium`, `mbstring`, `gd`, `curl`, `openssl`, `zip`, `fileinfo`, `opcache`
- MySQL 8.0 ขึ้นไป แนะนำ MySQL 8.4 LTS
- Composer 2, `mysqldump`, `mysql`
- Apache เปิด `rewrite`/`headers` หรือ Nginx + PHP-FPM

## 2. วางไฟล์และสิทธิ์

```bash
mkdir -p /srv/knw-admission
unzip KNW_Admission_V4_1_COMPLETE_INTEGRATION.zip -d /srv/knw-admission
cd /srv/knw-admission/KNW_Admission_V4_1_COMPLETE_INTEGRATION
composer install --no-dev --optimize-autoloader
cp .env.example .env
chmod 600 .env
mkdir -p storage/{uploads,exports,backups,templates,pdf,tmp}
chmod -R 700 storage
```

ตั้ง DocumentRoot เป็น `/srv/knw-admission/KNW_Admission_V4_1_COMPLETE_INTEGRATION/public` เท่านั้น ห้ามชี้ไปที่โฟลเดอร์โครงการ

## 3. สร้างฐานข้อมูล

ติดตั้งใหม่ให้รันตามลำดับนี้เพียงครั้งเดียว

```bash
mysql --default-character-set=utf8mb4 -u root -p < database/schema.sql
mysql --default-character-set=utf8mb4 -u root -p admission < database/migrations/002.sql
mysql --default-character-set=utf8mb4 -u root -p admission < database/migrations/003_v4_1_complete_integration.sql
mysql --default-character-set=utf8mb4 -u root -p admission < database/seed_2570.sql
```

อัปเกรดจาก V4.0 ที่รัน migration 002 แล้ว ให้สำรองข้อมูลก่อน และรันเฉพาะ migration 003 ห้ามรัน schema หรือ seed ซ้ำ

## 4. ตั้งค่า `.env`

ตั้ง `DB_DSN`, `DB_USER`, `DB_PASSWORD`, `APP_URL` และสร้าง APP_KEY ใหม่เฉพาะระบบที่ยังไม่มีข้อมูล

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

ตั้ง `MYSQL_DUMP_CONFIG` ให้ชี้ไฟล์รูปแบบเดียวกับ `deploy/mysql-backup.cnf.example` และกำหนดสิทธิ์ 0600 ห้ามใส่รหัสผ่านใน command line

ถ้าต้องการเข้ารหัสไฟล์ภายใน Backup ZIP ให้ตั้ง `BACKUP_PASSPHRASE` และเก็บรหัสผ่านแยกจากเครื่องระบบ หากรหัสนี้สูญหายจะกู้คืนไฟล์ไม่ได้

## 5. สร้างผู้ดูแลและตรวจระบบ

```bash
php bin/create-admin.php admin
find . -name '*.php' -exec php -l {} \;
node --check public/assets/app.js
node --check public/assets/verify.js
php tests/unit.php
composer audit
```

## 6. Worker สร้าง PDF

ทดสอบคำสั่งก่อนแล้วจึงติดตั้ง `deploy/knw-pdf.service` โดยแก้ user, working directory และ path ให้ตรงเครื่อง

```bash
php workers/pdf-worker.php
```

PDF ใช้ `resources/templates/admission_form_a4_2pages.pdf` เป็นพื้นหลัง A4 2 หน้า และ `field-map-v4.1.json` จำนวน 42 กรอบ ระบบหยุดงานด้วย `PDF_TEMPLATE_MISSING`, `PDF_FIELD_MAP_INVALID` หรือ `PDF_OVERFLOW` แทนการสร้างเอกสารผิดหน้า

## 7. Excel และ ZIP รวม PDF

หน้า Admin > รายงาน มีปุ่ม Excel XLSX, ZIP รวมใบสมัคร PDF และ CSV

- XLSX จำกัด 10,000 รายการ
- PDF ZIP จำกัด 500 ใบและขนาดรวม 100 MB
- ZIP มี `manifest.csv` พร้อม SHA-256 ของแต่ละ PDF
- ต้องเปิด PHP `ext-zip`

## 8. ย้ายข้อมูลและไฟล์จาก Google Drive

1. สร้าง Google Cloud Service Account และเปิด Google Sheets API/Google Drive API
2. แชร์ Google Sheet และไฟล์/โฟลเดอร์ต้นทางให้ `client_email` ของ Service Account เป็น Viewer
3. เก็บ JSON key นอก web root และ `chmod 600`
4. ปิดรับสมัคร เปิด Freeze และทำ Backup ก่อน
5. Dry-run ก่อน โดยไม่ใส่ `--apply`

```bash
php bin/migrate-google-drive.php \
  --spreadsheet-id=1Mmt2d6w4DyIS-f4k7hntXAGDXZXPhZlCFmpta2pPv4U \
  --year=2570 \
  --service-account=/secure/knw-google-service-account.json
```

ตรวจ error รายแถวแล้วจึงนำเข้าข้อมูลและไฟล์

```bash
php bin/migrate-google-drive.php \
  --spreadsheet-id=1Mmt2d6w4DyIS-f4k7hntXAGDXZXPhZlCFmpta2pPv4U \
  --year=2570 \
  --service-account=/secure/knw-google-service-account.json \
  --apply --download-files
```

รองรับ `--start-row`, `--limit`, `--resume-id` และ `--range=data!A1:AW` คอลัมน์ภาพ 1-4 จะย้ายเข้า attachment slot ส่วน PDF เดิมเก็บเป็น `LEGACY_PDF` แยกจาก PDF V4.1

## 9. Backup

เตรียม MySQL option file 0600 แล้วรัน

```bash
php bin/backup.php YEAR_ID SUPER_ADMIN_ID
```

ผลลัพธ์เป็น ZIP ใน private storage ประกอบด้วย `database.sql`, ไฟล์ระบบ, แม่แบบ และ `manifest.json` สคริปต์เปิด ZIP กลับและตรวจ SHA-256 ทุก entry ก่อนเปลี่ยนสถานะเป็น VERIFIED

## 10. Verify และ Restore

ตรวจชุดสำรองได้โดยไม่เปลี่ยนข้อมูล

```bash
php bin/restore.php /path/backup.zip --verify
```

การกู้คืนจริงต้องหยุดเว็บ, worker และ cron ก่อน ทำ snapshot ระบบปัจจุบัน แล้วสร้างไฟล์ safety gate

```bash
touch storage/maintenance.lock
php bin/restore.php /path/backup.zip --apply --confirm=RESTORE
```

สคริปต์เก็บ storage เดิมเป็น `storage_before_restore_YYYYMMDDHHMMSS` เพื่อ rollback ห้ามลบก่อนตรวจฐานข้อมูล ไฟล์ PDF ภาพ การเข้าสู่ระบบ และจำนวนใบสมัครครบถ้วน

## 11. Checklist ก่อนเปิดจริง

- ทดสอบสมัคร/แก้ไข/อนุมัติ/ปฏิเสธ/สมัครซ้ำ/คำขอซ้ำ
- สุ่มตรวจ PDF ภาษาไทยและ QR อย่างน้อย 20 ใบ รวมชื่อและที่อยู่ยาว
- เปิด XLSX ใน Excel/LibreOffice และตรวจตัวเลขนำหน้า 0
- แตก PDF ZIP และตรวจ `manifest.csv`
- ทำ Google Drive migration บน staging และกระทบยอด 49 คอลัมน์กับไฟล์ทุกชนิด
- Backup แล้ว Restore ไปฐาน/เครื่อง staging แยก พร้อมกระทบยอด
- รัน Browser E2E, Security Review และ Load Test ตามปริมาณจริง
