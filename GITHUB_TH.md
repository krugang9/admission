# เตรียมและนำขึ้น GitHub

## สิ่งที่เก็บใน repository

เก็บ source code, schema และ migration, ข้อมูลแผนการเรียนเริ่มต้น,
แม่แบบ PDF, font, ไฟล์ตัวอย่างการตั้งค่า และชุดทดสอบ
ติดตั้ง dependency จาก `composer.lock` ด้วย `composer install` หลัง clone

ไฟล์ `.env`, `connect.php` แบบเก่า, service account, dependency,
ข้อมูลภายใน `storage/` และ `uploads/` จะถูกละเว้นด้วย `.gitignore`
ห้ามเพิ่มไฟล์เหล่านี้ด้วย `git add -f`

`connect.php` เป็นการเชื่อมต่อของหน้า PHP รุ่นเก่าที่ root เท่านั้น
ระบบปัจจุบันใช้ `app/bootstrap.php` กับ `.env` และให้บริการผ่าน `public/`
ใช้ `.env.example` เป็นตัวอย่าง แล้วสร้าง APP_KEY และรหัสผ่านใหม่สำหรับเครื่องปลายทาง
อย่าใส่ข้อมูลผู้สมัครจริงหรือ database dump ใน repository

## ตรวจสอบก่อน commit

```sh
git status --short
git diff --cached --stat
git ls-files .env connect.php storage uploads vendor
php tests/unit.php
node tests/citizen-feedback.mjs
node tests/program-filters.mjs
```

คำสั่ง `git ls-files` ด้านบนควรแสดงเพียง `.gitkeep` ในโฟลเดอร์ข้อมูล
ชุดทดสอบ `tests/user-password.php` และ `tests/delete-applicant.php`
ต้องใช้ฐานข้อมูลที่ติดตั้งแล้ว ควรรันกับฐานข้อมูลสำหรับทดสอบเท่านั้น

## นำขึ้น repository

สร้าง repository บน GitHub และเลือก Private หากยังไม่ต้องการเปิด source สาธารณะ
หากนำโปรเจกต์นี้ขึ้นเป็นครั้งแรก ให้สร้าง repository ว่างโดยไม่เพิ่ม README หรือ license ซ้ำ
จากนั้นใช้ URL จริงของ repository แทนค่าตัวอย่าง:

```sh
git add .
git diff --cached --stat
git commit -m "Initial import of admission system"
git remote add origin https://github.com/OWNER/REPOSITORY.git
git push -u origin main
```

หากมี remote อยู่แล้ว ตรวจ `git remote -v` ก่อนแก้ไข
การ push source ไม่ใช่การ deploy และไม่รวมข้อมูลผู้สมัครหรือ configuration ของเครื่องจริง
ติดตั้งเครื่องปลายทางตาม [คู่มือติดตั้ง](INSTALLATION_TH.md)
และ [คู่มือ deployment](DEPLOYMENT_TH.md)

ยังไม่ได้เลือก license สำหรับเผยแพร่ source ต้องให้เจ้าของโครงการเป็นผู้กำหนด
