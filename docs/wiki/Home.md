# ยินดีต้อนรับสู่ DATASTORM Wiki

**DATASTORM** คือระบบจัดการสถิติและรายงานประจำปีแบบ Multi-Workspace พัฒนาด้วย Pure PHP + MariaDB/MySQL (รองรับ SQLite fallback) และ HTML/CSS/JS แบบ Zero-Dependency

## สารบัญ Wiki

1. **[การติดตั้งและการตั้งค่าระบบ (Installation & Setup)](Installation-and-Setup.md)** — ข้อกำหนดระบบ, การตั้งค่า MariaDB/SQLite, Environment Variables และการ Build
2. **[คู่มือการใช้งานตาม Workflow (User Guide Workflow)](User-Guide-Workflow.md)** — การใช้งานตั้งแต่สร้าง Workspace, บันทึกรายเดือน, ตั้งค่า 8 ขั้นตอน, จนถึงแจ้งเตือนผ่านกล่องข้อความในเว็บ
3. **[คู่มือสูตรคำนวณแบบ Excel (Formula Engine Reference)](Formula-Engine-Reference.md)** — ตัวแปร `A..L`, `@`, `PREV_Q4`, ฟังก์ชันที่รองรับ, การซ้อนฟังก์ชัน และ Formula Autocomplete
4. **[ระบบสิทธิ์ ความปลอดภัย และ Audit Log (RBAC & Security)](RBAC-Security-and-Audit.md)** — บทบาท Admin vs Member, การล็อกปิดยอดรายเดือน, จัดการผู้ใช้ และ Audit Log
5. **[การส่งออกรายงาน และสร้าง iFrame (Export & iFrame)](Export-and-Iframe.md)** — ส่งออก PDF (A4 แนวนอน), CSV (UTF-8 BOM), Excel `.xlsx` พร้อมสูตรจริง และฝัง iFrame
