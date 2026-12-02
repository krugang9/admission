# รายงานผลการทดสอบ KNW Admission V4.1 Complete Integration

วันที่ทดสอบ: 27 พฤศจิกายน 2569  
ฐานที่ใช้พัฒนา: `KNW_Admission_V4_Production_Candidate(2).zip`  
SHA-256 ของไฟล์ฐาน: `ab9bc772f148d6c8ce7b868b3a875b0f34ed50c4999dc5578b6235045aa5b153`

## สรุป

ผลในเอกสารนี้แยกระหว่าง **PASS** ซึ่งรันจริงในเครื่องทดสอบนี้ กับ **NOT RUN** ซึ่งยังต้องรันใน Staging/Production ที่มี PHP, Composer และ MySQL ครบถ้วน ชุดตรวจอัตโนมัติ `python3 tests/static-v4.1.py` ผ่าน 20/20 รายการ ห้ามตีความการตรวจโครงสร้างแทนการรัน PHP หรือ MySQL จริง

## ผลที่รันจริงและผ่าน

| รายการ | ผล | หลักฐาน/ขอบเขต |
|---|---|---|
| ตรวจไฟล์ ZIP ต้นฉบับ | PASS | `unzip -t` ผ่านครบ ไม่มี compressed-data error |
| Python CLI | PASS | Python 3.12.14 |
| Node.js CLI | PASS | Node.js 24.22.3, npm 11.19.1 |
| JavaScript syntax | PASS | `node --check` กับ `public/assets/app.js`, `public/assets/verify.js`, `tests/load/read-only.js` |
| Shell script syntax | PASS | `sh -n` กับสคริปต์ใน `deploy/` |
| JSON configuration | PASS | อ่าน `composer.json` และ `field-map-v4.1.json` สำเร็จ |
| PHP structural token balance | PASS | ตรวจวงเล็บ/ปีกกาโดย lexer กับไฟล์ PHP ทุกไฟล์; การตรวจนี้ไม่ใช่ `php -l` |
| SQL structural balance | PASS | ตรวจวงเล็บ/ข้อความของ Schema, migration 002, migration 003 และ seed |
| ความเข้ากันได้ API แบบ static | PASS | เปรียบเทียบ route ชนิด explicit จาก V4.0 จำนวน 29 route แล้ว V4.1 คงครบ และตรวจ dynamic route markers หลักครบ |
| Premium UI stylesheet | PASS | SHA-256 ของ `public/assets/app.css` ตรงกับ V4.0: `8d8f1fe5ec94fab2989ad63f7035bf762a26266a573f17f2d9a7b11492bafe16` |
| แม่แบบ PDF | PASS | เปิดได้ 2 หน้า ขนาด A4 ทั้งสองหน้า มีตราโรงเรียนและพื้นหลังแบบฟอร์ม |
| พิกัด PDF | PASS | 42 กรอบ: หน้า 1 จำนวน 35 กรอบ หน้า 2 จำนวน 7 กรอบ; ทุกกรอบมี x/y/width/height เป็นค่าบวก |
| พิกัด PDF ใน SQL/JSON | PASS | เปรียบเทียบทั้ง 42 แถวแล้ว key, page, x, y, width และ height ตรงกันทุกค่า |
| การเทียบแม่แบบ Google Slides | PASS | เทียบโครงสร้างแม่แบบเดิมกับไฟล์พื้นหลัง: 35 องค์ประกอบแบบกรอกข้อมูลในหน้า 1 และ 7 องค์ประกอบในหน้า 2 รวม 42 |
| การอ่านโครงสร้าง Google Sheet | PASS | อ่านหัวตาราง `data!A1:AW` ได้ 49 คอลัมน์ และผูกกับตัวนำเข้าแบบ exact header |
| ตรวจภาพแม่แบบ | PASS | เรนเดอร์พื้นหลังทั้งสองหน้าเป็น PNG และตรวจด้วยสายตาว่าตรา เส้น แบบฟอร์ม และกรอบรูปอยู่ครบ |
| ตรวจไฟล์ส่งมอบ | PASS | ตรวจรายชื่อไฟล์บังคับ, สร้าง manifest SHA-256 และรัน `unzip -t` กับ ZIP ปลายทางก่อนส่งมอบ |

## ส่วนที่ยังไม่ผ่านการทดสอบจริงในเครื่องนี้

สถานะต่อไปนี้เป็น **NOT RUN** เนื่องจากเครื่องทดสอบไม่มี PHP CLI, Composer, MySQL CLI/Server และข้อมูลรับรอง Google Service Account จริง:

| รายการ | สถานะ | สิ่งที่ต้องรันบน Staging ก่อนเปิดจริง |
|---|---|---|
| PHP syntax ด้วย engine จริง | NOT RUN | `find . -name '*.php' -exec php -l {} \;` บน PHP 8.2/8.4 |
| Composer install/audit | NOT RUN | `composer install --no-dev --optimize-autoloader` และ `composer audit` |
| PHP unit tests | NOT RUN | `php tests/unit.php` |
| MySQL Schema/Migration | NOT RUN | สร้างฐานทดสอบ MySQL 8 แล้วรัน schema, 002, 003, seed ตามลำดับ |
| API integration | NOT RUN | ทดสอบสมัคร แก้ไข สถานะ เอกสาร สิทธิ์ CSRF และการเข้าถึงข้ามบัญชี |
| PDF ที่สร้างด้วย mPDF/FPDI | NOT RUN | รัน worker กับข้อมูลไทยจริงและสุ่มตรวจอย่างน้อย 20 ใบ รวมชื่อ/ที่อยู่ยาวและ QR |
| XLSX จาก PHP | NOT RUN | ส่งออกจริง เปิดด้วย Excel/LibreOffice และตรวจข้อมูล/ตัวเลขนำหน้า 0 |
| ZIP รวมใบสมัคร PDF | NOT RUN | สร้างจากฐานจริง แตก ZIP และเทียบ SHA-256 ใน `manifest.csv` |
| Google Drive migration | NOT RUN | Dry-run และ Apply ด้วย Service Account ที่แชร์ Sheet/Drive จริง แล้วกระทบยอด 49 คอลัมน์/ไฟล์ |
| Backup/Restore | NOT RUN | สร้าง Backup แล้ว Restore ไปฐานและ storage ของ Staging แยก พร้อมกระทบยอด |
| Browser E2E/Security/Load | NOT RUN | ทดสอบเบราว์เซอร์, OWASP review และ load test ตามจำนวนผู้ใช้จริง |

## เกณฑ์ก่อน Production

ต้องปิดรายการ NOT RUN ที่เกี่ยวกับ PHP, MySQL, PDF, XLSX, Google Drive และ Backup/Restore บน Staging ให้ครบก่อนเปิดใช้งานจริง คู่มือคำสั่งและขั้นตอนอยู่ใน `INSTALLATION_TH.md`
