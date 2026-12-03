# นำ KNW Admission Laravel ขึ้น Plesk

ระบบนี้ใช้ Laravel 12, Inertia.js 2, Vue 3 และ Bootstrap 5.3 โดยใช้ฐานข้อมูลและแม่แบบใบสมัครเดิม ส่วนการรับสมัครบันทึกผ่าน `RegistrationService` และ transaction เดียวกันทั้งใบสมัคร ประวัติ เลขลำดับ และคิว PDF

## อัปเกรดเว็บไซต์ที่มีข้อมูลอยู่แล้ว

1. สำรองฐานข้อมูล, `.env`, `storage/` และ `resources/` จากโฮสต์ก่อนอัปเกรด เก็บ `.env` เดิมไว้ การอัปโหลดซอร์สไม่ควรทับไฟล์นี้
2. อัปโหลดซอร์สใหม่พร้อม `vendor/` และ `public/build/` ที่ build แล้ว หรือรัน Composer และ npm ตามด้านล่าง **นำไฟล์ `public/api/index.php` รุ่นเก่าออก** เพราะ API ใหม่ผ่าน `public/index.php` ของ Laravel
3. ใน Plesk ตั้ง Document root เป็นโฟลเดอร์ `public` ของโครงการ เปิด PHP 8.2 ขึ้นไป และ extensions `pdo_mysql`, `sodium`, `mbstring`, `gd`, `curl`, `openssl`, `zip`, `fileinfo`, `dom`, `xml` และ `tokenizer`
   หากใช้ Nginx หน้า Apache ให้เปิด Proxy mode เพื่อให้เส้นทาง Laravel ผ่านกฎใน `public/.htaccess` หากใช้ Nginx/FPM โดยตรง ให้ตั้ง `try_files $uri $uri/ /index.php?$query_string` และใช้ [ตัวอย่าง Nginx](deploy/nginx.conf.example) ที่ปรับเป็น Laravel แล้ว ไม่ใช้กฎเดิมที่ชี้ไป `api/index.php`
4. ให้ PHP เขียน `storage/` และ `bootstrap/cache/` ได้ โดยไม่เปิดสิทธิ์เขียนให้ทุกคน ตั้ง `APP_URL` เป็น URL จริงของเว็บไซต์ และ `APP_ENV=production`, `APP_DEBUG=false`
5. **ใช้ APP_KEY เดิม ห้ามรัน `key:generate` บนฐานที่มีข้อมูลแล้ว** โค้ดรองรับ APP_KEY แบบ hex 64 ตัวของระบบเดิม โดยแปลงเฉพาะส่วนที่ Laravel ใช้ หากตั้ง Laravel APP_KEY ใหม่ ต้องเก็บกุญแจเข้ารหัสเดิมใน `APP_DATA_KEY` มิฉะนั้นจะค้นหาเลขประชาชนและถอดรหัสข้อมูลเก่าไม่ได้
6. รันคำสั่งจากโฟลเดอร์หลักของโครงการ โดยใช้ PHP เวอร์ชันเดียวกับที่โดเมนเลือกใน Plesk ตัวอย่าง PHP 8.3:

```sh
/opt/plesk/php/8.3/bin/php /path/to/composer.phar install --no-dev --prefer-dist --optimize-autoloader
/opt/plesk/php/8.3/bin/php artisan optimize:clear
/opt/plesk/php/8.3/bin/php artisan migrate --force
/opt/plesk/php/8.3/bin/php artisan admission:doctor
/opt/plesk/php/8.3/bin/php artisan config:cache
/opt/plesk/php/8.3/bin/php artisan route:cache
/opt/plesk/php/8.3/bin/php artisan view:cache
```

แทนตำแหน่ง Composer ด้วยไฟล์จริงของโฮสต์ หากอัปโหลด `vendor/` ที่ติดตั้งจาก lockfile แล้ว สามารถข้ามคำสั่ง Composer ได้ แต่ต้องใช้ PHP/extensions ที่ตรงกับข้อกำหนด และรัน `php artisan package:discover`

Migration ตรวจฐานเดิมก่อนเพิ่มตาราง/คอลัมน์ที่ขาด รวมถึง `idempotency_keys` และข้อมูลการศึกษา ไม่รัน seed ซ้ำ ไม่เริ่มเลขสมัครใหม่ และไม่เปลี่ยนกุญแจเข้ารหัส หากคำสั่งใดล้มเหลว ให้แก้ข้อผิดพลาดนั้นก่อนเปิดใช้งาน ตัวตรวจ `admission:doctor` จะคืน exit code 1 เมื่อมีข้อที่ยังไม่พร้อม

