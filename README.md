# KNW Admission V4.1 Complete Integration

ระบบรับสมัครนักเรียน PHP 8.2+ และ MySQL 8+ ที่พัฒนาต่อจาก V4.0 โดยรักษา Premium UI และฟังก์ชันเดิม พร้อมเพิ่มส่วนเชื่อมต่อที่ขาดอยู่

## เพิ่มใน V4.1

- PDF A4 จริง 2 หน้า ใช้พื้นหลังจาก Google Slides ที่จัดทำไว้ ตราสัญลักษณ์โรงเรียนอยู่ในแม่แบบ และเติมข้อมูลตามพิกัดจริง 42 กรอบ
- รายงาน Excel XLSX แบบไม่ประมวลผลสูตรจากข้อมูลผู้สมัคร สูงสุด 10,000 รายการต่อไฟล์
- ZIP รวม PDF ฉบับปัจจุบัน สูงสุด 500 ใบหรือ 100 MB พร้อม manifest SHA-256
- CLI ย้ายข้อมูล 49 คอลัมน์และไฟล์ภาพ/PDF จาก Google Sheets/Drive ด้วย Service Account แบบอ่านอย่างเดียว
- Complete Backup ZIP รวมฐานข้อมูล ไฟล์ส่วนตัว แม่แบบ และ manifest ตรวจ SHA-256 พร้อม CLI Verify/Restore
- ดาวน์โหลดไฟล์ขนาดใหญ่แบบ binary stream ลดภาระ base64 โดยคง endpoint เดิมไว้เพื่อความเข้ากันได้

## เริ่มใช้งาน

การเตรียมและนำ source ขึ้น GitHub อ่าน [GITHUB_TH.md](GITHUB_TH.md)

อ่าน [INSTALLATION_TH.md](INSTALLATION_TH.md) แล้วติดตั้งตามลำดับ `schema.sql` → migration `002.sql` → migration `003_v4_1_complete_integration.sql` → `seed_2570.sql`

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
