# KNW Admission — Laravel + Inertia.js + Bootstrap

ระบบรับสมัครนักเรียน Laravel 12, Inertia.js 2, Vue 3 และ Bootstrap 5.3 ใช้ PHP 8.2+ และ MySQL/MariaDB โดยรักษาฐานข้อมูล การเข้ารหัส แม่แบบ PDF และฟังก์ชันรับสมัคร/แอดมินเดิม

อ่าน [ขั้นตอนอัปเกรดและติดตั้งบน Plesk](DEPLOYMENT_PLESK_TH.md) ก่อนนำขึ้นโฮสต์ ส่วนเอกสาร V4.1 ด้านล่างอธิบายโมดูล PDF รายงาน และเครื่องมือเดิมที่ยังใช้อยู่

การบันทึกใหม่อยู่ที่ [RegistrationService](app/Services/RegistrationService.php) ใช้ transaction ของ Laravel และการป้องกันส่งซ้ำ มี [migration](database/migrations/2026_12_03_000001_adopt_admission_schema.php) สำหรับเติม schema ที่ขาดโดยไม่รีเซ็ตฐานเดิม และคำสั่ง `php artisan admission:doctor` สำหรับตรวจโฮสต์

## เพิ่มใน V4.1

- PDF A4 จริง 2 หน้า ใช้พื้นหลังจาก Google Slides ที่จัดทำไว้ ตราสัญลักษณ์โรงเรียนอยู่ในแม่แบบ และเติมข้อมูลตามพิกัดจริง 42 กรอบ
- รายงาน Excel XLSX แบบไม่ประมวลผลสูตรจากข้อมูลผู้สมัคร สูงสุด 10,000 รายการต่อไฟล์
- ZIP รวม PDF ฉบับปัจจุบัน สูงสุด 500 ใบหรือ 100 MB พร้อม manifest SHA-256
- CLI ย้ายข้อมูล 49 คอลัมน์และไฟล์ภาพ/PDF จาก Google Sheets/Drive ด้วย Service Account แบบอ่านอย่างเดียว
- Complete Backup ZIP รวมฐานข้อมูล ไฟล์ส่วนตัว แม่แบบ และ manifest ตรวจ SHA-256 พร้อม CLI Verify/Restore
- ดาวน์โหลดไฟล์ขนาดใหญ่แบบ binary stream ลดภาระ base64 โดยคง endpoint เดิมไว้เพื่อความเข้ากันได้

## เริ่มใช้งาน

การเตรียมและนำ source ขึ้น GitHub อ่าน [GITHUB_TH.md](GITHUB_TH.md)

รุ่น Laravel ใช้ `php artisan migrate --force` ตาม [คู่มือ Plesk](DEPLOYMENT_PLESK_TH.md) ไม่ต้อง import SQL เอง สำหรับข้อมูลขั้นตอนรุ่นเก่าอ่าน [INSTALLATION_TH.md](INSTALLATION_TH.md)

รายงานผลทดสอบและข้อจำกัดอยู่ที่ [TEST_REPORT_V4_1.md](TEST_REPORT_V4_1.md)

## ไฟล์สำคัญ

- `resources/templates/admission_form_a4_2pages.pdf` พื้นหลัง A4 2 หน้า
- `resources/templates/field-map-v4.1.json` พิกัด 42 กรอบจาก Google Slides ต้นฉบับ
- `app/pdf.php` ตัวสร้าง PDF ด้วย mPDF/FPDI
- `app/integration.php` XLSX, PDF ZIP และการดาวน์โหลด
- `app/migration.php` ตัวแปลงข้อมูลเดิมและ Google APIs
- `bin/migrate-google-drive.php` ย้ายข้อมูลและไฟล์
- `bin/backup.php` สร้างและตรวจชุดสำรอง
- `bin/restore.php` ตรวจและกู้คืนแบบมี safety gate

## หลักความปลอดภัย

- ตั้ง DocumentRoot ไปที่ `public/` เท่านั้น
- เก็บ `.env`, APP_KEY, Service Account JSON และ MySQL option file นอก web root พร้อมสิทธิ์ 0600
- ไม่เปลี่ยน APP_KEY หลังมีข้อมูล เพราะข้อมูลสำคัญถูกเข้ารหัสด้วยกุญแจนี้
- ทดสอบ Backup/Restore และ Google Drive migration บน staging ก่อน production
- ไม่เปิดรับสมัครจริงจนกว่ารายการ NOT RUN ในรายงานทดสอบจะผ่านในเครื่องปลายทาง