`DB_DSN` และ `DB_USER` เดิมยังใช้ได้ หากเปลี่ยนเป็นรูปแบบ Laravel ให้ตั้งค่าดังนี้ และตรวจว่าเป็นฐานเดิมที่ต้องการอัปเกรด:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ชื่อฐานข้อมูลจริง
DB_USERNAME=ผู้ใช้ฐานข้อมูลจริง
DB_PASSWORD="รหัสผ่านจริง"
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync
```

ผู้ใช้ฐานข้อมูลที่รัน migration ต้องมีสิทธิ์สร้างและแก้ไขตารางด้วย ฐาน MySQL/MariaDB ต้องใช้ InnoDB สำหรับตารางรับสมัครเพื่อให้ย้อนกลับ transaction ได้ ตัวตรวจจะแสดง `FAIL transaction.<table>` หากพบตารางที่ไม่รองรับ

## Build หน้าจอ

บนเครื่องพัฒนาที่มี Node.js 22:

```sh
npm ci
npm run build
```

อัปโหลด `public/build/` ทั้งโฟลเดอร์ รวมถึง `manifest.json` ไม่ต้องเปิด Vite dev server บนโฮสต์ หากมีไฟล์ `public/hot` จากการพัฒนา ให้เอาออกก่อนนำขึ้น production

## คิว PDF บน Plesk

คิว PDF ใช้ตาราง `jobs` ของระบบรับสมัครเดิม ไม่ใช่รูปแบบ jobs ของ Laravel Queue จึงใช้คำสั่งนี้:

```sh
php artisan admission:work-pdf --limit=10
```

เพิ่ม Scheduled Task ทุกนาทีให้รัน `php artisan schedule:run` จากโฟลเดอร์โครงการ ตัว scheduler จะเรียก worker นี้ให้เอง หน้าค้นหายังสร้าง PDF ตามคำขอได้เช่นเดิม แม่แบบ ฟอนต์ และไฟล์เอกสารเก่าอยู่ตำแหน่งเดิม

## เมื่อตรวจพบปัญหาบันทึก

- รัน `php artisan admission:doctor` หรือดู Super Admin → บันทึกและสุขภาพระบบ → `registration`
- ดู `storage/logs/laravel.log` ด้วยรหัสอ้างอิงที่หน้าฟอร์มแสดง และดู PHP error log ของ Plesk สำหรับบรรทัด `DB failure SQLSTATE ... driver=... tables=...`
- `schema.*` ที่ไม่ผ่านหมายถึงตาราง/คอลัมน์ยังไม่ครบ ให้ตรวจผล `migrate --force`
- ข้อผิดพลาด 419 ให้ตรวจว่า APP_URL, HTTPS และ session cookie ตรงกับโดเมน แล้วโหลดหน้าใหม่
- ข้อผิดพลาด 409 จะระบุกรณีรอบปิด ใบสมัครซ้ำ หรือการตั้งค่าเลขลำดับโดยตรง ไม่ถือเป็นการบันทึกสำเร็จ

## ติดตั้งใหม่โดยไม่มีข้อมูลเดิม

```sh
cp .env.example .env
# กรอกค่าฐานข้อมูลและ APP_URL ให้ถูกต้องก่อน
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan admission:create-admin admin
php artisan admission:doctor
```

Seed สำหรับติดตั้งใหม่เท่านั้น และจะปฏิเสธเมื่อมีปีการศึกษาอยู่แล้ว ทุกรอบเริ่มปิดรับสมัครเพื่อให้เจ้าหน้าที่ตั้งค่าให้ครบก่อนเปิดระบบ

## เส้นทางและฟังก์ชันที่คงไว้

- `/` สมัคร ม.1/ม.4, เลือกโครงการพร้อมยืนยัน, ตรวจเลขประชาชน, ที่อยู่ตามรหัสไปรษณีย์ และข้อมูลผู้ปกครอง
- `/search` ค้นหา พิมพ์ใบสมัคร และยืนยันวันเกิดเพื่อแก้ไขข้อมูล ใบสมัครที่อนุมัติแล้วถูกล็อกตามเดิม
- `/admin`, `/superadmin` ใช้เครื่องมือเดิมผ่านหน้า Inertia รวมรายงาน ข้อมูล 49 คอลัมน์ CSV/XLSX การตั้งค่า และการจัดการสิทธิ์
- `/verify` ตรวจเอกสารจาก QR ลิงก์ `.html` เดิมยังเข้าได้และคง query string ของ token
- API `/api/v1/*` เดิมยังมีอยู่ แต่ผ่าน session, CSRF และ error handling ของ Laravel

ส่วนหน้าสมัครเขียนเป็น Vue components และ Inertia form ส่วนหน้าค้นหาและเครื่องมือแอดมินนำโมดูลเดิมมาใช้ใน Vue/Inertia เพื่อรักษาพฤติกรรมและรายงานเดิมระหว่างการย้าย

## ทดสอบบนเครื่องพัฒนา

PHPUnit ใช้ MySQL แยกชื่อ `admission_laravel_test` และปฏิเสธฐานหรือ host อื่น ตั้งผู้ใช้ฐานทดสอบผ่าน environment แล้วเตรียมฐานนี้และรัน migration ก่อนรันทดสอบ ไม่ใช้ฐานผู้สมัครจริง

```sh
php vendor/phpunit/phpunit/phpunit
npm test
npm run build
```

ชุดทดสอบตรวจการบันทึกทุกตาราง การส่งซ้ำ ใบสมัครซ้ำ การปิดรอบ/ระดับชั้น การ rollback หลังบันทึกบางส่วน session และสิทธิ์แอดมิน รวมถึงการซ่อม schema โดยคงข้อมูลเข้ารหัสเดิม
