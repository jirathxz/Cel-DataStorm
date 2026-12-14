# การติดตั้งและการตั้งค่าระบบ (Installation & Setup)

## 1. ข้อกำหนดของระบบ
- **PHP 8.1 ขึ้นไป** พร้อม Extension:
  - `pdo_mysql` (สำหรับ MariaDB/MySQL) หรือ `pdo_sqlite` (สำหรับโหมดไฟล์ SQLite)
  - `mbstring` (จัดการข้อความภาษาไทย)
  - `zip` (`ZipArchive` สำหรับสร้างและอ่านไฟล์ `.xlsx`)
- **ฐานข้อมูล:** MariaDB 10.6+ หรือ MySQL 8.0+ (ไม่บังคับ หากไม่กำหนด `DB_NAME` ระบบจะสร้างและใช้ `php/storage/ita_stats.sqlite` อัตโนมัติ)

## 2. ตัวแปรสภาพแวดล้อม (Environment Variables)

| ตัวแปร | ค่าเริ่มต้น | คำอธิบาย |
| --- | --- | --- |
| `DB_NAME` | `""` | ชื่อฐานข้อมูล MariaDB/MySQL (เว้นว่างเพื่อใช้ SQLite) |
| `DB_HOST` | `127.0.0.1` | Host ของฐานข้อมูล |
| `DB_PORT` | `3306` | Port ของฐานข้อมูล |
| `DB_USER` | `root` | ชื่อผู้ใช้ฐานข้อมูล |
| `DB_PASS` | `""` | รหัสผ่านฐานข้อมูล |

## 3. การรันบนเครื่อง Local (Windows PowerShell)

```powershell
$env:DB_HOST = "127.0.0.1"
$env:DB_PORT = "3306"
$env:DB_USER = "datastorm"
$env:DB_PASS = "datastorm"
$env:DB_NAME = "datastorm"
php -S 127.0.0.1:9090 -t .
```

เปิดเบราว์เซอร์ไปที่ `http://127.0.0.1:9090` ผู้ใช้ที่สมัครสมาชิกเป็นคนแรกของระบบจะได้รับสิทธิ์ `admin` โดยอัตโนมัติ

## 4. การ Build ไฟล์ Asset (`src/` → `dist/`)

เมื่อแก้ไขไฟล์ CSS หรือ JS ใน `src/` ให้รันคำสั่งด้านล่างเพื่อรวมไฟล์ไปยัง `dist/datastorm.css` และ `dist/datastorm.js`:

```bash
./build.sh
```

## 5. เวอร์ชัน PHP 5.6.33 (`php56/`)

สำหรับเซิร์ฟเวอร์ที่ใช้ **PHP 5.6.33** สามารถใช้งานโค้ดชุดแยกในโฟลเดอร์ `php56/` ได้ทันที (มี `php/compat56.php` สำหรับ polyfill ฟังก์ชันสมัยใหม่และแปลง syntax ทั้งหมดให้เข้ากับ PHP 5.6):

```powershell
php -S 127.0.0.1:9090 -t php56
```

### Deploy ขึ้น Modal.com (Apache + PHP 5.6 + MySQL + phpMyAdmin)

โปรเจกต์มีไฟล์ `modal_app.py` สำหรับ deploy เวอร์ชัน `php56/` พร้อม Apache, PHP 5.6, MySQL และ phpMyAdmin 4.9.11 (รองรับ Volume เก็บข้อมูลถาวร):

```powershell
modal deploy modal_app.py
```
