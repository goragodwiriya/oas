# OAS

OAS (Online Accounting System) คือระบบหลังบ้านแบบเว็บสำหรับจัดการลูกค้า สินค้าคงคลัง และเอกสารซื้อขายในที่เดียว ใช้ PHP + Kotchasan/GCMS ฝั่งเซิร์ฟเวอร์ และ Now.js เป็น SPA สำหรับหน้าใช้งาน

แจกฟรีภายใต้สัญญาอนุญาต MIT นำไปใช้งานจริงหรือต่อยอดเป็นระบบขาย ระบบสต็อก หรือระบบจัดซื้อได้

## จุดเด่นของระบบ

- ลูกค้าและผู้ขาย สินค้า หน่วยขาย หมวดหมู่ สต็อก สมุดบัญชีสินค้า และต้นทุนแบบ FIFO
- เอกสารซื้อขาย พิมพ์ หรือส่งออกได้ ชนิดเอกสารมาจากแม่แบบในฐานข้อมูล
- ระบบสมาชิก สิทธิ์ผู้ใช้ ภาษา อีเมล API และการแจ้งเตือนผ่าน LINE, Telegram, SMS
- ติดตั้งและปรับรุ่นผ่านเว็บในโฟลเดอร์ `install/`
- ไฟล์ของ Now.js build มาแล้วใน `Now/dist/` จึงใช้งานได้ทันที

## เอกสารที่ติดมากับระบบ

| รหัส | เอกสาร | ฝั่ง | ผลกับสต็อก |
| --- | --- | --- | --- |
| `PO` | ใบสั่งซื้อ | ซื้อ | ไม่มี |
| `IN` | ใบรับสินค้า | ซื้อ | รับเข้า |
| `QUO` | ใบเสนอราคา | ขาย | ไม่มี |
| `OUT` | ใบเสร็จรับเงิน | ขาย | ตัดออก |
| `RET` | ใบคืนสินค้าจากลูกค้า | ขาย | รับเข้า |

## Tech Stack

| Layer | รายละเอียด |
| --- | --- |
| Frontend | Now.js SPA, route หลักอยู่ใน `js/main.js` และ `modules/inventory/admin.js` |
| Backend | PHP + Kotchasan + GCMS |
| Database | MySQL / MariaDB ผ่าน PDO MySQL |
| Entry points | `index.php`, `api.php`, `export.php`, `line/webhook.php`, `telegram/webhook.php` |

## โมดูล

- `modules/inventory` ลูกค้า ผู้ขาย สินค้า สต็อก ต้นทุน เอกสารซื้อขาย และ dashboard
- `modules/index` สมาชิก สิทธิ์ และการตั้งค่าระบบ
- `modules/export` หน้าพิมพ์เอกสารและส่งออกไฟล์ ใช้ร่วมกันทุกโมดูล
- `modules/download` อัปโหลดและดาวน์โหลดไฟล์
- `modules/timeline` เชื่อมกับ Hub ภายนอก

## ความต้องการของระบบ

- PHP `7.4` ขึ้นไป พร้อม PDO MySQL, mbstring, zlib, JSON, XML, OpenSSL, GD, cURL
- MySQL หรือ MariaDB
- สิทธิ์เขียนโฟลเดอร์ `datas/` และ `settings/`
- Node.js เฉพาะงานพัฒนา frontend

## ติดตั้ง

1. คัดลอกโปรเจ็กต์ไปไว้ใน web root ของ Apache หรือ Nginx
2. ตรวจสอบสิทธิ์เขียนของโฟลเดอร์ `datas/` และ `settings/`
3. เปิดหน้า `install/` ผ่านเบราว์เซอร์ แล้วกรอกข้อมูลฐานข้อมูลและผู้ดูแลระบบ
4. ติดตั้งเสร็จแล้วลบโฟลเดอร์ `install/`

## ปรับรุ่น

1. สำรองฐานข้อมูล และโฟลเดอร์ `datas/` กับ `settings/`
2. อัปโหลดไฟล์รุ่นใหม่ทับ รวม `install/`
3. เปิด `install/` เข้าระบบด้วยผู้ดูแลสูงสุด แล้วลบ `install/`

## โครงสร้างโปรเจ็กต์

```text
index.php           หน้าหลักของ SPA
js/main.js          ตั้งค่า Now.js, auth, i18n และ router
api.php             จุดเข้า API
export.php          จุดเข้าหน้าพิมพ์และส่งออก
install/            ติดตั้งและปรับรุ่นผ่านเว็บ
modules/            โมดูลของระบบ
templates/          HTML templates ของหน้าใช้งาน
settings/           ค่ากำหนดของไซต์ (สร้างตอนติดตั้ง)
datas/              ไฟล์อัปโหลด แคช และ log
Gcms/               ส่วนขยายที่ใช้ร่วมกันหลายโปรเจ็ค
Kotchasan/ Now/     เฟรมเวิร์ก แก้ที่ adminframework แล้วกระจายมา ไม่แก้ที่นี่
```

## เว็บเซิร์ฟเวอร์

Router ทำงานแบบ `history` route ที่ไม่ใช่ไฟล์จริง เช่น `/inventory-orders` ต้องส่งไปที่ `index.php` และ `/api/...` ส่งไปที่ `api.php`
Apache ใช้กฎใน [.htaccess](.htaccess) ได้เลย ส่วน Nginx ต้องแปลงกฎเอง รวมกฎที่ปิด `datas/` ไม่ให้เปิดแคช log และรันสคริปต์

## สำหรับผู้พัฒนา

```bash
npm run dev                                   # vite
php modules/inventory/tests/run.php           # สต็อก ต้นทุน และเอกสาร (สร้างฐานทดสอบเองแล้วลบเมื่อจบ)
php install/cli-testsecurity.php              # ชุดอื่นอยู่ที่ install/cli-test*.php
```

Now.js แก้และ build ที่ [adminframework](https://github.com/goragodwiriya/adminframework) แล้วกระจายมาพร้อม `Now/`

## Security Checklist หลังติดตั้ง

- ลบโฟลเดอร์ `install/`
- `DEBUG` ใน `load.php` ต้องเป็น `0` (ค่าเริ่มต้น)
- ตั้งค่าอีเมลและ API secrets ให้ตรงกับสภาพแวดล้อมจริง
- สำรองฐานข้อมูล `datas/` และ `settings/` สม่ำเสมอ

## License

โปรเจ็กต์นี้ใช้สัญญาอนุญาตแบบ MIT ดูรายละเอียดได้ที่ [LICENSE](LICENSE)
