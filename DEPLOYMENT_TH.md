# แนวทาง Deploy Production KNW Admission V4.1

> รุ่น Laravel ใช้ [คู่มือ Plesk และ Laravel](DEPLOYMENT_PLESK_TH.md) แทนขั้นตอนติดตั้งรุ่นเก่านี้

ให้อ่าน `INSTALLATION_TH.md` ก่อน เอกสารนี้สรุปเงื่อนไขเพิ่มเติมสำหรับ Production

1. ใช้ HTTPS และชี้ DocumentRoot ไปที่ `public/` เท่านั้น
2. เก็บ `.env`, Google Service Account JSON และ MySQL option file นอก web root ด้วยสิทธิ์ 0600
3. ใช้ DB account แยกสำหรับแอปและ backup ไม่ใช้ root ใน runtime
4. เปิด OPcache และกำหนด PHP-FPM worker จาก RAM/ผล Load Test จริง
5. ใช้ systemd/supervisor ดูแล `workers/pdf-worker.php` และ cron `bin/maintenance.php`
6. เก็บ Backup ZIP นอกเครื่องระบบอย่างน้อยหนึ่งสำเนา และทดสอบ `bin/restore.php --verify`
7. ทำ Restore Drill บน staging แยกก่อนเปิดรับสมัครแต่ละปี
8. ตรวจ PDF ภาษาไทย 2 หน้า, Excel XLSX, PDF ZIP, Google Drive migration, สิทธิ์ Admin/Super Admin, CSRF และการเข้าถึงเอกสารข้ามบัญชี
9. ตรวจ `TEST_REPORT_V4_1.md` และปิดรายการ NOT RUN บนสภาพแวดล้อมปลายทาง

ระบบไม่อ้างผลรองรับผู้ใช้พร้อมกันจากการตรวจแบบ static ต้องรัน k6 หรือเครื่องมือเทียบเท่ากับ staging ที่มีขนาด DB/ไฟล์ใกล้เคียง Production
