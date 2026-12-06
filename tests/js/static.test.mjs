// Static checks that catch the classic UI breakages without a browser:
// i18n parity/coverage, server-message coverage, Alpine components exist, HTML balance, Blade/Alpine clashes.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const require = createRequire(import.meta.url);
const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const CH = require(join(root, 'public/assets/js/core.js'));
const DICT = CH.DICT;

const walk = (dir, ext, out = []) => {
  for (const f of readdirSync(dir)) {
    const p = join(dir, f);
    statSync(p).isDirectory() ? walk(p, ext, out) : p.endsWith(ext) && out.push(p);
  }
  return out;
};
const views = walk(join(root, 'resources/views'), '.blade.php');
const read = (p) => readFileSync(p, 'utf8');
const componentsJs = read(join(root, 'public/assets/js/components.js'));

test('JS files have valid syntax', () => {
  for (const f of ['core.js', 'components.js', 'i18n.js']) {
    execFileSync(process.execPath, ['--check', join(root, 'public/assets/js', f)]);
  }
});

test('so and en dictionaries have identical keys and placeholders', () => {
  const ek = Object.keys(DICT.en).sort(); const sk = Object.keys(DICT.so).sort();
  assert.deepEqual(sk.filter((k) => !(k in DICT.en)), [], 'keys only in so');
  assert.deepEqual(ek.filter((k) => !(k in DICT.so)), [], 'keys only in en');
  const ph = (s) => (s.match(/\{\w+\}/g) || []).sort().join(',');
  for (const k of ek) assert.equal(ph(DICT.so[k]), ph(DICT.en[k]), `placeholders differ for ${k}`);
});

// keys built with a dynamic suffix, expanded explicitly
const ORG = ['customer', 'retailer', 'wholesaler', 'distributor', 'manufacturer'];
const KINDS = ['customer', 'pharmacy', 'clinic', 'wholesaler', 'distributor', 'manufacturer'];
const DYNAMIC = {
  'type.': ORG, 'status.': ['placed', 'confirmed', 'shipped', 'delivered', 'cancelled'], 'role.': ['buyer', 'seller'],
  'pay.': ['cod', 'mobile_money', 'credit'], 'act.': ['confirmed', 'shipped', 'delivered', 'cancelled', 'verify', 'reinstate', 'reject', 'suspend'],
  'shelf.': ['ok', 'near', 'expired'], 'land.': KINDS, 'reg.d_': KINDS, 'cart.err_': ['one_seller', 'moq_gt_stock'],
  'cart.issue_': ['moq', 'stock', 'rx'], 'admin.': ['pending', 'verified', 'suspended'], 'err.': [],
  'pending.': ['pending', 'pending_d', 'suspended', 'suspended_d'],
  'form.': ['tablet', 'capsule', 'syrup', 'sachet', 'inhaler', 'injection'], 'admin.done_': ['verified', 'suspended'], 'admin.scope_': ['super', 'reviewer', 'support'],
  'fin.st_': ['unrecorded', 'recorded', 'settled', 'refunded'], 'fin.party_': ['recorded', 'settled', 'refunded'],
  'fin.do_': ['payment', 'settlement', 'refund'], 'fin.confirm_': ['payment', 'settlement', 'refund'],
  'fin.k_': ['payment', 'commission', 'app_fee', 'settlement', 'refund'],
  'rx.st_': ['pending', 'approved', 'rejected'],
  'fee.ch_': ['b2c', 'b2b_pharmacy', 'b2b_clinic', 'b2b_other', 'b2b'], 'fee.chd_': ['b2c', 'b2b_pharmacy', 'b2b_clinic', 'b2b_other'],
  'fee.why_': ['small_order', 'first_order'], 'fee.src_': ['default', 'category', 'seller', 'inactive'], 'fee.ed_': ['default', 'category', 'seller', 'appfee'],
  'fee.cat_': ['prescription', 'otc'],
  'bot.chip_': ['find', 'order', 'pay', 'delivery', 'contact', 'rx', 'incoming', 'stock', 'credit'],
  'bot.faq_': ['pay', 'pay_biz', 'delivery', 'delivery_biz', 'security', 'contact'], 'bot.order_': ['buy', 'sell'],
};

test('every i18n key used by views/components exists (static + dynamic)', () => {
  const used = new Set();
  const re = /(?:\$store\.i\.t|\btr|\bCH\.t)\(\s*'([A-Za-z_]+\.[^']*)'(\s*\+)?/g;
  for (const file of [...views, join(root, 'public/assets/js/components.js')]) {
    let m;
    const src = read(file);
    while ((m = re.exec(src))) {
      const key = m[1];
      if (m[2] || key.endsWith('.') || key.endsWith('_')) {
        const set = DYNAMIC[key];
        assert.ok(set, `dynamic key prefix ${key} in ${file} has no expansion in the test`);
        set.forEach((s) => used.add(key + s));
      } else if (!key.includes('{{')) used.add(key);
    }
  }
  // tab./chip. keys come from the dash pages' Blade arrays and layout
  for (const f of views.filter((v) => v.includes('/dash/'))) {
    const s = read(f);
    for (const m of s.matchAll(/'id' => '(\w+)'/g)) used.add('tab.' + m[1]);
    for (const m of s.matchAll(/'chip' => '(\w+)'/g)) used.add('chip.' + m[1]);
  }
  assert.ok(used.size > 100, 'expected many keys');
  const missing = [...used].filter((k) => !(k in DICT.en));
  assert.deepEqual(missing, []);
});

