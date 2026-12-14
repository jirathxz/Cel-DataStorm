<?php
/**
 * DATASTORM · คู่มือการใช้งานระบบอย่างละเอียด
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/StatsService.php';
require __DIR__ . '/WorkspaceStore.php';

DataStorm::$base = '../';
Auth::sendSecurityHeaders();
Auth::start();
$auth = new Auth();
$user = $auth->requireLogin('../index.php?auth=login');

$wsStore   = new WorkspaceStore();
$wsAll     = $wsStore->all();
$wsCurrent = $wsStore->current();
$yearBe    = isset($_REQUEST['year']) ? max(2560, min(2600, (int) $_REQUEST['year'])) : StatsService::currentYearBE();
$csrf      = Auth::csrf();
?>
<!doctype html>
<html lang="th" data-theme="dark">
<head>
  <?= DataStorm::head('คู่มือใช้งาน · DATASTORM', ['css' => 'dist/datastorm.css']) ?>
  <style>
    .ds-guide-layout {
      display: grid;
      grid-template-columns: 220px minmax(0, 1fr);
      gap: 1.25rem;
      align-items: start;
    }
    .ds-guide-toc {
      position: sticky;
      top: 4.5rem;
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
      padding: 0.85rem;
      background: var(--ds-surface-1);
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-radius-lg);
    }
    .ds-guide-toc__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.2rem 0.45rem 0.55rem;
      margin-bottom: 0.25rem;
      border-bottom: 1px solid var(--ds-border);
    }
    .ds-guide-toc__link {
      display: flex;
      align-items: center;
      gap: 0.6rem;
      padding: 0.5rem 0.6rem;
      border-radius: var(--ds-radius-md);
      font-size: var(--ds-text-xs);
      font-weight: 500;
      color: var(--ds-muted-foreground);
      text-decoration: none;
      transition: background 140ms ease, color 140ms ease, transform 140ms ease;
    }
    .ds-guide-toc__step {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 1.45rem;
      height: 1.45rem;
      border-radius: var(--ds-radius-sm);
      background: var(--ds-surface-2);
      border: 1px solid var(--ds-border);
      font-family: var(--ds-font-mono);
      font-size: 0.68rem;
      font-weight: 700;
      color: var(--ds-muted-foreground);
      flex: none;
      transition: background 140ms ease, color 140ms ease, border-color 140ms ease;
    }
    .ds-guide-toc__text {
      flex: 1;
      min-width: 0;
      line-height: 1.35;
    }
    .ds-guide-toc__link:hover {
      background: var(--ds-surface-2);
      color: var(--ds-foreground);
      transform: translateX(2px);
    }
    .ds-guide-toc__link.is-active {
      background: var(--ds-foreground);
      color: var(--ds-background);
      font-weight: 600;
    }
    .ds-guide-toc__link.is-active .ds-guide-toc__step {
      background: var(--ds-background);
      color: var(--ds-foreground);
      border-color: var(--ds-background);
    }
    .ds-guide-sec {
      scroll-margin-top: 4.5rem;
    }
    .ds-guide-steps {
      margin: 0;
      padding-left: 1.25rem;
      display: flex;
      flex-direction: column;
      gap: 0.45rem;
      font-size: var(--ds-text-sm);
      color: var(--ds-foreground);
      line-height: 1.6;
    }
    .ds-guide-code {
      font-family: var(--ds-font-mono);
      font-size: var(--ds-text-xs);
      padding: 0.15rem 0.4rem;
      border-radius: var(--ds-radius-sm);
      background: var(--ds-surface-2);
      border: 1px solid var(--ds-border);
    }
    .ds-guide-grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.85rem;
    }
    .ds-guide-box {
      padding: 0.85rem 1rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-surface-2);
      border: 1px solid var(--ds-border);
    }
    .ds-guide-fig {
      margin: 0.9rem 0 0;
      padding: 0.5rem;
      border-radius: var(--ds-radius-lg);
      background: var(--ds-surface-2);
      border: 1px solid var(--ds-border);
    }
    .ds-guide-fig img {
      display: block;
      width: 100%;
      max-width: 540px;
      margin-inline: auto;
      aspect-ratio: 16 / 9;
      object-fit: contain;
      background: var(--ds-background);
      border-radius: var(--ds-radius-md);
      border: 1px solid var(--ds-border);
      cursor: zoom-in;
      transition: transform 160ms ease, opacity 160ms ease;
    }
    .ds-guide-fig img:hover {
      opacity: 0.92;
    }
    .ds-guide-lightbox {
      position: fixed;
      inset: 0;
      z-index: 200;
      background: rgba(0, 0, 0, 0.88);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.75rem;
      padding: 1.25rem;
      overflow-y: auto;
      backdrop-filter: blur(4px);
    }
    .ds-guide-lightbox[hidden] { display: none; }
    .ds-guide-lightbox__wrap {
      width: min(1080px, 94vw);
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      margin: auto;
    }
    .ds-guide-lightbox__img {
      width: 100%;
      max-height: 70vh;
      border-radius: var(--ds-radius-lg);
      border: 1px solid rgba(255, 255, 255, 0.16);
      background: var(--ds-background);
      object-fit: contain;
    }
    .ds-guide-lightbox__bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      color: #f4f4f5;
      font-size: var(--ds-text-sm);
    }
    .ds-guide-lightbox__callouts {
      width: 100%;
    }
    .ds-guide-fig figcaption {
      margin-top: 0.5rem;
      padding: 0 0.25rem;
      font-size: var(--ds-text-xs);
      color: var(--ds-muted-foreground);
      text-align: center;
    }
    .ds-guide-callouts {
      margin: 0.6rem 0 0;
      padding: 0.65rem 0.85rem;
      list-style: none;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.4rem 1rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-surface-1);
      border: 1px solid var(--ds-border);
      font-size: var(--ds-text-xs);
    }
    .ds-guide-callouts li {
      display: flex;
      align-items: baseline;
      gap: 0.45rem;
      line-height: 1.5;
    }
    .ds-guide-num {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 1.25rem;
      height: 1.25rem;
      border-radius: 9999px;
      background: #ef4444;
      color: #ffffff;
      font-size: 0.7rem;
      font-weight: 700;
      flex: none;
    }
    @media (max-width: 767px) {
      .ds-guide-callouts { grid-template-columns: 1fr; }
    }
    @media (max-width: 900px) {
      .ds-guide-layout { grid-template-columns: 1fr; }
      .ds-guide-toc { position: static; }
      .ds-guide-grid-2 { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <div class="ds-ent-shell">
    <?= WorkspaceStore::renderShellHeader($wsAll, $wsCurrent, $user, $csrf, '../') ?>

    <div class="ds-ent-body">
      <?= WorkspaceStore::renderMainSidebar($wsCurrent, 'guide', $yearBe, null, '../') ?>

      <main class="ds-ent-main">
        <div class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-wrap">
          <div>
            <h1 class="ds-text-xl" style="margin:0">คู่มือการใช้งาน DATASTORM</h1>
            <p class="ds-text-sm ds-text-muted" style="margin:0.2rem 0 0">คำแนะนำการใช้งานทุกฟีเจอร์อย่างละเอียด ตั้งแต่เริ่มต้นจนถึงการตั้งค่าสูตรและส่งออกรายงาน</p>
          </div>
          <a class="ds-btn ds-btn--secondary ds-btn--sm" href="../index.php?year=<?= $yearBe ?>"><?= DataStorm::icon('arrow-left', ['size' => 'sm']) ?> กลับหน้าภาพรวม</a>
        </div>

        <div class="ds-guide-layout">
          <nav class="ds-guide-toc" aria-label="สารบัญคู่มือ">
            <div class="ds-guide-toc__head">
              <span class="ds-text-xs" style="font-weight:700;letter-spacing:0.03em">สารบัญคู่มือ</span>
              <span class="ds-owner-pill">7 หมวด</span>
            </div>
            <a class="ds-guide-toc__link is-active" href="#g-workspace"><span class="ds-guide-toc__step">01</span><span class="ds-guide-toc__text">พื้นที่ทำงาน (Workspace)</span></a>
            <a class="ds-guide-toc__link" href="#g-dashboard"><span class="ds-guide-toc__step">02</span><span class="ds-guide-toc__text">ภาพรวมสถิติ &amp; เทียบข้ามปี</span></a>
            <a class="ds-guide-toc__link" href="#g-monthly"><span class="ds-guide-toc__step">03</span><span class="ds-guide-toc__text">บันทึกสถิติ &amp; ตาราง 12 เดือน</span></a>
            <a class="ds-guide-toc__link" href="#g-formulas"><span class="ds-guide-toc__step">04</span><span class="ds-guide-toc__text">สูตรคำนวณแบบ Excel</span></a>
            <a class="ds-guide-toc__link" href="#g-export"><span class="ds-guide-toc__step">05</span><span class="ds-guide-toc__text">ส่งออกรายงาน &amp; สร้าง iFrame</span></a>
            <a class="ds-guide-toc__link" href="#g-settings"><span class="ds-guide-toc__step">06</span><span class="ds-guide-toc__text">ตั้งค่า สิทธิ์ผู้ใช้ &amp; ล็อกเดือน</span></a>
            <a class="ds-guide-toc__link" href="#g-deadline"><span class="ds-guide-toc__step">07</span><span class="ds-guide-toc__text">วันปิดรับ &amp; กล่องแจ้งเตือน</span></a>
          </nav>

          <div class="ds-stack" style="gap:1rem;min-width:0">
            <!-- 1. Workspace -->
            <section class="ds-bento-card ds-guide-sec" id="g-workspace">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">1. พื้นที่ทำงาน (Workspace)</h2>
                <span class="ds-owner-pill">เริ่มต้นใช้งาน</span>
              </div>
              <p class="ds-text-sm ds-text-muted" style="margin:0 0 0.75rem">
                ระบบรองรับการแยกสถิติออกเป็นหลายพื้นที่ทำงาน (เช่น <strong>สถิติ ITA E-Service</strong>, สถิติร้านค้า, สถิติโครงการ) โดยข้อมูลและตั้งค่าของแต่ละพื้นที่ทำงานจะแยกอิสระจากกัน
              </p>
              <ol class="ds-guide-steps">
                <li><strong>สลับพื้นที่ทำงาน:</strong> คลิกปุ่มชื่อพื้นที่ทำงานถัดจากโลโก้ <strong>DATASTORM</strong> บนแถบด้านบน แล้วเลือกพื้นที่ทำงานที่ต้องการ</li>
                <li><strong>สร้างพื้นที่ทำงานใหม่:</strong> ในเมนูเลือกพื้นที่ทำงาน เลือกรายการล่างสุด <strong>+ สร้างพื้นที่ทำงานใหม่</strong> กรอกชื่อและคำอธิบาย</li>
                <li><strong>นำเข้าข้อมูลเริ่มต้นอัตโนมัติ:</strong> ขณะสร้างพื้นที่ทำงาน สามารถแนบไฟล์ <span class="ds-guide-code">.xlsx</span>, <span class="ds-guide-code">.csv</span>, <span class="ds-guide-code">.tsv</span>, <span class="ds-guide-code">.ods</span> หรือ <span class="ds-guide-code">.json</span> และระบุปี พ.ศ. เพื่อให้ระบบสร้างรายการบริการและนำเข้าตัวเลขทั้งปีให้อัตโนมัติ</li>
              </ol>
            </section>

            <!-- 2. Dashboard -->
            <section class="ds-bento-card ds-guide-sec" id="g-dashboard">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">2. ภาพรวมสถิติ (Dashboard) และเทียบข้ามปี</h2>
                <span class="ds-owner-pill">วิเคราะห์ข้อมูล</span>
              </div>
              <div class="ds-guide-grid-2">
                <div class="ds-guide-box">
                  <strong class="ds-text-sm">การ์ดสรุปการใช้งานและปีงบประมาณ</strong>
                  <p class="ds-text-xs ds-text-muted" style="margin:0.35rem 0 0">
                    แสดงยอดรวมทั้งปีปฏิทิน (ม.ค.–ธ.ค.), ยอดเดือนที่โฟกัส, ยอดรวม<strong>ปีงบประมาณไทย</strong> (ต.ค.–ธ.ค. ปีก่อน + ม.ค.–ก.ย. ปีนี้) และแถบความคืบหน้าการกรอกข้อมูล (ไม่นับซ้ำแถวที่เป็นสูตรคำนวณ)
                  </p>
                </div>
                <div class="ds-guide-box">
                  <strong class="ds-text-sm">กราฟแนวโน้มและเทียบปีก่อน</strong>
                  <p class="ds-text-xs ds-text-muted" style="margin:0.35rem 0 0">
                    เลือกเปลี่ยนรูปแบบกราฟได้ทันที (แท่งแนวตั้ง, เส้น, พื้นที่, แท่งแนวนอน, โดนัท) และกดปุ่ม <strong>เทียบปีก่อน</strong> เพื่อเปรียบเทียบข้อมูล 2 ปีคู่กัน โดยสามารถเลือกปีทั้ง 2 ฝั่งบนหัวการ์ดกราฟได้เอง
                  </p>
                </div>
                <div class="ds-guide-box">
                  <strong class="ds-text-sm">ความคืบหน้ารายผู้รับผิดชอบ</strong>
                  <p class="ds-text-xs ds-text-muted" style="margin:0.35rem 0 0">
                    แสดงสัดส่วนรายการที่กรอกแล้วต่อรายการทั้งหมดของเจ้าหน้าที่แต่ละคน คลิกที่ชื่อเพื่อกระโดดไปหน้ากรอกข้อมูลของคนนั้นได้ทันที
                  </p>
                </div>
                <div class="ds-guide-box">
                  <strong class="ds-text-sm">5 อันดับสูงสุดและเป้าหมาย KPI</strong>
                  <p class="ds-text-xs ds-text-muted" style="margin:0.35rem 0 0">
                    แสดงอันดับบริการที่มีผู้ใช้งานสูงสุด พร้อมป้าย <strong>เป้า %</strong> หากมีการกำหนดเป้าหมาย KPI ประจำปีไว้ในหน้าตั้งค่า
                  </p>
                </div>
              </div>
              <figure class="ds-guide-fig">
                <img src="../assets/guide/01-dashboard.png" alt="หน้าจอภาพรวมสถิติและกราฟเทียบข้ามปี DATASTORM" loading="lazy">
                <figcaption>ภาพที่ 1: หน้าภาพรวมสถิติ (Dashboard) การ์ดสรุปยอด และกราฟแท่งคู่เทียบข้ามปี</figcaption>
                <ol class="ds-guide-callouts">
                  <li><span class="ds-guide-num">1</span><span><strong>ตัวเลือกพื้นที่ทำงาน:</strong> สลับระหว่างพื้นที่ทำงาน หรือกดสร้างพื้นที่ทำงานใหม่</span></li>
                  <li><span class="ds-guide-num">2</span><span><strong>ตัวกรอง &amp; ส่งออก:</strong> เลือกปี/เดือน, ส่งออก PDF / CSV / Excel และเปิดโหมดเทียบปีก่อน</span></li>
                  <li><span class="ds-guide-num">3</span><span><strong>การ์ดสรุปยอด (สีดำ):</strong> ยอดสะสมทั้งปี, ยอดเดือนที่โฟกัส, ปีงบประมาณ และความคืบหน้า</span></li>
                  <li><span class="ds-guide-num">4</span><span><strong>กราฟเทียบข้ามปี:</strong> เลือกปีได้ทั้ง 2 ฝั่งพร้อมสลับรูปแบบกราฟ (แท่ง, เส้น, พื้นที่, โดนัท)</span></li>
                </ol>
              </figure>
            </section>

            <!-- 3. Monthly & Grid -->
            <section class="ds-bento-card ds-guide-sec" id="g-monthly">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">3. บันทึกสถิติรายเดือน และตาราง 12 เดือน</h2>
                <span class="ds-owner-pill">กรอกข้อมูล</span>
              </div>
              <ol class="ds-guide-steps">
                <li><strong>โหมดรายการที่ต้องกรอก (To-Do):</strong> แบ่งกลุ่มตามผู้รับผิดชอบ การ์ดสีแดงเครื่องหมาย <strong>*</strong> คือรายการที่ยังไม่ได้กรอก การ์ดสีเขียวคือกรอกแล้ว กด <strong>Enter</strong> เพื่อเลื่อนไปช่องถัดไปได้อย่างรวดเร็ว</li>
                <li><strong>คำนวณด่วนในช่องกรอก (<span class="ds-guide-code">fx</span>):</strong> กดปุ่ม <span class="ds-guide-code">fx</span> ข้างช่องกรอกเพื่อพิมพ์สูตรบวกลบคูณหาร เช่น <span class="ds-guide-code">=120+85</span> หรือ <span class="ds-guide-code">=SUM(10,20,30)</span> ระบบจะคำนวณผลลัพธ์ก่อนบันทึกให้อัตโนมัติ</li>
                <li><strong>แจ้งเตือนความผิดปกติ (±50%):</strong> ระบบจะเทียบยอดกับเดือนก่อนหน้า (รวมถึงเดือน ม.ค. ที่เทียบกับ ธ.ค. ปีก่อน) และขึ้นเตือนทันทีหากตัวเลขสูงหรือต่ำกว่าเดือนก่อนเกิน 50%</li>
                <li><strong>ลบค่าที่กรอกผิดกลับเป็นว่าง:</strong> ลบตัวเลขในช่องให้ว่างแล้วกดบันทึก ระบบจะล้างค่าเดิมในฐานข้อมูลกลับเป็นสถานะ "รอลงข้อมูล"</li>
                <li><strong>โหมดตาราง 12 เดือน (Grid):</strong> แก้ไขข้อมูลทั้ง 12 เดือนพร้อมกันในหน้าเดียว แถวที่กรอกครบ 12 เดือนจะขึ้นไฮไลต์สีเขียว และคอลัมน์สรุปฝั่งขวาจะคำนวณสดทันที</li>
                <li><strong>สิทธิ์การแก้ไขและการล็อกเดือน:</strong> บัญชีระดับ <strong>Member</strong> จะแก้ไขได้เฉพาะรายการที่ผูกกับชื่อผู้รับผิดชอบของตัวเอง และหากผู้ดูแลระบบล็อกปิดยอดเดือนใดไว้จะดูได้อย่างเดียว</li>
              </ol>
              <div class="ds-guide-grid-2" style="margin-top:0.25rem">
                <figure class="ds-guide-fig">
                  <img src="../assets/guide/02-monthly-todo.png" alt="โหมดรายการที่ต้องกรอก DATASTORM" loading="lazy">
                  <figcaption>ภาพที่ 2: โหมดรายการที่ต้องกรอก (To-Do)</figcaption>
                  <ol class="ds-guide-callouts" style="grid-template-columns:1fr">
                    <li><span class="ds-guide-num">1</span><span><strong>สลับโหมด &amp; เพิ่มรายการ:</strong> สลับ To-Do / ตาราง 12 เดือน, เพิ่มบริการใหม่ และส่งออกรายงาน</span></li>
                    <li><span class="ds-guide-num">2</span><span><strong>ค้นหา &amp; กรองสถานะ:</strong> กรองตามปี, เดือน, ผู้รับผิดชอบ, ยังไม่ได้กรอก หรือกรอกแล้ว</span></li>
                    <li><span class="ds-guide-num">3</span><span><strong>การ์ดกรอกข้อมูล:</strong> สีแดง * = รอลงข้อมูล, สีเขียว = กรอกแล้ว, กด <span class="ds-guide-code">fx</span> เพื่อคำนวณสูตร</span></li>
                    <li><span class="ds-guide-num">4</span><span><strong>แถบบันทึกด้านล่าง:</strong> แสดงจำนวนที่แก้ไขค้างไว้และปุ่มบันทึกสถิติประจำเดือน</span></li>
                  </ol>
                </figure>
                <figure class="ds-guide-fig">
                  <img src="../assets/guide/03-monthly-grid.png" alt="โหมดตาราง 12 เดือน DATASTORM" loading="lazy">
                  <figcaption>ภาพที่ 3: โหมดตาราง 12 เดือน (Grid)</figcaption>
                  <ol class="ds-guide-callouts" style="grid-template-columns:1fr">
                    <li><span class="ds-guide-num">1</span><span><strong>คอลัมน์รายการ (Sticky):</strong> แสดงลำดับแถว ชื่อรายการ และผู้รับผิดชอบ ตรึงอยู่ด้านซ้ายเสมอ</span></li>
                    <li><span class="ds-guide-num">2</span><span><strong>ช่องกรอกรายเดือน A–L:</strong> กรอกตัวเลขทั้ง 12 เดือน (แถวสูตรจะคำนวณให้อัตโนมัติ)</span></li>
                    <li><span class="ds-guide-num">3</span><span><strong>คอลัมน์สูตรสรุป M, N, O:</strong> คำนวณผลรวม ปีงบประมาณ และค่าเฉลี่ยสดทันทีที่พิมพ์</span></li>
                  </ol>
                </figure>
              </div>
            </section>

            <!-- 4. Formulas -->
            <section class="ds-bento-card ds-guide-sec" id="g-formulas">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">4. สูตรคำนวณแบบ Excel (แถวและคอลัมน์)</h2>
                <span class="ds-owner-pill">คำนวณอัตโนมัติ</span>
              </div>
              <p class="ds-text-sm ds-text-muted" style="margin:0 0 0.75rem">
                ตั้งค่าได้ที่ <strong>การตั้งค่า → สถิติ → ตารางและสูตรคำนวณ</strong> รองรับฟังก์ชัน <span class="ds-guide-code">SUM</span>, <span class="ds-guide-code">AVERAGE</span>, <span class="ds-guide-code">MIN</span>, <span class="ds-guide-code">MAX</span>, <span class="ds-guide-code">COUNT</span> และซ้อนฟังก์ชันได้
              </p>
              <div class="ds-table-wrap">
                <table class="ds-table">
                  <thead>
                    <tr><th>ประเภทสูตร</th><th>ตัวแปรที่ใช้ได้</th><th>ตัวอย่างสูตร</th><th>ความหมาย</th></tr>
                  </thead>
                  <tbody>
                    <tr>
                      <td><strong>สูตรคอลัมน์ (M, N, O...)</strong></td>
                      <td><span class="ds-guide-code">A</span>–<span class="ds-guide-code">L</span> (ม.ค.–ธ.ค.), <span class="ds-guide-code">@</span> (แถวปัจจุบัน), <span class="ds-guide-code">PREV_Q4</span></td>
                      <td><span class="ds-guide-code">=PREV_Q4+SUM(A@:I@)</span></td>
                      <td>รวมยอดปีงบประมาณ (ต.ค.–ธ.ค. ปีก่อน + ม.ค.–ก.ย. ปีนี้)</td>
                    </tr>
                    <tr>
                      <td><strong>สูตรอ้างอิงข้ามคอลัมน์</strong></td>
                      <td><span class="ds-guide-code">M@</span>, <span class="ds-guide-code">N@</span></td>
                      <td><span class="ds-guide-code">=M@/12</span></td>
                      <td>นำผลรวมคอลัมน์ M ของแถวปัจจุบันมาหาร 12</td>
                    </tr>
                    <tr>
                      <td><strong>สูตรแถว (Row Formula)</strong></td>
                      <td><span class="ds-guide-code">@1</span>, <span class="ds-guide-code">@2</span> (แถวที่ 1, 2 ในเดือนเดียวกัน)</td>
                      <td><span class="ds-guide-code">=SUM(@1:@5)</span></td>
                      <td>ให้แถวผลรวมบวกค่าจากแถวที่ 1 ถึง 5 ของแต่ละเดือนอัตโนมัติ</td>
                    </tr>
                    <tr>
                      <td><strong>สูตรเจาะจงเซลล์</strong></td>
                      <td><span class="ds-guide-code">A1</span>, <span class="ds-guide-code">C2</span></td>
                      <td><span class="ds-guide-code">=SUM(A1, MAX(B1:C1))</span></td>
                      <td>รองรับสูตรซ้อนฟังก์ชันทั้งฝั่ง Server และตาราง 12 เดือน</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <figure class="ds-guide-fig">
                <img src="../assets/guide/01-dashboard.png" alt="หน้าจอภาพรวมสถิติและกราฟเทียบข้ามปี DATASTORM" loading="lazy">
                <figcaption>ภาพที่ 1: หน้าภาพรวมสถิติ (Dashboard) การ์ดสรุปยอด และกราฟแท่งคู่เทียบข้ามปี</figcaption>
                <ol class="ds-guide-callouts">
                  <li><span class="ds-guide-num">1</span><span><strong>ตัวเลือกพื้นที่ทำงาน:</strong> สลับระหว่างพื้นที่ทำงาน หรือกดสร้างพื้นที่ทำงานใหม่</span></li>
                  <li><span class="ds-guide-num">2</span><span><strong>ตัวกรอง &amp; ส่งออก:</strong> เลือกปี/เดือน, ส่งออก PDF / CSV / Excel และเปิดโหมดเทียบปีก่อน</span></li>
                  <li><span class="ds-guide-num">3</span><span><strong>การ์ดสรุปยอด (สีดำ):</strong> ยอดสะสมทั้งปี, ยอดเดือนที่โฟกัส, ปีงบประมาณ และความคืบหน้า</span></li>
                  <li><span class="ds-guide-num">4</span><span><strong>กราฟเทียบข้ามปี:</strong> เลือกปีได้ทั้ง 2 ฝั่งพร้อมสลับรูปแบบกราฟ (แท่ง, เส้น, พื้นที่, โดนัท)</span></li>
                </ol>
              </figure>
            </section>

            <!-- 5. Export & iFrame -->
            <section class="ds-bento-card ds-guide-sec" id="g-export">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">5. ส่งออกรายงาน (PDF / CSV / Excel) และสร้าง iFrame</h2>
                <span class="ds-owner-pill">รายงาน &amp; แชร์</span>
              </div>
              <div class="ds-guide-grid-2">
                <div class="ds-guide-box">
                  <strong class="ds-text-sm">ส่งออก PDF</strong>
                  <p class="ds-text-xs ds-text-muted" style="margin:0.35rem 0 0">
                    พื้นที่ทำงานหลัก ITA E-Service จะจัดหน้าขนาด A4 แนวนอนตามแบบฟอร์มราชการ (เลือกพิมพ์ครบปีงบประมาณ 12 หน้า หรือเฉพาะเดือนเดียวได้) ส่วนพื้นที่ทำงานอื่นจะสร้างตารางรายงานตามรายการจริงของพื้นที่ทำงานนั้น
                  </p>
                </div>
                <div class="ds-guide-box">
                  <strong class="ds-text-sm">ส่งออก CSV และ Excel (.xlsx)</strong>
                  <p class="ds-text-xs ds-text-muted" style="margin:0.35rem 0 0">
                    ไฟล์ <strong>CSV</strong> รองรับภาษาไทย UTF-8 BOM เปิดใน Excel ได้ทันที ส่วนปุ่ม <strong>ส่งออก Excel</strong> จะสร้างไฟล์ <span class="ds-guide-code">.xlsx</span> แท้ 2 แท็บ (สถิติ 12 เดือน + เทียบข้ามปี YoY &amp; KPI) พร้อมสูตร Excel จริง
                  </p>
                </div>
              </div>
              <p class="ds-text-sm ds-text-muted" style="margin:0.75rem 0 0">
                <strong>สร้าง iFrame:</strong> เข้าเมนู <strong>สร้าง iFrame</strong> เพื่อปรับแต่งธีม (สว่าง/มืด), ปี พ.ศ., รูปแบบกราฟ และส่วนที่ต้องการแสดง แล้วคัดลอกโค้ด HTML ไปฝังในเว็บไซต์หน่วยงานได้ทันที
              </p>
              <figure class="ds-guide-fig">
                <img src="../assets/guide/04-iframe-maker.png" alt="หน้าสร้าง iFrame และตัวอย่างการแสดงผล" loading="lazy">
                <figcaption>ภาพที่ 4: หน้าสร้าง iFrame สำหรับฝังกราฟสถิติลงบนเว็บไซต์ภายนอก</figcaption>
                <ol class="ds-guide-callouts">
                  <li><span class="ds-guide-num">1</span><span><strong>แผงตั้งค่า (Config):</strong> เลือกพื้นที่ทำงาน, ปี, ธีมสว่าง/มืด, รูปแบบกราฟ และส่วนที่แสดง</span></li>
                  <li><span class="ds-guide-num">2</span><span><strong>ตัวอย่างแสดงผลสด:</strong> ดูหน้าตาของ Widget ก่อนนำไปฝังจริง</span></li>
                  <li><span class="ds-guide-num">3</span><span><strong>คัดลอกโค้ด Embed:</strong> กดคัดลอกแท็ก <span class="ds-guide-code">&lt;iframe&gt;</span> ไปวางในเว็บหน่วยงานได้ทันที</span></li>
                </ol>
              </figure>
            </section>

            <!-- 6. Settings & RBAC -->
            <section class="ds-bento-card ds-guide-sec" id="g-settings">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">6. การตั้งค่า สิทธิ์ผู้ใช้ และการล็อกเดือน (สำหรับ Admin)</h2>
                <span class="ds-owner-pill">ผู้ดูแลระบบ</span>
              </div>
              <ol class="ds-guide-steps">
                <li><strong>ข้อมูลส่วนตัว (ทุกคน):</strong> แก้ไขชื่อที่แสดง อีเมล เปลี่ยนรหัสผ่าน และเลือกธีม/มุมมองเริ่มต้นของหน้าบันทึกสถิติ</li>
                <li><strong>จัดการรายการ &amp; ล็อกเดือน:</strong> แก้ไขชื่อ/หน่วย/ผู้รับผิดชอบของรายการ, กดลูกศร <strong>↑ ↓</strong> จัดลำดับ, เก็บถาวร (Soft-Delete ไม่ลบสถิติเก่า) หรือกู้คืน, และกด<strong>ล็อกปิดยอดรายเดือน</strong>เพื่อกัน Member แก้ไขย้อนหลัง</li>
                <li><strong>จับคู่ผู้รับผิดชอบ (@user):</strong> ผูกชื่อผู้รับผิดชอบในตารางเข้ากับบัญชีผู้ใช้ เพื่อให้ตัวกรอง <strong>เฉพาะงานของฉัน</strong> แสดงงานได้ตรงคนและใช้ควบคุมสิทธิ์การแก้ไขของ Member</li>
                <li><strong>ประวัติการแก้ไข (Audit Log):</strong> ตรวจสอบย้อนหลังได้ว่าใครแก้ไขตัวเลข ล็อกเดือน หรือเปลี่ยนตั้งค่าอะไร เมื่อเวลาใด</li>
                <li><strong>จัดการผู้ใช้ &amp; ข้อเสนอแนะ:</strong> Admin สามารถเปลี่ยนบทบาท (Admin / Member), ระงับบัญชีชั่วคราว, รีเซ็ตรหัสผ่าน และอัปเดตสถานะข้อเสนอแนะที่ผู้ใช้ส่งเข้ามา</li>
              </ol>
              <figure class="ds-guide-fig">
                <img src="../assets/guide/05-settings.png" alt="หน้าการตั้งค่า จัดการรายการบริการ และล็อกปิดยอดรายเดือน" loading="lazy">
                <figcaption>ภาพที่ 5: หน้าการตั้งค่า จัดการพื้นที่ทำงาน ล็อกปิดยอดรายเดือน และจัดการรายการบริการ</figcaption>
                <ol class="ds-guide-callouts">
                  <li><span class="ds-guide-num">1</span><span><strong>แถบเมนูตั้งค่า:</strong> แบ่งหมวด บัญชีของฉัน, สถิติ &amp; พื้นที่ทำงาน และผู้ดูแลระบบ</span></li>
                  <li><span class="ds-guide-num">2</span><span><strong>ข้อมูลพื้นที่ทำงาน &amp; วันปิดรับ:</strong> แก้ไขชื่อ คำอธิบาย และตั้งวันที่ครบกำหนดส่งประจำเดือน</span></li>
                  <li><span class="ds-guide-num">3</span><span><strong>ล็อกปิดยอดรายเดือน:</strong> กดล็อก/ปลดล็อกแต่ละเดือนเพื่อป้องกัน Member แก้ไขย้อนหลัง</span></li>
                  <li><span class="ds-guide-num">4</span><span><strong>จัดการรายการบริการ:</strong> ค้นหา, กด ↑↓ จัดลำดับ, แก้ไขชื่อ/หน่วย/ผู้รับผิดชอบ หรือเก็บถาวร</span></li>
                </ol>
              </figure>
            </section>

            <!-- 7. Deadline & In-App Notification Inbox -->
            <section class="ds-bento-card ds-guide-sec" id="g-deadline">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">7. วันปิดรับข้อมูล และแจ้งเตือนผ่านกล่องข้อความในเว็บ</h2>
                <span class="ds-owner-pill">ติดตามงาน</span>
              </div>
              <ol class="ds-guide-steps">
                <li>เข้าไปที่ <strong>การตั้งค่า → สถิติ → จัดการรายการ &amp; ล็อกเดือน</strong> แล้วกำหนด <strong>วันปิดรับข้อมูลของเดือนถัดไป</strong> (เช่น วันที่ <span class="ds-guide-code">5</span>) และผูกชื่อผู้รับผิดชอบกับบัญชีผู้ใช้ (@user) ในหน้า <strong>ผู้รับผิดชอบและแถว</strong></li>
                <li>เมื่อยังมีรายการค้างกรอก หน้าภาพรวม (Dashboard) จะแสดงแถบแจ้งเตือนจำนวนวันที่เหลือ (หรือเลยกำหนด) พร้อมรายชื่อผู้รับผิดชอบที่ยังกรอกไม่ครบ</li>
                <li>กดปุ่ม <strong>ส่งแจ้งเตือนเข้ากล่องข้อความ</strong> เพื่อส่งข้อความเตือนไปยัง <strong>กล่องข้อความแจ้งเตือน (ไอคอนกระดิ่งบน Header)</strong> ของผู้รับผิดชอบแต่ละคนในเว็บ พร้อมลิงก์กดเข้าไปบันทึกข้อมูลได้ทันที</li>
              </ol>
            </section>
          </div>
        </div>
      </main>
    </div>
    <?= WorkspaceStore::renderFooter() ?>
  </div>
  <?= WorkspaceStore::renderCreateDialog($csrf, '../index.php') ?>
  <div class="ds-guide-lightbox" id="guide-lightbox" role="dialog" aria-modal="true" aria-label="ดูภาพขนาดเต็ม" hidden>
    <div class="ds-guide-lightbox__wrap">
      <div class="ds-guide-lightbox__bar">
        <strong id="guide-lightbox-cap"></strong>
        <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" id="guide-lightbox-close"><?= DataStorm::icon('x', ['size' => 'sm']) ?> ปิด</button>
      </div>
      <img class="ds-guide-lightbox__img" id="guide-lightbox-img" src="" alt="">
      <div class="ds-guide-lightbox__callouts" id="guide-lightbox-callouts"></div>
    </div>
  </div>
  <script>
    (function () {
      var box = document.getElementById('guide-lightbox');
      var img = document.getElementById('guide-lightbox-img');
      var cap = document.getElementById('guide-lightbox-cap');
      var calloutsHost = document.getElementById('guide-lightbox-callouts');
      var closeBtn = document.getElementById('guide-lightbox-close');
      if (!box || !img) return;
      function closeBox() {
        box.hidden = true;
        img.src = '';
        if (calloutsHost) calloutsHost.innerHTML = '';
      }
      document.querySelectorAll('.ds-guide-fig img').forEach(function (thumb) {
        thumb.title = 'คลิกเพื่อดูภาพขนาดเต็ม';
        thumb.addEventListener('click', function () {
          img.src = thumb.src;
          img.alt = thumb.alt || '';
          var fig = thumb.closest('figure');
          var fc = fig ? fig.querySelector('figcaption') : null;
          if (cap) cap.textContent = fc ? fc.textContent : (thumb.alt || '');
          if (calloutsHost) {
            calloutsHost.innerHTML = '';
            var list = fig ? fig.querySelector('.ds-guide-callouts') : null;
            if (list) {
              var clone = list.cloneNode(true);
              clone.style.gridTemplateColumns = '';
              calloutsHost.appendChild(clone);
            }
          }
          box.hidden = false;
        });
      });
      if (closeBtn) closeBtn.addEventListener('click', closeBox);
      box.addEventListener('click', function (e) { if (e.target === box) closeBox(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) closeBox(); });

      // Scroll-spy active state for TOC
      var tocLinks = Array.prototype.slice.call(document.querySelectorAll('.ds-guide-toc__link'));
      function setActive(id) {
        tocLinks.forEach(function (a) {
          a.classList.toggle('is-active', a.getAttribute('href') === '#' + id);
        });
      }
      tocLinks.forEach(function (a) {
        a.addEventListener('click', function () {
          var id = (a.getAttribute('href') || '').replace('#', '');
          if (id) setActive(id);
        });
      });
      if ('IntersectionObserver' in window) {
        var obs = new IntersectionObserver(function (entries) {
          entries.forEach(function (en) {
            if (en.isIntersecting) setActive(en.target.id);
          });
        }, { rootMargin: '-20% 0px -65% 0px', threshold: 0 });
        document.querySelectorAll('.ds-guide-sec[id]').forEach(function (sec) { obs.observe(sec); });
      }
    })();
  </script>
</body>
</html>
