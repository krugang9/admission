# เปิดหลายระบบพร้อมกันด้วย Laragon

เริ่ม Apache และ MySQL ใน Laragon แล้วใช้ URL ตามชื่อโฟลเดอร์:

| โฟลเดอร์ | URL |
|---|---|
| admission | http://localhost/admission/ |
| Cknw | http://localhost/Cknw/ |
| SGS | http://localhost/SGS/ |

ระบบ admission รองรับ URL ตามโฟลเดอร์แล้ว โดยให้ Apache เปิดเฉพาะไฟล์ใน public ผ่าน .htaccess ที่โฟลเดอร์หลัก ไม่ต้องรัน PHP บนพอร์ต 8000 เพิ่ม

แต่ละระบบต้องมีฐานข้อมูลและการตั้งค่าของตัวเอง ชื่อโฟลเดอร์เพียงอย่างเดียวไม่ได้แยกฐานข้อมูล ระบบ admission แยกชื่อคุกกี้และขอบเขตคุกกี้ตามตำแหน่งติดตั้งแล้ว

หากเปลี่ยนชื่อโฟลเดอร์ ให้แก้ APP_URL ใน .env ให้ตรง เช่น http://localhost/admission ระบบจะสร้าง QR ในใบสมัครใหม่ตาม URL นี้

อีกทางเลือกคือ Virtual Host ของ Laragon เช่น admission.test โดยต้องตั้ง DocumentRoot เป็นโฟลเดอร์ public ของแต่ละระบบ และให้ Laragon เพิ่มชื่อโดเมนใน hosts ก่อนใช้งาน จากนั้นตั้ง APP_URL ให้ตรงกับโดเมน

ถ้าจะใช้ PHP development server หลายตัว ให้ใช้คนละพอร์ต เช่น admission ที่ 8000 และระบบอื่นที่ 8001, 8002 โดยตั้ง public directory และ router ให้ตรงกับโครงการนั้น

การปรับครั้งนี้แก้เฉพาะ admission ไม่ได้เปลี่ยนโค้ดหรือฐานข้อมูลของ Cknw และ SGS
