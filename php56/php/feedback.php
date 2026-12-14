<?php
/**
 * DATASTORM · หน้าแจ้งปัญหาและรับข้อเสนอแนะ (Feedback)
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

const FB_CATEGORIES = [
    'suggestion' => 'ข้อเสนอแนะ',
    'bug'        => 'แจ้งปัญหา / บั๊ก',
    'feature'    => 'ขอเพิ่มความสามารถ',
    'praise'     => 'ความพึงพอใจใช้งาน',
];

const FB_STATUSES = [
    'new'       => 'รอดำเนินการ',
    'reviewing' => 'กำลังตรวจสอบ',
    'resolved'  => 'แก้ไขแล้ว',
];

$fbFile = __DIR__ . '/storage/feedback.json';
$loadFeedback = static function () use ($fbFile) {
    if (!is_file($fbFile)) {
        return [];
    }
    $data = json_decode((string) @file_get_contents($fbFile), true);
    return is_array($data) ? $data : [];
};
$saveFeedback = static function (array $items) use ($fbFile) {
    $dir = dirname($fbFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $tmp = $fbFile . '.tmp.' . bin2hex(random_bytes(4));
    file_put_contents($tmp, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    rename($tmp, $fbFile);
};

$error = null;
$flash = isset($_GET['flash']) ? (string) $_GET['flash'] : null;
$isAdmin = (((isset($user['role']) ? $user['role'] : '')) === 'admin');

if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET')) === 'POST') {
    if (!Auth::verifyCsrf((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } else {
        $action = (string) ((isset($_POST['action']) ? $_POST['action'] : ''));
        if ($action === 'submit_feedback') {
            $cat     = (string) ((isset($_POST['category']) ? $_POST['category'] : 'suggestion'));
            $rating  = max(1, min(5, (int) ((isset($_POST['rating']) ? $_POST['rating'] : 5))));
            $subject = trim((string) ((isset($_POST['subject']) ? $_POST['subject'] : '')));
            $message = trim((string) ((isset($_POST['message']) ? $_POST['message'] : '')));

            if (!array_key_exists($cat, FB_CATEGORIES)) {
                $cat = 'suggestion';
            }
            if (mb_strlen($subject) < 2) {
                $error = 'กรุณาระบุหัวข้ออย่างน้อย 2 ตัวอักษร';
            } elseif (mb_strlen($message) < 5) {
                $error = 'กรุณากรอกรายละเอียดอย่างน้อย 5 ตัวอักษร';
            } else {
                $items = $loadFeedback();
                array_unshift($items, [
                    'id'             => 'fb-' . bin2hex(random_bytes(5)),
                    'workspace_id'   => (string) (isset($wsCurrent['id']) ? $wsCurrent['id'] : ''),
                    'workspace_name' => (string) (isset($wsCurrent['name']) ? $wsCurrent['name'] : 'ทั่วไป'),
                    'user_id'        => (string) $user['id'],
                    'user_name'      => (string) $user['name'],
                    'user_handle'    => Auth::userHandle($user),
                    'category'       => $cat,
                    'rating'         => $rating,
                    'subject'        => $subject,
                    'message'        => $message,
                    'status'         => 'new',
                    'created_at'     => date('Y-m-d H:i'),
                ]);
                $saveFeedback($items);
                header('Location: feedback.php?year=' . $yearBe . '&flash=' . urlencode('ส่งข้อเสนอแนะเรียบร้อยแล้ว ขอบคุณสำหรับความคิดเห็นครับ'));
                exit;
            }
        } elseif ($action === 'update_status' && $isAdmin) {
            $fid = (string) ((isset($_POST['feedback_id']) ? $_POST['feedback_id'] : ''));
            $st  = (string) ((isset($_POST['status']) ? $_POST['status'] : 'new'));
            if ($fid !== '' && array_key_exists($st, FB_STATUSES)) {
                $items = $loadFeedback();
                foreach ($items as &$it) {
                    if (((isset($it['id']) ? $it['id'] : '')) === $fid) {
                        $it['status'] = $st;
                        break;
                    }
                }
                unset($it);
                $saveFeedback($items);
                header('Location: feedback.php?year=' . $yearBe . '&flash=' . urlencode('อัปเดตสถานะเรียบร้อยแล้ว'));
                exit;
            }
        } elseif ($action === 'delete_feedback') {
            $fid = (string) ((isset($_POST['feedback_id']) ? $_POST['feedback_id'] : ''));
            $items = $loadFeedback();
            $filtered = [];
            foreach ($items as $it) {
                $canDel = $isAdmin || ((string) ((isset($it['user_id']) ? $it['user_id'] : '')) === (string) $user['id']);
                if (((isset($it['id']) ? $it['id'] : '')) === $fid && $canDel) {
                    continue;
                }
                $filtered[] = $it;
            }
            $saveFeedback($filtered);
            header('Location: feedback.php?year=' . $yearBe . '&flash=' . urlencode('ลบรายการข้อเสนอแนะแล้ว'));
            exit;
        }
    }
}

$allItems = $loadFeedback();
$totalCnt = count($allItems);
$pendingCnt = 0;
$resolvedCnt = 0;
$ratingSum = 0;
foreach ($allItems as $it) {
    $st = (string) ((isset($it['status']) ? $it['status'] : 'new'));
    if ($st === 'resolved') {
        $resolvedCnt++;
    } else {
        $pendingCnt++;
    }
    $ratingSum += (int) ((isset($it['rating']) ? $it['rating'] : 5));
}
$avgRating = $totalCnt > 0 ? number_format($ratingSum / $totalCnt, 1) : '—';
$csrf = Auth::csrf();
?>
<!doctype html>
<html lang="th" data-theme="dark">
<head>
  <?= DataStorm::head('ข้อเสนอแนะ · DATASTORM', ['css' => 'dist/datastorm.css']) ?>
  <style>
    .fb-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem;
    }
    .fb-chip {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.38rem 0.85rem;
      border-radius: var(--ds-radius-full);
      border: 1px solid var(--ds-border);
      background: var(--ds-surface-2);
      color: var(--ds-muted-foreground);
      font-size: var(--ds-text-xs);
      font-weight: 500;
      cursor: pointer;
      transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
    }
    .fb-chip:hover { color: var(--ds-foreground); }
    .fb-chip.is-active {
      background: var(--ds-primary);
      color: var(--ds-primary-foreground);
      border-color: var(--ds-primary);
    }
    .fb-stars {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
    }
    .fb-star-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 2.15rem;
      height: 2.15rem;
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-radius-full);
      background: var(--ds-surface-2);
      color: var(--ds-muted-foreground);
      cursor: pointer;
      transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
    }
    .fb-star-btn.is-lit {
      background: rgba(245, 158, 11, 0.16);
      border-color: rgba(245, 158, 11, 0.45);
      color: #f59e0b;
    }
    .fb-star-btn.is-lit svg { fill: currentColor; }
    .fb-list {
      display: flex;
      flex-direction: column;
      gap: 0.7rem;
    }
    .fb-item {
      display: flex;
      flex-direction: column;
      gap: 0.55rem;
      padding: 0.95rem 1.05rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-surface-2);
      border: 1px solid var(--ds-border);
    }
    .fb-item[hidden] { display: none; }
    .fb-item__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 0.5rem;
    }
    .fb-pill {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      padding: 0.18rem 0.6rem;
      border-radius: var(--ds-radius-full);
      font-size: 0.72rem;
      font-weight: 500;
      background: var(--ds-surface-3);
      color: var(--ds-foreground);
    }
    .fb-pill--new { background: rgba(239, 68, 68, 0.14); color: #dc2626; }
    [data-theme="dark"] .fb-pill--new { color: #f87171; }
    .fb-pill--reviewing { background: rgba(245, 158, 11, 0.16); color: #d97706; }
    [data-theme="dark"] .fb-pill--reviewing { color: #fbbf24; }
    .fb-pill--resolved { background: rgba(34, 197, 94, 0.16); color: #16a34a; }
    [data-theme="dark"] .fb-pill--resolved { color: #4ade80; }
    .fb-pill--star { background: rgba(245, 158, 11, 0.14); color: #d97706; }
    [data-theme="dark"] .fb-pill--star { color: #fbbf24; }
    .fb-item__msg {
      margin: 0;
      font-size: var(--ds-text-sm);
      color: var(--ds-foreground);
      white-space: pre-wrap;
      line-height: 1.55;
    }
    .fb-item__foot {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 0.5rem;
      padding-top: 0.45rem;
      border-top: 1px solid var(--ds-border);
      font-size: var(--ds-text-xs);
      color: var(--ds-muted-foreground);
    }
    .fb-summary-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.75rem;
    }
    .fb-summary-box {
      padding: 0.85rem 1rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-surface-1);
      border: 1px solid var(--ds-border);
      display: flex;
      flex-direction: column;
      gap: 0.15rem;
    }
    .fb-summary-box__val {
      font-size: var(--ds-text-xl);
      font-weight: 700;
      font-variant-numeric: tabular-nums;
    }
    @media (max-width: 639px) {
      .fb-summary-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <div class="ds-ent-shell">
    <?= WorkspaceStore::renderShellHeader($wsAll, $wsCurrent, $user, $csrf, '../') ?>

    <div class="ds-ent-body">
      <?= WorkspaceStore::renderMainSidebar($wsCurrent, 'feedback', $yearBe, null, '../') ?>

      <main class="ds-ent-main">
        <div>
          <h1 class="ds-text-xl" style="margin:0">แจ้งปัญหาและข้อเสนอแนะ</h1>
          <p class="ds-text-sm ds-text-muted" style="margin:0.2rem 0 0">ส่งความคิดเห็น แจ้งบั๊ก หรือขอเพิ่มความสามารถเพื่อปรับปรุงระบบ DATASTORM</p>
        </div>

        <?php if ($error !== null): ?>
          <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'ไม่สามารถส่งข้อมูลได้', 'icon' => DataStorm::icon('x-circle')]) ?>
        <?php endif; ?>
        <?php if ($flash !== null): ?>
          <?= DataStorm::alert(DataStorm::esc($flash), ['variant' => 'success', 'title' => 'ดำเนินการสำเร็จ', 'icon' => DataStorm::icon('check-circle')]) ?>
        <?php endif; ?>

        <div class="fb-summary-grid">
          <div class="fb-summary-box">
            <span class="ds-text-xs ds-text-muted">ข้อเสนอแนะทั้งหมด</span>
            <span class="fb-summary-box__val"><?= $totalCnt ?> <span class="ds-text-xs ds-text-muted" style="font-weight:400">รายการ</span></span>
          </div>
          <div class="fb-summary-box">
            <span class="ds-text-xs ds-text-muted">รอดำเนินการ / กำลังตรวจสอบ</span>
            <span class="fb-summary-box__val"><?= $pendingCnt ?> <span class="ds-text-xs ds-text-muted" style="font-weight:400">รายการ (แก้ไขแล้ว <?= $resolvedCnt ?>)</span></span>
          </div>
          <div class="fb-summary-box">
            <span class="ds-text-xs ds-text-muted">คะแนนความพึงพอใจเฉลี่ย</span>
            <span class="fb-summary-box__val"><?= $avgRating ?> <span class="ds-text-xs ds-text-muted" style="font-weight:400">/ 5.0</span></span>
          </div>
        </div>

        <div class="ds-bento">
          <!-- Left: Submit Feedback Form -->
          <form method="post" class="ds-bento-card ds-bento-5" id="fb-form">
            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
            <input type="hidden" name="action" value="submit_feedback">
            <input type="hidden" name="year" value="<?= $yearBe ?>">
            <input type="hidden" name="rating" id="fb-rating-input" value="5">

            <div class="ds-bento-card__head">
              <div>
                <h2 class="ds-bento-card__title">ส่งข้อเสนอแนะใหม่</h2>
                <p class="ds-bento-card__sub" style="margin-top:0.15rem">ผู้ส่ง: <?= DataStorm::esc((string) $user['name']) ?> (<?= DataStorm::esc(Auth::userHandle($user)) ?>)</p>
              </div>
            </div>

            <div class="ds-field">
              <label class="ds-label">ประเภทเรื่อง</label>
              <div class="fb-chips" role="radiogroup" aria-label="ประเภทข้อเสนอแนะ">
                <?php $firstCat = true; foreach (FB_CATEGORIES as $cKey => $cLabel): ?>
                  <label class="fb-chip<?= $firstCat ? ' is-active' : '' ?>" data-fb-cat>
                    <input type="radio" name="category" value="<?= $cKey ?>" <?= $firstCat ? 'checked' : '' ?> style="display:none">
                    <?= DataStorm::esc($cLabel) ?>
                  </label>
                <?php $firstCat = false; endforeach; ?>
              </div>
            </div>

            <div class="ds-field">
              <label class="ds-label">ระดับความพึงพอใจ (<span id="fb-rating-text">5 / 5</span>)</label>
              <div class="fb-stars" role="group" aria-label="ให้คะแนนความพึงพอใจ">
                <?php for ($st = 1; $st <= 5; $st++): ?>
                  <button type="button" class="fb-star-btn is-lit" data-star="<?= $st ?>" aria-label="ให้ <?= $st ?> ดาว">
                    <?= DataStorm::icon('star', ['size' => 'sm']) ?>
                  </button>
                <?php endfor; ?>
              </div>
            </div>

            <div class="ds-field">
              <label class="ds-label" for="fb-subject">หัวข้อ</label>
              <input class="ds-input" id="fb-subject" name="subject" placeholder="เช่น เพิ่มปุ่มส่งออก Excel หรือพบปัญหาการแสดงผล" minlength="2" maxlength="140" required>
            </div>

            <div class="ds-field">
              <label class="ds-label" for="fb-message">รายละเอียด</label>
              <textarea class="ds-textarea" id="fb-message" name="message" rows="5" placeholder="อธิบายปัญหาที่พบ หน้าเว็บที่ใช้งาน หรือสิ่งที่อยากให้ปรับปรุงเพิ่มเติม..." minlength="5" required></textarea>
            </div>

            <div style="display:flex;justify-content:flex-end;margin-top:auto">
              <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit">
                <?= DataStorm::icon('check', ['size' => 'sm']) ?> ส่งข้อเสนอแนะ
              </button>
            </div>
          </form>

          <!-- Right: Feedback List -->
          <section class="ds-bento-card ds-bento-7">
            <div class="ds-bento-card__head">
              <div>
                <h2 class="ds-bento-card__title">รายการข้อเสนอแนะทั้งหมด</h2>
                <p class="ds-bento-card__sub" style="margin-top:0.15rem">ติดตามสถานะการปรับปรุงและข้อเสนอแนะจากทีมงาน</p>
              </div>
              <input type="search" class="ds-input" id="fb-search" placeholder="ค้นหาข้อเสนอแนะ..." style="width:12.5rem;height:2.1rem;font-size:var(--ds-text-xs);border-radius:var(--ds-radius-full)">
            </div>

            <div class="ds-tabs__list" role="group" aria-label="กรองตามสถานะ" id="fb-status-tabs" style="align-self:flex-start;max-width:100%;overflow-x:auto">
              <button type="button" class="ds-tab is-active" data-fb-filter="all">ทั้งหมด (<?= $totalCnt ?>)</button>
              <button type="button" class="ds-tab" data-fb-filter="new">รอดำเนินการ</button>
              <button type="button" class="ds-tab" data-fb-filter="reviewing">กำลังตรวจสอบ</button>
              <button type="button" class="ds-tab" data-fb-filter="resolved">แก้ไขแล้ว</button>
            </div>

            <?php if (empty($allItems)): ?>
              <div class="ds-text-center ds-text-muted ds-text-sm" style="padding:2.5rem 1rem">
                ยังไม่มีข้อเสนอแนะในระบบ — เป็นคนแรกที่ส่งความคิดเห็นได้เลยครับ
              </div>
            <?php else: ?>
              <div class="fb-list" id="fb-list">
                <?php foreach ($allItems as $it): ?>
                  <?php
                    $fid    = (string) ((isset($it['id']) ? $it['id'] : ''));
                    $fCat   = (string) ((isset($it['category']) ? $it['category'] : 'suggestion'));
                    $fSt    = (string) ((isset($it['status']) ? $it['status'] : 'new'));
                    $fRate  = max(1, min(5, (int) ((isset($it['rating']) ? $it['rating'] : 5))));
                    $fSubj  = (string) ((isset($it['subject']) ? $it['subject'] : ''));
                    $fMsg   = (string) ((isset($it['message']) ? $it['message'] : ''));
                    $fUser  = (string) ((isset($it['user_name']) ? $it['user_name'] : ''));
                    $fHand  = (string) ((isset($it['user_handle']) ? $it['user_handle'] : ''));
                    $fWs    = (string) ((isset($it['workspace_name']) ? $it['workspace_name'] : ''));
                    $fTime  = (string) ((isset($it['created_at']) ? $it['created_at'] : ''));
                    $canDel = $isAdmin || ((string) ((isset($it['user_id']) ? $it['user_id'] : '')) === (string) $user['id']);
                  ?>
                  <article class="fb-item"
                           data-fb-item
                           data-status="<?= DataStorm::esc($fSt) ?>"
                           data-search="<?= DataStorm::esc(mb_strtolower($fSubj . ' ' . $fMsg . ' ' . $fUser . ' ' . $fHand)) ?>">
                    <div class="fb-item__head">
                      <div class="ds-row ds-gap-2" style="flex-wrap:wrap">
                        <span class="fb-pill"><?= DataStorm::esc((($__c = FB_CATEGORIES[$fCat]) !== null ? $__c : $fCat)) ?></span>
                        <span class="fb-pill fb-pill--<?= DataStorm::esc($fSt) ?>"><?= DataStorm::esc((($__c = FB_STATUSES[$fSt]) !== null ? $__c : $fSt)) ?></span>
                      </div>
                      <span class="fb-pill fb-pill--star" aria-label="คะแนน <?= $fRate ?> จาก 5">
                        <?= DataStorm::icon('star', ['size' => 'sm']) ?> <?= $fRate ?>/5
                      </span>
                    </div>

                    <div class="ds-text-base" style="font-weight:600"><?= DataStorm::esc($fSubj) ?></div>
                    <p class="fb-item__msg"><?= DataStorm::esc($fMsg) ?></p>

                    <div class="fb-item__foot">
                      <span>
                        <?= DataStorm::esc($fUser) ?><?= $fHand !== '' ? ' (' . DataStorm::esc($fHand) . ')' : '' ?>
                        <?= $fWs !== '' ? ' · ' . DataStorm::esc($fWs) : '' ?>
                        <?= $fTime !== '' ? ' · ' . DataStorm::esc($fTime) : '' ?>
                      </span>
                      <div class="ds-row ds-gap-2" style="flex-wrap:wrap">
                        <?php if ($isAdmin): ?>
                          <form method="post" class="ds-row ds-gap-1">
                            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="feedback_id" value="<?= DataStorm::esc($fid) ?>">
                            <select class="ds-select ds-select--pill" name="status" aria-label="เปลี่ยนสถานะ" onchange="this.form.submit()" style="height:1.85rem;font-size:0.72rem;padding-inline:0.65rem 1.8rem">
                              <?php foreach (FB_STATUSES as $stKey => $stLbl): ?>
                                <option value="<?= $stKey ?>" <?= $stKey === $fSt ? 'selected' : '' ?>><?= $stLbl ?></option>
                              <?php endforeach; ?>
                            </select>
                          </form>
                        <?php endif; ?>
                        <?php if ($canDel): ?>
                          <form method="post" onsubmit="return confirm('ยืนยันการลบข้อเสนอแนะนี้?')">
                            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                            <input type="hidden" name="action" value="delete_feedback">
                            <input type="hidden" name="feedback_id" value="<?= DataStorm::esc($fid) ?>">
                            <button type="submit" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" aria-label="ลบข้อเสนอแนะ" title="ลบ"><?= DataStorm::icon('trash', ['size' => 'sm']) ?></button>
                          </form>
                        <?php endif; ?>
                      </div>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
              <div class="ds-text-center ds-text-muted ds-text-sm" id="fb-empty" style="padding:2rem 1rem" hidden>
                ไม่พบข้อเสนอแนะที่ตรงกับตัวกรองนี้
              </div>
            <?php endif; ?>
          </section>
        </div>
      </main>
    </div>
    <?= WorkspaceStore::renderFooter() ?>
  </div>
  <?= WorkspaceStore::renderCreateDialog($csrf, '../index.php') ?>
  <script>
    (() => {
      // Category pill chips
      document.querySelectorAll('[data-fb-cat]').forEach((chip) => {
        chip.addEventListener('click', () => {
          document.querySelectorAll('[data-fb-cat]').forEach((c) => c.classList.remove('is-active'));
          chip.classList.add('is-active');
          const r = chip.querySelector('input');
          if (r) r.checked = true;
        });
      });

      // Star rating selector
      const ratingInput = document.getElementById('fb-rating-input');
      const ratingText = document.getElementById('fb-rating-text');
      const stars = Array.from(document.querySelectorAll('[data-star]'));
      const setRating = (val) => {
        if (ratingInput) ratingInput.value = String(val);
        if (ratingText) ratingText.textContent = val + ' / 5';
        stars.forEach((b) => b.classList.toggle('is-lit', Number(b.dataset.star) <= val));
      };
      stars.forEach((b) => b.addEventListener('click', () => setRating(Number(b.dataset.star))));

      // Status filter + search
      const tabs = document.getElementById('fb-status-tabs');
      const search = document.getElementById('fb-search');
      const items = Array.from(document.querySelectorAll('[data-fb-item]'));
      const emptyEl = document.getElementById('fb-empty');
      let curFilter = 'all';

      const apply = () => {
        const q = search ? search.value.trim().toLowerCase() : '';
        let shown = 0;
        items.forEach((el) => {
          const stOk = curFilter === 'all' || el.dataset.status === curFilter;
          const qOk = !q || (el.dataset.search || '').includes(q);
          const vis = stOk && qOk;
          el.hidden = !vis;
          if (vis) shown++;
        });
        if (emptyEl) emptyEl.hidden = shown > 0;
      };

      if (tabs) {
        tabs.addEventListener('click', (e) => {
          const btn = e.target.closest('[data-fb-filter]');
          if (!btn) return;
          curFilter = btn.dataset.fbFilter || 'all';
          tabs.querySelectorAll('[data-fb-filter]').forEach((b) => b.classList.toggle('is-active', b === btn));
          apply();
        });
      }
      if (search) search.addEventListener('input', apply);
    })();
  </script>
</body>
</html>
