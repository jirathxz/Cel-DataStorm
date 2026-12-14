# ระบบสิทธิ์ ความปลอดภัย และ Audit Log (RBAC & Security)

## 1. บทบาทผู้ใช้งาน (Role-Based Access Control)

| ความสามารถ | Admin | Member |
| --- | :---: | :---: |
| ดู Dashboard, กราฟ YoY, รายงาน PDF / CSV / Excel | ✅ | ✅ |
| แก้ไขตัวเลขในรายการที่ผูกกับ `@user` ของตนเอง | ✅ | ✅ |
| แก้ไขตัวเลขในรายการของผู้อื่น | ✅ | ❌ |
| แก้ไขตัวเลขในเดือนที่ถูกล็อกปิดยอดแล้ว | ✅ (Bypass) | ❌ |
| ตั้งค่าพื้นที่ทำงาน, ล็อกเดือน, จัดการบริการ, KPI, สูตร | ✅ | ❌ |
| จัดการผู้ใช้ (เปลี่ยน Role / ระงับบัญชี / รีเซ็ตรหัสผ่าน) | ✅ | ❌ |
| ดู Audit Log และจัดการสถานะ Feedback | ✅ | ❌ |

## 2. การล็อกปิดยอดรายเดือน (Month Lock)
- Admin สามารถล็อก/ปลดล็อกแต่ละเดือนของแต่ละปี พ.ศ. ได้ใน **การตั้งค่า → 2. จัดการรายการ & ล็อกเดือน**
- เมื่อล็อกแล้ว Member จะเห็นช่องกรอกเป็น `readonly` และฝั่ง Server (`StatsService`) จะปฏิเสธคำขอแก้ไขในเดือนนั้นทันที

## 3. ความปลอดภัยระดับ Enterprise
- **Password Hashing:** `Argon2id` / `bcrypt` พร้อม Auto-rehash และ Timing-attack dummy verify
- **Brute-Force Protection:** ล็อกบัญชี 15 นาทีเมื่อกรอกผิด 5 ครั้ง (รีเซ็ตตัวนับอัตโนมัติหลังพ้นโทษ) + Per-IP Rate Limit (15 ครั้ง/15 นาที)
- **Workspace Isolation (IDOR Prevention):** `StatsService` ตรวจสอบ `service_id` กับ `workspace_id` ปัจจุบันก่อนบันทึก/ลบทุกครั้ง
- **CSRF & Headers:** ตรวจ CSRF Token ด้วย `hash_equals` ทุก POST และส่ง `X-Frame-Options: DENY` (ยกเว้น `embed.php` ที่ออกแบบมาเพื่อฝัง iFrame)