test('every fixed server error message is translated (so + en)', () => {
  const php = [...walk(join(root, 'app'), '.php')].map(read).join('\n');
  const msgs = new Set();
  for (const m of php.matchAll(/new ApiError\(\s*(['"])((?:\\.|(?!\1).)*)\1/g)) {
    const text = m[2].replace(/\\'/g, "'");
    if (!/[${]/.test(text)) msgs.add(text); // interpolated messages are covered by patterns below
  }
  assert.ok(msgs.size > 25);
  for (const msg of msgs) {
    for (const l of ['en', 'so']) {
      const out = CH.errorText(msg, l);
      assert.notEqual(out, msg, `untranslated (${l}): ${msg}`);
    }
  }
  // interpolated ones (templates in OrderService / controllers)
  const samples = ['wholesaler accounts cannot sell', 'customer accounts cannot buy from wholesaler accounts', 'X: minimum order is 5',
    'X: not enough stock', 'X is not available', 'X requires a prescription; buy it through a pharmacy',
    'cannot change status from placed to shipped', 'only the buyer can do this', 'medicine_id must be an integer', 'qty must be >= 1',
    "payment_method must be one of ('cod', 'mobile_money', 'credit')"];
  for (const s of samples) for (const l of ['en', 'so']) assert.notEqual(CH.errorText(s, l), s, `pattern missing: ${s}`);
});

test('every x-data component used in views is registered', () => {
  const registered = new Set([...componentsJs.matchAll(/Alpine\.data\('(\w+)'/g)].map((m) => m[1]));
  const usedNames = new Set();
  for (const f of views) for (const m of read(f).matchAll(/x-data="(\w+)\(/g)) usedNames.add(m[1]);
  assert.ok(usedNames.size >= 8);
  assert.deepEqual([...usedNames].filter((n) => !registered.has(n)), []);
});

test('views avoid Blade/Alpine clashes', () => {
  for (const f of views) {
    const s = read(f).replace(/\{\{--[\s\S]*?--\}\}/g, '');
    assert.ok(!/\s@[a-z][\w-]*[.:=]/.test(s), `Alpine @shorthand in ${f} (use x-on:)`);
    assert.ok(!/\s:[a-z-]+="/.test(s), `Alpine :shorthand in ${f} (use x-bind:)`);
    assert.ok(!/x-html/.test(s), `x-html (XSS risk) in ${f}`);
    // double braces are only allowed for deliberate Blade echoes of PHP variables/config
    for (const m of s.matchAll(/\{\{([\s\S]*?)\}\}/g)) {
      assert.ok(/^\s*(\$|config\(|implode\()/.test(m[1]), `unexpected {{ }} in ${f}: ${m[0]}`);
    }
  }
});

test('HTML tags are balanced in every Blade view', () => {
  const VOID = new Set(['meta', 'link', 'input', 'br', 'hr', 'img']);
  const tag = /<(\/?)([a-zA-Z][\w:-]*)((?:\s+[^\s=>\/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>/g;
  for (const f of views) {
    const s = read(f).replace(/\{\{--[\s\S]*?--\}\}/g, '').replace(/\{\{[\s\S]*?\}\}/g, 'X').replace(/<!--[\s\S]*?-->/g, '');
    const stack = []; let m;
    while ((m = tag.exec(s))) {
      const [, close, name, , self] = m;
      if (self || VOID.has(name)) continue;
      if (!close) stack.push(name);
      else assert.equal(stack.pop(), name, `${f}: unexpected </${name}> near "${s.slice(Math.max(0, m.index - 60), m.index)}"`);
    }
    assert.deepEqual(stack, [], `${f}: unclosed <${stack.join('>, <')}>`);
  }
});

test('every dashboard tab has a panel and pages stay inside their role', () => {
  for (const f of views.filter((v) => v.includes('/dash/'))) {
    const s = read(f);
    const tabs = [...s.matchAll(/'id' => '(\w+)'/g)].map((m) => m[1]);
    // the page plus every partial it includes
    const inc = s + [...s.matchAll(/@include\('partials\.([\w-]+)'\)/g)].map((m) => read(join(root, 'resources/views/partials/' + m[1] + '.blade.php'))).join('');
    for (const t of tabs) assert.ok(inc.includes(`tab === '${t}'`), `${f}: tab ${t} has no panel`);
  }
});

test('customer UI cannot reach seller features', () => {
  const s = read(join(root, 'resources/views/dash/customer.blade.php'));
  assert.ok(!s.includes('partials.inventory') && !s.includes('partials.admin'));
  const c = read(join(root, 'resources/views/dash/clinic.blade.php'));
  assert.ok(!c.includes('partials.inventory'));
});

test('the UI loads nothing from third-party hosts (vendored Alpine, CSP connect/script-src self)', () => {
  for (const f of views) {
    const s = read(f).replace(/\{\{--[\s\S]*?--\}\}/g, '');
    assert.ok(!/<(?:script|link)[^>]+(?:src|href)=["']https?:\/\//i.test(s), `external script/stylesheet in ${f}`);
  }
  const css = read(join(root, 'public/assets/css/app.css'));
  assert.ok(!/url\(\s*["']?https?:/i.test(css) && !/@import/i.test(css), 'external URL in app.css');
  const base = read(join(root, 'resources/views/layouts/base.blade.php'));
  assert.ok(base.includes('<script src="/assets/vendor/alpine-3.14.8.min.js" defer></script>'));
});

test('vendored Alpine is the official 3.14.8 build (same SHA-256 as the npm/jsDelivr dist file)', async () => {
  const { createHash } = await import('node:crypto');
  const { readFileSync } = await import('node:fs');
  const buf = readFileSync(join(root, 'public/assets/vendor/alpine-3.14.8.min.js'));
  assert.equal(createHash('sha256').update(buf).digest('base64'), 'tgDjY9mdlURNtUrL+y3v/smueSqpmgkim82geOW1VkM=');
});
