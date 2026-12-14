# DATASTORM

**ระบบจัดการสถิติและรายงานประจำปีแบบ Multi-Workspace** (Zero-Dependency PHP · MariaDB/MySQL · HTML/CSS/JS)

ออกแบบและพัฒนาเพื่อการบันทึก ตรวจสอบ คำนวณ วิเคราะห์ และส่งออกรายงานสถิติการให้บริการประจำเดือนและประจำปี (รองรับทั้ง **สถิติ ITA E-Service** ของสำนักวิทยบริการและเทคโนโลยีสารสนเทศ มรภ.นครปฐม และพื้นที่ทำงานสถิติอื่น ๆ ไม่จำกัดจำนวน) โดยไม่ต้องพึ่งพา Composer, npm runtime หรือ external framework ใด ๆ

> 📚 **เอกสารฉบับเต็ม (Wiki):** ดูคู่มือเชิงลึกทุกหัวข้อได้ที่ **[GitHub Wiki](https://github.com/jirathxz/Cel-DataStorm/wiki)** หรือโฟลเดอร์ [`docs/wiki/`](docs/wiki/Home.md)

---

## สารบัญ

1. [จุดเด่นและความสามารถหลัก](#จุดเด่นและความสามารถหลัก)
2. [ภาพหน้าจอและคู่มือการใช้งาน](#ภาพหน้าจอและคู่มือการใช้งาน)
3. [ระบบสูตรคำนวณแบบ Excel และ Autocomplete](#ระบบสูตรคำนวณแบบ-excel-และ-autocomplete)
4. [การส่งออกรายงาน (PDF / CSV / Excel .xlsx) และ iFrame](#การส่งออกรายงาน-pdf--csv--excel-xlsx-และ-iframe)
5. [ระบบสิทธิ์ (RBAC) ความปลอดภัย และ Audit Log](#ระบบสิทธิ์-rbac-ความปลอดภัย-และ-audit-log)
6. [โครงสร้างฐานข้อมูล](#โครงสร้างฐานข้อมูล)
7. [โครงสร้างโปรเจกต์](#โครงสร้างโปรเจกต์)
8. [การติดตั้งและการรันใช้งาน](#การติดตั้งและการรันใช้งาน)
9. [การทดสอบ (Testing & Verification)](#การทดสอบ-testing--verification)

---

## จุดเด่นและความสามารถหลัก

### 1. Multi-Workspace Management
- สลับพื้นที่ทำงานได้ทันทีจาก Top Navigation Bar (เช่น `สถิติ ITA E-Service`, `สถิติร้านค้า`, `สถิติโครงการ`)
- **สร้างพื้นที่ทำงานใหม่พร้อมนำเข้าไฟล์อัตโนมัติ** รองรับ `.xlsx`, `.csv`, `.tsv`, `.ods`, `.json` โดยระบบอ่านทุกแถวและซิงก์เข้าฐานข้อมูลตามปี พ.ศ. ที่กำหนด
- แก้ไขชื่อ คำอธิบาย กำหนดวันปิดรับข้อมูลประจำเดือน และลบพื้นที่ทำงาน (ป้องกันการลบพื้นที่ทำงานหลัก `ita-eservice`)

### 2. Bento Dashboard & การวิเคราะห์ข้ามปี (YoY + KPI)
- **การ์ดสรุปยอด (Summary Card):** ยอดสะสมทั้งปีปฏิทิน (ม.ค.–ธ.ค.), ยอดเดือนที่โฟกัส, ยอดรวม **ปีงบประมาณไทย** (ต.ค.–ธ.ค. ปีก่อน + ม.ค.–ก.ย. ปีนี้), จำนวนรายการบริการ และแถบความคืบหน้า (ไม่นับซ้ำแถวสูตร)
- **เทียบข้ามปี (Year-over-Year):** เปิดโหมดเทียบปีก่อน พร้อม **เลือกปีเปรียบเทียบได้เองทั้ง 2 ฝั่ง** แสดงกราฟแท่งคู่ (Grouped Bar) / กราฟเส้นคู่ / กราฟพื้นที่คู่ ตรงตามชนิดกราฟที่เลือก
- **เป้าหมาย KPI รายปี:** กำหนดเป้าหมายต่อปีของแต่ละบริการ แสดง `% บรรลุเป้าหมาย` บน Dashboard และ Top 5
- **ความคืบหน้ารายผู้รับผิดชอบ & ตารางรวม:** คลิกชื่อผู้รับผิดชอบเพื่อข้ามไปกรอกรายการของคนนั้นได้ทันที พร้อมตารางสรุปทุกรายการแบบขยาย/พับได้ที่มีเส้นคั่นคอลัมน์ชัดเจน

### 3. บันทึกสถิติรายเดือน (`monthly.php`) — 2 โหมดการทำงาน
- **โหมดรายการที่ต้องกรอก (To-Do Mode):**
  - แยกกลุ่มตามผู้รับผิดชอบ การ์ดสีแดง (`*`) = รอลงข้อมูล, การ์ดสีเขียว (`✓`) = กรอกแล้ว
  - กด `Enter` เพื่อเลื่อนไปรายการถัดไปอย่างรวดเร็ว
  - ปุ่ม **`fx`** ในช่องกรอก สำหรับพิมพ์สูตรคำนวณด่วน เช่น `=120+85`, `=SUM(10,20)` ก่อนบันทึก
  - **แจ้งเตือนความผิดปกติอัตโนมัติ (±50%):** เทียบกับเดือนก่อนหน้า (รวมถึงเดือน ม.ค. ที่เทียบกับ ธ.ค. ปีก่อน)
  - **ล้างค่ากลับเป็นว่างได้จริง:** ลบตัวเลขในช่องให้ว่างแล้วกดบันทึก ระบบจะลบค่าเก่าใน DB กลับเป็นสถานะรอลงข้อมูล
  - ปุ่ม **บันทึก** จะปรากฏขึ้นเฉพาะเมื่อมีการแก้ไขข้อมูลจริงเท่านั้น
- **โหมดตาราง 12 เดือน (Grid Mode):**
  - แก้ไขข้อมูลทั้ง 12 เดือน (`A`–`L`) ในตารางเดียว คอลัมน์ชื่อรายการตรึงอยู่ซ้ายมือ (Sticky)
  - คอลัมน์สรุปสูตรด้านขวา (`M, N, O...`) คำนวณผลสดแบบเรียลไทม์ทั้งฝั่ง Client JS และ Server PHP (รองรับแม้ขณะที่กรองตามผู้รับผิดชอบอยู่)

### 4. ระบบติดตามวันปิดรับข้อมูล & กล่องข้อความแจ้งเตือนในเว็บ
- กำหนดวันที่ครบกำหนดส่งข้อมูลของเดือนถัดไป (วันที่ 1–28) ต่อ Workspace
- แสดงแถบแจ้งเตือนจำนวนวันที่เหลือ / เลยกำหนด และรายชื่อผู้รับผิดชอบที่ยังกรอกไม่ครบ
- ปุ่ม **ส่งแจ้งเตือนเข้ากล่องข้อความ** ส่งข้อความแจ้งเตือนไปยัง **กล่องข้อความแจ้งเตือน (ไอคอนกระดิ่งบน Header)** ของผู้รับผิดชอบแต่ละคนในเว็บ พร้อมลิงก์กดเข้าไปบันทึกข้อมูลได้ทันที

### 5. คู่มือใช้งานในตัว (`guide.php`)
- มีหน้า **คู่มือใช้งาน** แบ่ง 7 หมวดหลัก พร้อมสารบัญ Scroll-Spy, ภาพประกอบมีกรอบ `[ ]` เลขกำกับ `1, 2, 3...` สัดส่วน 16:9 และคลิกเปิด **Lightbox** ดูภาพขนาดเต็มพร้อมคำอธิบายเลขกำกับได้

---

## ภาพหน้าจอและคู่มือการใช้งาน

| ภาพรวมสถิติและกราฟเทียบข้ามปี (Dashboard) | โหมดรายการที่ต้องกรอก (To-Do Mode) |
| :---: | :---: |
| ![Dashboard](assets/guide/01-dashboard.png) | ![To-Do Mode](assets/guide/02-monthly-todo.png) |

| โหมดตาราง 12 เดือน (12-Month Grid) | ตัวสร้าง iFrame (Embed Maker) | การตั้งค่าและล็อกเดือน (Settings) |
| :---: | :---: | :---: |
| ![Grid Mode](assets/guide/03-monthly-grid.png) | ![iFrame Maker](assets/guide/04-iframe-maker.png) | ![Settings](assets/guide/05-settings.png) |

---

## ระบบสูตรคำนวณแบบ Excel และ Autocomplete

รองรับทั้ง **สูตรระดับคอลัมน์ (`M, N, O...`)** และ **สูตรระดับแถว (Row Formulas)** ประมวลผลตรงกันทั้งฝั่ง PHP (`WorkspaceStore::evalExcelFormula`) และฝั่ง JS (ตาราง 12 เดือน):

- **ตัวแปรที่รองรับ:**
  - `A`–`L`: เดือนมกราคม – ธันวาคม
  - `@`: หมายเลขแถวปัจจุบัน (ในสูตรคอลัมน์) หรือ คอลัมน์เดือนปัจจุบัน (ในสูตรแถว เช่น `@1`)
  - `PREV_Q4`: ยอดรวมไตรมาส 4 ปีก่อน (ต.ค.–ธ.ค.) สำหรับสูตรปีงบประมาณไทย `=PREV_Q4+SUM(A@:I@)`
  - `M@`, `N@`: อ้างอิงผลลัพธ์จากคอลัมน์สรุปก่อนหน้า
- **ฟังก์ชันที่รองรับ:** `SUM()`, `AVERAGE()`, `AVG()`, `MIN()`, `MAX()`, `COUNT()`, `ROUND()` พร้อมการซ้อนฟังก์ชัน (เช่น `=SUM(A1, MAX(B1:C1))`) และการคำนวณลูกโซ่หลายชั้น (fixpoint convergence)
- **Formula Autocomplete:** เด้งแนะนำฟังก์ชันและตัวแปรอัตโนมัติระหว่างพิมพ์ในทุกช่องสูตร กด `Tab` หรือ `Enter` เพื่อเลือกและวางเคอร์เซอร์ในวงเล็บทันที

---

## การส่งออกรายงาน (PDF / CSV / Excel .xlsx) และ iFrame

1. **ส่งออก PDF (`php/export_pdf.php`):**
   - สำหรับ `ita-eservice`: จัดหน้าขนาด A4 แนวนอน (`297mm × 210mm`) ตรงตามแบบฟอร์มราชการ ARIT NPRU (เลือกพิมพ์ครบปีงบประมาณ 12 หน้า ต.ค.–ก.ย. หรือเฉพาะ 1 เดือนได้)
   - สำหรับ Workspace อื่น: สร้างตารางรายงานตามรายการบริการจริงและแถวสูตรของ Workspace นั้นแบบไดนามิก
2. **ส่งออก CSV (`index.php?export=csv`):**
   - เข้ารหัส UTF-8 พร้อม BOM เปิดภาษาไทยใน Excel ได้ทันที คำนวณแถวสูตรครบถ้วนและไม่นับซ้ำในแถวรวมท้ายตาราง
3. **ส่งออก Excel `.xlsx` แท้ (`index.php?export=xlsx` · `php/XlsxExporter.php`):**
   - สร้างไฟล์ OOXML `.xlsx` ด้วย Pure-PHP `ZipArchive` (ไม่ต้องลง library เพิ่ม)
   - ประกอบด้วย 2 แท็บ: **`สถิติ 12 เดือน`** (ใส่สูตร Excel จริง `=SUM(...)`, `=AVERAGE(...)`) และ **`เทียบข้ามปี YoY & KPI`**
4. **สร้าง iFrame (`php/iframe-maker.php` · `php/embed.php`):**
   - ปรับแต่ง Workspace, ปี พ.ศ., ธีม (สว่าง/มืด), รูปแบบกราฟ, การแสดงตัวเลข และคัดลอกโค้ด `<iframe>` ไปฝังในเว็บหน่วยงานได้ทันที

---

## ระบบสิทธิ์ (RBAC) ความปลอดภัย และ Audit Log

- **การยืนยันตัวตน (`php/Auth.php`):**
  - แฮชรหัสผ่านด้วย `Argon2id` / `bcrypt` พร้อม Auto-rehash และ Timing-attack guard
  - ป้องกัน Brute-force: ล็อกบัญชีชั่วคราว 15 นาทีเมื่อกรอกผิด 5 ครั้ง (รีเซ็ตตัวนับอัตโนมัติหลังพ้นโทษ) + Per-IP Sliding Window Rate Limit (15 ครั้ง/15 นาที)
  - ป้องกัน CSRF ทุกฟอร์ม (`hash_equals`), Security Headers (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`), และ Open-Redirect guard
- **RBAC (`admin` vs `member`):**
  - **Admin:** จัดการ Workspace, CRUD รายการบริการ (แก้ไข / จัดลำดับ / Soft-Delete / กู้คืน), ล็อก/ปลดล็อกปิดยอดรายเดือน, จับคู่ `@user`, ตั้งเป้า KPI, ดู Audit Log, จัดการผู้ใช้ (เปลี่ยน Role / ระงับบัญชี / รีเซ็ตรหัสผ่าน) และจัดการ Feedback
  - **Member:** ดู Dashboard และรายงานได้ทั้งหมด แต่แก้ไขตัวเลขได้เฉพาะรายการที่ `owner_name` ผูกกับบัญชีของตนเอง และไม่สามารถแก้ไขเดือนที่ Admin ล็อกปิดยอดแล้ว (บังคับทั้ง UI และ Server)
- **Audit Log (`ita_audit_logs`):** บันทึกทุกการแก้ไขตัวเลข, ล้างค่า, แก้ไข/ซ่อน/กู้คืนบริการ, ล็อกเดือน และจัดการผู้ใช้

---

## โครงสร้างฐานข้อมูล

ระบบสร้างตารางให้อัตโนมัติเมื่อเริ่มต้นทำงาน รองรับทั้ง **MariaDB / MySQL** และ **SQLite**:

| ตาราง | หน้าที่ |
| --- | --- |
| `ds_users` | บัญชีผู้ใช้, รหัสผ่าน, บทบาท (`admin`/`member`), สถานะระงับ (`suspended`), Lockout |
| `ita_services` | รายการบริการแยกตาม `workspace_id`, หน่วยนับ, ผู้รับผิดชอบ, `sort_order`, `active` (Soft-Delete) |
| `ita_monthly_stats` | ตัวเลขสถิติรายเดือน `(service_id, year_be, month)` พร้อมผู้แก้ไขล่าสุดและเวลา |
| `ita_month_locks` | สถานะล็อกปิดยอดรายเดือน `(workspace_id, year_be, month)` |
| `ita_audit_logs` | ประวัติการแก้ไขและการดำเนินการทั้งหมดในแต่ละ Workspace |
| `ita_service_targets` | เป้าหมาย KPI ประจำปีแยกตามบริการและปี พ.ศ. |

---

## โครงสร้างโปรเจกต์

```text
Cel-DataStorm/
├── index.php                  # Dashboard หลัก, Login/Register, CSV/XLSX Export, YoY, Notification Inbox
├── build.sh                   # Build bundle src/ -> dist/
├── run.bat                    # สคริปต์รัน Local Server บน Windows
├── dist/                      # ไฟล์ CSS/JS/Icons ที่ Build แล้ว
├── src/                       # ต้นฉบับ CSS Tokens, Components, Charts, Sheet, JS
├── assets/guide/              # ภาพประกอบคู่มือใช้งาน (16:9 พร้อมกรอบเลขกำกับ)
├── docs/wiki/                 # เอกสาร Wiki ฉบับเต็มของโปรเจกต์
├── php56/                     # เวอร์ชัน Downgrade รองรับ PHP 5.6.33 (พร้อม compat56.php polyfills)
├── modal_app.py               # Deploy Apache + PHP 5.6 + MySQL + phpMyAdmin ขึ้น Modal.com
└── php/
    ├── DataStorm.php          # UI Component & SVG Chart Renderer
    ├── Auth.php               # ระบบสมาชิก, ความปลอดภัย, RBAC, Owner Mapping
    ├── StatsService.php       # บริการสถิติ, CRUD, Month Lock, Audit Log, KPI Targets, CSV
    ├── WorkspaceStore.php     # จัดการ Workspace, Formula Engine, Header/Sidebar/Footer
    ├── XlsxExporter.php       # ตัวสร้างไฟล์ Excel .xlsx พร้อมสูตรจริง (ZipArchive)
    ├── CsvToMysql.php         # ตัวอ่านและซิงก์ไฟล์ .xlsx/.csv/.ods/.json
    ├── monthly.php            # หน้าบันทึกสถิติ (To-Do Mode + 12-Month Grid Mode)
    ├── settings.php           # หน้าตั้งค่า 2 ชั้นเรียงตาม Workflow (Admin + Profile)
    ├── guide.php              # หน้าคู่มือใช้งานพร้อม Lightbox
    ├── feedback.php           # หน้าแจ้งปัญหาและข้อเสนอแนะ
    ├── iframe-maker.php       # หน้าสร้างและปรับแต่งโค้ด Embed
    ├── embed.php              # หน้าแสดงผลกราฟสำหรับฝังใน iFrame
    ├── export_pdf.php         # หน้าส่งออกรายงาน PDF (A4 แนวนอน)
    └── tests/                 # ชุดทดสอบอัตโนมัติ (AuthTest, StatsServiceTest, WorkspaceStoreTest, CsvToMysqlTest)
```

---

## การติดตั้งและการรันใช้งาน

### ข้อกำหนดระบบ
- **PHP 8.1+** (เปิดใช้งาน extension `pdo_mysql` หรือ `pdo_sqlite`, `mbstring`, `zip`)
- **MariaDB 10.6+ / MySQL 8.0+** (หากไม่ได้ตั้งค่า `DB_NAME` ระบบจะสลับไปใช้ SQLite ที่ `php/storage/ita_stats.sqlite` อัตโนมัติ)

### รันใช้งานบน Local (Windows PowerShell)
```powershell
$env:DB_HOST = "127.0.0.1"
$env:DB_PORT = "3306"
$env:DB_USER = "datastorm"
$env:DB_PASS = "datastorm"
$env:DB_NAME = "datastorm"
php -S 127.0.0.1:9090 -t .
```
จากนั้นเปิดเบราว์เซอร์ไปที่ `http://127.0.0.1:9090` (ผู้ใช้ที่สมัครเป็นคนแรกจะได้สิทธิ์ `admin` อัตโนมัติ)

### Build CSS / JS เมื่อมีการแก้ไขไฟล์ใน `src/`
```bash
./build.sh
```

---

## การทดสอบ (Testing & Verification)

```powershell
php php/tests/AuthTest.php            # 40 passed · 0 failed
php php/tests/StatsServiceTest.php    # 28 passed · 0 failed
php php/tests/WorkspaceStoreTest.php  # 32 passed · 0 failed
php php/tests/CsvToMysqlTest.php      # 246 passed · 0 failed
```

---

© 2026 **DATASTORM** ระบบจัดการสถิติ · พัฒนาโดย **jirathx**
