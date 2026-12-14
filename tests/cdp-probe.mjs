// Layout probe: render a page in headless Chrome and read its real geometry.
//
//   node tests/cdp-probe.mjs <url> [width] [height] [shot.png] [--light]
//                            [--pre "<js>"] [--eval "<js>"]
//
// A screenshot tells you a page looks wrong; this tells you why. It prints the
// viewport, the document's scrollWidth (anything over the viewport means the
// page scrolls sideways), every element whose box sticks out of the viewport,
// every horizontal scroller, and the boxes of the elements the import viewer is
// built from. --pre runs JS before the probe (click a tab, scroll something),
// --eval runs JS and prints what it returns (measure this, not that).
//
// No dependencies: node's own fetch and WebSocket drive the DevTools protocol.
// Chrome is the same one CLAUDE.md screenshots with; set CHROME to override.
import { writeFileSync } from 'node:fs';
import { spawn } from 'node:child_process';

const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PORT = Number(process.env.CDP_PORT || 9333);
const argv = process.argv.slice(2);
const flags = new Set(argv.filter((a) => a.startsWith('--')));
const positional = [];
for (let i = 0; i < argv.length; i++) {
  if (argv[i] === '--pre' || argv[i] === '--eval') { i++; continue; } // their value is JS, not an argument
  if (argv[i].startsWith('--')) continue;
  positional.push(argv[i]);
}
const [url, wArg, hArg, shotArg] = positional;
const width = Number(wArg || 390);
const height = Number(hArg || 844);
const option = (name) => {
  const i = argv.indexOf(name);
  return i > -1 ? argv[i + 1] : null;
};

const chrome = spawn(CHROME, [
  '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
  `--remote-debugging-port=${PORT}`,
  '--user-data-dir=' + (process.env.TEMP || '/tmp') + '/cdp-probe-profile',
  'about:blank',
], { stdio: 'ignore' });

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function wsUrl() {
  for (let i = 0; i < 100; i++) {
    try {
      const r = await fetch(`http://127.0.0.1:${PORT}/json/new?about:blank`, { method: 'PUT' });
      if (r.ok) return (await r.json()).webSocketDebuggerUrl;
    } catch { /* not up yet */ }
    await sleep(150);
  }
  throw new Error('chrome did not come up on port ' + PORT);
}

const ws = new WebSocket(await wsUrl());
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });

let nextId = 1;
const pending = new Map();
ws.onmessage = (ev) => {
  const msg = JSON.parse(ev.data);
  if (msg.id && pending.has(msg.id)) {
    const { res, rej } = pending.get(msg.id);
    pending.delete(msg.id);
    msg.error ? rej(new Error(JSON.stringify(msg.error))) : res(msg.result);
  }
};
const send = (method, params = {}) => new Promise((res, rej) => {
  const id = nextId++;
  pending.set(id, { res, rej });
  ws.send(JSON.stringify({ id, method, params }));
});
const evaluate = async (expression, label) => {
  const r = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  console.log(`${label} ->`, JSON.stringify(r.result?.value ?? r.result, null, 1));
};

await send('Page.enable');
await send('Emulation.setDeviceMetricsOverride', {
  width, height, deviceScaleFactor: 2, mobile: width < 700,
});
await send('Page.navigate', { url });
await sleep(2500);

const pre = option('--pre');
if (pre) {
  await evaluate(pre, '--pre');
  await sleep(400);
}

// The sheet is drawn by a deferred bundle, so wait for it to have written row
// numbers before measuring (and keep the last reading if it never does).
const PROBE = `(() => {
  const vw = document.documentElement.clientWidth;
  const name = (el) => {
    const cls = typeof el.className === 'string' && el.className.trim()
      ? '.' + el.className.trim().split(/\\s+/).slice(0, 3).join('.') : '';
    return el.tagName.toLowerCase() + cls;
  };
  const out = {
    vw, vh: window.innerHeight,
    docScrollWidth: document.documentElement.scrollWidth,
    bodyScrollWidth: document.body.scrollWidth,
    offenders: [], scrollers: [],
  };
  for (const el of document.querySelectorAll('body *')) {
    // The grid's own viewport is meant to be wider than the screen, and the
    // completion list is positioned on <body>: neither is an overflow bug.
    if (el.closest('.ds-sheet__viewport') || el.closest('.ds-sheet__ac')) continue;
    const r = el.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) continue;
    if (r.right > vw + 1 || r.left < -1) {
      out.offenders.push({ el: name(el), l: Math.round(r.left), r: Math.round(r.right), w: Math.round(r.width) });
    }
    const cs = getComputedStyle(el);
    if (el.scrollWidth > el.clientWidth + 1 && (cs.overflowX === 'auto' || cs.overflowX === 'scroll')) {
      out.scrollers.push({ el: name(el), scrollW: el.scrollWidth, clientW: el.clientWidth });
    }
  }
  out.offenders = out.offenders.slice(0, 40);
  const pick = (sel) => {
    const el = document.querySelector(sel);
    if (!el) return null;
    if (el.hidden) return 'hidden';
    const r = el.getBoundingClientRect();
    return { l: Math.round(r.left), r: Math.round(r.right), t: Math.round(r.top), b: Math.round(r.bottom), w: Math.round(r.width), h: Math.round(r.height) };
  };
  out.boxes = {
    pageHead: pick('.ds-container > .ds-flex'),
    kpi: pick('.ds-kpi-grid'),
    stat: pick('.ds-stat'),
    statLabel: pick('.ds-stat__label'),
    statIcon: pick('.ds-stat__icon'),
    cardHead: pick('.ds-chart-card__head'),
    cardTitle: pick('.ds-chart-card__title'),
    tabsList: pick('.ds-tabs__list'),
    revert: pick('[data-sheet-action="revert"]'),
    exportBtn: pick('[data-sheet-action="export"]'),
    hint: pick('#sheet-mode-hint'),
    sheet: pick('.ds-sheet'),
    formula: pick('.ds-sheet__formula'),
    sheetViewport: pick('.ds-sheet__viewport'),
    status: pick('.ds-sheet__status'),
    tools: pick('.ds-sheet__tools'),
    firstColhead: pick('.ds-sheet__colhead'),
    firstRowhead: pick('.ds-sheet__rowhead'),
    firstCell: pick('.ds-sheet__cell'),
  };
  out.firstRowheads = [...document.querySelectorAll('.ds-sheet__rowhead')].slice(0, 3).map((e) => e.textContent);
  return out;
})()`;

let probe;
for (let i = 0; i < 40; i++) {
  const r = await send('Runtime.evaluate', { expression: PROBE, returnByValue: true });
  probe = r.result?.value;
  // Static pages have no sheet: wait only when there is a grid that is still blank.
  const hasGrid = probe && probe.boxes.sheet && probe.boxes.sheet !== 'hidden';
  if (!hasGrid || (probe.firstRowheads || []).some((t) => /\d/.test(t))) break;
  await sleep(250);
}

console.log(JSON.stringify({ url, width, height, light: flags.has('--light'), ...probe }, null, 1));

const evalJs = option('--eval');
if (evalJs) await evaluate(evalJs, '--eval');

if (flags.has('--light')) {
  await send('Runtime.evaluate', { expression: `document.documentElement.setAttribute('data-theme','light')` });
  await sleep(300);
}

if (shotArg) {
  const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
  writeFileSync(shotArg, Buffer.from(data, 'base64'));
  console.log('shot ->', shotArg);
}

ws.close();
chrome.kill();
process.exit(0);
