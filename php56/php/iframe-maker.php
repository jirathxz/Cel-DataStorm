<?php
/**
 * DATASTORM · iFRAME Maker (All-in-One Embed Configurator + Live Preview)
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
if ($wsCurrent === null) {
    header('Location: ../index.php');
    exit;
}

$defaultYear = StatsService::currentYearBE();
$yearBe      = isset($_GET['year']) ? max(2560, min(2600, (int) $_GET['year'])) : $defaultYear;
$yearOptions = [$defaultYear + 1, $defaultYear, $defaultYear - 1, $defaultYear - 2];

$csrf     = Auth::csrf();
$initials = $user !== null ? mb_strtoupper(mb_substr((string) $user['name'], 0, 1)) : '';
?>
<!doctype html>
<html lang="th" data-theme="dark">
<head>
  <?= DataStorm::head('สร้าง iFrame · DATASTORM', ['css' => 'dist/datastorm.css']) ?>
  <style>
    .ifm-stage {
      width: 100%;
      display: flex;
      justify-content: center;
      background: var(--ds-surface-2);
      border-radius: var(--ds-radius-lg);
      padding: 1rem;
      overflow-x: auto;
    }
    .ifm-frame {
      border: 0;
      background: transparent;
      transition: width var(--ds-transition);
    }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <div class="ds-ent-shell">
    <?= WorkspaceStore::renderShellHeader($wsAll, $wsCurrent, $user, $csrf, '../', false) ?>

    <div class="ds-ent-body">
      <?= WorkspaceStore::renderMainSidebar($wsCurrent, 'iframe', $yearBe, null, '../') ?>

      <main class="ds-ent-main">
        <div class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-md-stack">
          <div>
            <h1 class="ds-text-xl" style="margin:0">iFRAME Maker</h1>
            <p class="ds-text-sm ds-text-muted" style="margin:0.2rem 0 0">ปรับแต่งหน้าตา ตัวเลือกกราฟ และขนาด แล้วคัดลอกโค้ดไปฝังบนเว็บไซต์ได้ทันที</p>
          </div>
          <div class="ds-row ds-gap-2">
            <a class="ds-btn ds-btn--secondary ds-btn--sm" id="ifm-open" href="embed.php?ws=<?= urlencode((string) $wsCurrent['id']) ?>&amp;year=<?= $yearBe ?>" target="_blank" rel="noopener">
              <?= DataStorm::icon('external-link', ['size' => 'sm']) ?> เปิดหน้าเต็ม
            </a>
            <button type="button" class="ds-btn ds-btn--primary ds-btn--sm" id="ifm-copy-code">
              <?= DataStorm::icon('copy', ['size' => 'sm']) ?> คัดลอกโค้ด iFrame
            </button>
          </div>
        </div>

        <div class="ds-bento">
          <!-- Left (4 cols): All-in-one Config -->
          <section class="ds-bento-card ds-bento-4" id="ifm-config">
            <div class="ds-bento-card__head">
              <h2 class="ds-bento-card__title">ตั้งค่าการฝัง (Config)</h2>
            </div>

            <div class="ds-field">
              <label class="ds-label" for="ifm-ws">พื้นที่ทำงาน</label>
              <select class="ds-select" id="ifm-ws">
                <?php foreach ($wsAll as $w): ?>
                  <option value="<?= DataStorm::esc((string) $w['id']) ?>" <?= ($w['id'] === $wsCurrent['id']) ? 'selected' : '' ?>><?= DataStorm::esc((string) $w['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="ds-grid ds-grid-cols-2" style="gap:0.75rem">
              <div class="ds-field">
                <label class="ds-label" for="ifm-year">ปี พ.ศ.</label>
                <select class="ds-select" id="ifm-year">
                  <?php foreach ($yearOptions as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $yearBe ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="ds-field">
                <label class="ds-label" for="ifm-theme">ธีม</label>
                <select class="ds-select" id="ifm-theme">
                  <option value="light">สว่าง</option>
                  <option value="dark">มืด</option>
                </select>
              </div>
            </div>

            <div class="ds-field">
              <label class="ds-label" for="ifm-chart-type">รูปแบบกราฟ</label>
              <select class="ds-select" id="ifm-chart-type">
                <?php $curChart = (string) ((isset($wsCurrent['chart_type']) ? $wsCurrent['chart_type'] : 'bar')); ?>
                <?php foreach (WorkspaceStore::CHART_TYPES as $ctKey => $ctLabel): ?>
                  <option value="<?= $ctKey ?>" <?= $ctKey === $curChart ? 'selected' : '' ?>><?= $ctLabel ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="ds-grid ds-grid-cols-3" style="gap:0.75rem">
              <div class="ds-field">
                <label class="ds-label" for="ifm-width">ความกว้าง</label>
                <input class="ds-input" id="ifm-width" value="100%" placeholder="100%">
              </div>
              <div class="ds-field">
                <label class="ds-label" for="ifm-height">สูง (px)</label>
                <input class="ds-input" id="ifm-height" type="number" min="320" max="1400" value="540">
              </div>
              <div class="ds-field">
                <label class="ds-label" for="ifm-radius">มุมโค้ง (px)</label>
                <input class="ds-input" id="ifm-radius" type="number" min="0" max="32" value="12">
              </div>
            </div>

            <div class="ds-stack" style="gap:0.6rem;padding-top:0.25rem">
              <span class="ds-label">ส่วนประกอบที่แสดง</span>
              <label class="ds-check"><input type="checkbox" class="ds-switch" id="ifm-header" checked> แสดงหัวข้อและตัวเลือกปี</label>
              <label class="ds-check"><input type="checkbox" class="ds-switch" id="ifm-chart" checked> แสดงกราฟรายเดือน</label>
              <label class="ds-check"><input type="checkbox" class="ds-switch" id="ifm-top" checked> แสดง 5 อันดับสูงสุด</label>
              <label class="ds-check"><input type="checkbox" class="ds-switch" id="ifm-values" checked> แสดงตัวเลขบนกราฟ</label>
            </div>
          </section>

          <!-- Right (8 cols): Live Preview + Embed Code -->
          <div class="ds-bento-8 ds-stack" style="gap:1rem">
            <section class="ds-bento-card">
              <div class="ds-bento-card__head" style="flex-wrap:wrap">
                <h2 class="ds-bento-card__title">ตัวอย่างจริง (Live Preview)</h2>
                <div class="ds-tabs__list" role="group" aria-label="ขนาดหน้าจอตัวอย่าง" id="ifm-viewport">
                  <button type="button" class="ds-tab is-active" data-vw="100%">เดสก์ท็อป</button>
                  <button type="button" class="ds-tab" data-vw="768px">แท็บเล็ต</button>
                  <button type="button" class="ds-tab" data-vw="390px">มือถือ</button>
                </div>
              </div>
              <div class="ifm-stage">
                <iframe id="ifm-preview" class="ifm-frame" width="100%" height="540" title="ตัวอย่าง iFrame"></iframe>
              </div>
            </section>

            <section class="ds-bento-card">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">โค้ด HTML สำหรับนำไปฝัง</h2>
                <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" id="ifm-copy-url">
                  <?= DataStorm::icon('link', ['size' => 'sm']) ?> คัดลอก URL
                </button>
              </div>
              <textarea class="ds-textarea" id="ifm-code" rows="3" readonly style="font-family:var(--ds-font-mono);font-size:var(--ds-text-xs)"></textarea>
            </section>
          </div>
        </div>
      </main>
    </div>
    <?= WorkspaceStore::renderFooter() ?>
  </div>
  <?= WorkspaceStore::renderCreateDialog($csrf, '../index.php') ?>

  <script>
    (() => {
      const $ = (id) => document.getElementById(id);
      const preview = $('ifm-preview');
      const codeEl  = $('ifm-code');
      const openEl  = $('ifm-open');
      const vpGroup = $('ifm-viewport');
      let currentUrl = '';

      const build = () => {
        const url = new URL('embed.php', window.location.href);
        url.searchParams.set('ws', $('ifm-ws').value);
        url.searchParams.set('year', $('ifm-year').value);
        url.searchParams.set('theme', $('ifm-theme').value);
        url.searchParams.set('chart_type', $('ifm-chart-type').value);
        url.searchParams.set('header', $('ifm-header').checked ? '1' : '0');
        url.searchParams.set('chart',  $('ifm-chart').checked  ? '1' : '0');
        url.searchParams.set('top',    $('ifm-top').checked    ? '1' : '0');
        url.searchParams.set('values', $('ifm-values').checked ? '1' : '0');
        currentUrl = url.href;

        const w = ($('ifm-width').value || '100%').trim();
        const h = Math.max(320, parseInt($('ifm-height').value || '540', 10) || 540);
        const r = Math.max(0, parseInt($('ifm-radius').value || '12', 10) || 0);

        preview.src = currentUrl;
        preview.style.height = h + 'px';
        preview.style.borderRadius = r + 'px';
        if (openEl) openEl.href = currentUrl;

        codeEl.value = '<iframe src="' + currentUrl + '" width="' + w + '" height="' + h + '" style="border:0;border-radius:' + r + 'px" loading="lazy"></iframe>';
      };

      $('ifm-config').addEventListener('input', build);
      $('ifm-config').addEventListener('change', build);

      if (vpGroup) {
        vpGroup.addEventListener('click', (e) => {
          const btn = e.target.closest('.ds-tab');
          if (!btn) return;
          vpGroup.querySelectorAll('.ds-tab').forEach((b) => b.classList.toggle('is-active', b === btn));
          preview.style.width = btn.dataset.vw || '100%';
        });
      }

      const copyText = (txt) => {
        if (window.DataStorm && DataStorm.copy) DataStorm.copy(txt);
        else if (navigator.clipboard) navigator.clipboard.writeText(txt);
      };
      $('ifm-copy-code').addEventListener('click', () => copyText(codeEl.value));
      $('ifm-copy-url').addEventListener('click', () => copyText(currentUrl));

      build();
    })();
  </script>
</body>
</html>
