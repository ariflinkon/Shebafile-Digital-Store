/* ShebaFile built-in tools: land, income tax, age, taka in words, construction cost, loan EMI. Runs only on /tools/* pages. */
(() => {
  const root = document.querySelector('[data-tool]');
  if (!root) return;
  const $ = s => root.querySelector(s);
  const bn = root.dataset.locale === 'bn';
  const BN_DIGITS = '০১২৩৪৫৬৭৮৯';
  const digits = s => bn ? String(s).replace(/\d/g, d => BN_DIGITS[d]) : String(s);
  // 12,34,567 grouping (South Asian), as people write amounts in Bangladesh
  const group = (n, frac = 0) => digits(Number(n).toLocaleString('en-IN', { maximumFractionDigits: frac }));
  const taka = n => '৳' + group(Math.round(n));
  const on = (els, fn) => { els.forEach(el => el && el.addEventListener('input', fn)); fn(); };
  const num = el => Math.max(0, parseFloat(el.value) || 0);
  root.querySelector('[data-print]')?.addEventListener('click', () => window.print());

  /* ── Exports (PDF / Excel / Word) ─────────────────────────────────
     With an export fee (Admin → Tools → Export Payment) the chosen formats open a payment box until the visitor has
     paid; using the tool stays free. Bundle tools can call ShebaTool.canExport('excel') before their own exports. */
  const T = window.ShebaTool || {};
  const gated = f => !!T.exportFeeEnabled && !T.exportUnlocked && (T.exportFormats || []).includes(f);
  const payBox = document.getElementById('tool-export-pay');
  T.canExport = f => {
    if (!gated(f)) return true;
    if (payBox && payBox.showModal) payBox.showModal(); else if (payBox) payBox.setAttribute('open', '');
    return false;
  };
  const fileName = ext => (T.slug || 'tool') + '-' + new Date().toISOString().slice(0, 10) + '.' + ext;
  const save = (html, type, ext) => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff', html], { type }));
    a.download = fileName(ext);
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 4000);
  };
  // The tool's result: its tables (Excel) or the whole visible tool without buttons (Word).
  const content = () => {
    const box = root.cloneNode(true);
    box.querySelectorAll('.taccess,.tlock,button,script,style,dialog,.tnote,input[type=hidden]').forEach(el => el.remove());
    box.querySelectorAll('input,select,textarea').forEach(el => {
      const src = root.querySelector('#' + CSS.escape(el.id || '')) || el;
      const v = src.tagName === 'SELECT' ? (src.selectedOptions[0]?.textContent || '') : src.value;
      el.replaceWith(Object.assign(document.createElement('b'), { textContent: v }));
    });
    return box;
  };
  const exporters = {
    pdf: () => window.print(),
    excel: () => {
      const tables = [...content().querySelectorAll('table')];
      const body = tables.length ? tables.map(t => t.outerHTML).join('<br>') : '<table><tr><td>' + content().innerText.split('\n').filter(Boolean).join('</td></tr><tr><td>') + '</td></tr></table>';
      save('<html><head><meta charset="utf-8"></head><body><h2>' + (T.title || '') + '</h2>' + body + '</body></html>', 'application/vnd.ms-excel', 'xls');
    },
    word: () => save('<html><head><meta charset="utf-8"><title>' + (T.title || '') + '</title></head><body><h1>' + (T.title || '') + '</h1>' + content().innerHTML + '</body></html>', 'application/msword', 'doc'),
  };
  root.querySelectorAll('[data-export]').forEach(btn => btn.addEventListener('click', e => {
    const f = btn.dataset.export;
    e.preventDefault();
    if (!T.canExport(f)) return;
    (exporters[f] || exporters.pdf)();
  }));
  // Printing to PDF from the browser menu is an export too.
  if (gated('pdf')) {
    window.addEventListener('beforeprint', () => document.documentElement.classList.add('t-noprint'));
    window.addEventListener('afterprint', () => document.documentElement.classList.remove('t-noprint'));
  }

  /* ── Land measurement ─────────────────────────────────────────── */
  if (root.dataset.tool === 'land-converter') {
    const val = $('#t-val'), unit = $('#t-unit');
    on([val, unit], () => {
      const sqft = (parseFloat(val.value) || 0) * parseFloat(unit.selectedOptions[0].dataset.sqft);
      root.querySelectorAll('#t-out [data-unit]').forEach(row => {
        const v = sqft / parseFloat(row.dataset.sqft);
        row.querySelector('b').textContent = group(v, v && Math.abs(v) < 1 ? 6 : 4);
        row.classList.toggle('on', row.dataset.unit === unit.value);
      });
    });
    unit.addEventListener('change', () => val.dispatchEvent(new Event('input')));
  }

  /* ── Income tax ───────────────────────────────────────────────── */
  if (root.dataset.tool === 'income-tax') {
    const inc = $('#t-inc'), who = $('#t-who'), table = $('#t-slabs');
    const slabs = JSON.parse(table.dataset.slabs), min = +table.dataset.min;
    const calc = () => {
      const income = Math.max(0, parseFloat(inc.value) || 0), free = +who.selectedOptions[0].dataset.free;
      let left = Math.max(0, income - free), total = 0;
      const rows = [[table.dataset.lFree + ' ' + taka(free), 0, 0]];
      for (const [size, rate] of slabs) {
        const part = size === null ? left : Math.min(left, size);
        const tax = part * rate / 100;
        total += tax; left -= part;
        rows.push([(size === null ? table.dataset.lRest : taka(size)), rate, tax]);
      }
      if (income > free && total < min) total = min;
      table.tBodies[0].innerHTML = rows.map(([l, r, t]) => `<tr><td>${l}</td><td>${digits(r)}%</td><td>${taka(t)}</td></tr>`).join('');
      $('#t-total').textContent = taka(total);
      $('#t-month').textContent = taka(total / 12);
    };
    on([inc, who], calc);
    who.addEventListener('change', calc);
  }

  /* ── Age ──────────────────────────────────────────────────────── */
  if (root.dataset.tool === 'age-calculator') {
    const dob = $('#t-dob'), at = $('#t-on'), box = $('#t-age');
    const fmt = (tpl, map) => tpl.replace(/:(\w+)/g, (_, k) => digits(map[k]));
    const calc = () => {
      const a = dob.valueAsDate, b = at.valueAsDate;
      if (!a || !b || b < a) { $('#t-age-main').textContent = '–'; $('#t-age-sub').textContent = ''; return; }
      let y = b.getUTCFullYear() - a.getUTCFullYear(), m = b.getUTCMonth() - a.getUTCMonth(), d = b.getUTCDate() - a.getUTCDate();
      if (d < 0) { m--; d += new Date(Date.UTC(b.getUTCFullYear(), b.getUTCMonth(), 0)).getUTCDate(); }
      if (m < 0) { y--; m += 12; }
      const days = Math.round((b - a) / 864e5);
      let next = new Date(Date.UTC(b.getUTCFullYear(), a.getUTCMonth(), a.getUTCDate()));
      if (next <= b) next = new Date(Date.UTC(b.getUTCFullYear() + 1, a.getUTCMonth(), a.getUTCDate()));
      $('#t-age-main').textContent = fmt(box.dataset.result, { y, m, d });
      $('#t-age-sub').textContent = fmt(box.dataset.days, { n: group(days) }) + ' · ' + fmt(box.dataset.next, { n: Math.round((next - b) / 864e5) });
    };
    on([dob, at], calc);
    [dob, at].forEach(el => el.addEventListener('change', calc));
  }

  /* ── Taka in words ────────────────────────────────────────────── */
  if (root.dataset.tool === 'taka-in-words') {
    const BN = ('শূন্য এক দুই তিন চার পাঁচ ছয় সাত আট নয় দশ এগারো বারো তেরো চৌদ্দ পনেরো ষোলো সতেরো আঠারো উনিশ বিশ একুশ বাইশ তেইশ চব্বিশ পঁচিশ ছাব্বিশ সাতাশ আটাশ ঊনত্রিশ ত্রিশ ' +
      'একত্রিশ বত্রিশ তেত্রিশ চৌত্রিশ পঁয়ত্রিশ ছত্রিশ সাঁইত্রিশ আটত্রিশ ঊনচল্লিশ চল্লিশ একচল্লিশ বিয়াল্লিশ তেতাল্লিশ চুয়াল্লিশ পঁয়তাল্লিশ ছেচল্লিশ সাতচল্লিশ আটচল্লিশ ঊনপঞ্চাশ পঞ্চাশ ' +
      'একান্ন বাহান্ন তিপ্পান্ন চুয়ান্ন পঞ্চান্ন ছাপ্পান্ন সাতান্ন আটান্ন ঊনষাট ষাট একষট্টি বাষট্টি তেষট্টি চৌষট্টি পঁয়ষট্টি ছেষট্টি সাতষট্টি আটষট্টি ঊনসত্তর সত্তর ' +
      'একাত্তর বাহাত্তর তিয়াত্তর চুয়াত্তর পঁচাত্তর ছিয়াত্তর সাতাত্তর আটাত্তর ঊনআশি আশি একাশি বিরাশি তিরাশি চুরাশি পঁচাশি ছিয়াশি সাতাশি আটাশি ঊননব্বই নব্বই ' +
      'একানব্বই বিরানব্বই তিরানব্বই চুরানব্বই পঁচানব্বই ছিয়ানব্বই সাতানব্বই আটানব্বই নিরানব্বই').split(' ');
    const EN = 'zero one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen'.split(' ');
    const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    const en99 = n => n < 20 ? EN[n] : TENS[Math.floor(n / 10)] + (n % 10 ? '-' + EN[n % 10] : '');
    // crore / lakh / thousand / hundred, the way amounts are written in Bangladesh
    const words = (n, small, units) => {
      if (n === 0) return small(0);
      const out = [];
      const crore = Math.floor(n / 1e7); n %= 1e7;
      if (crore) out.push(words(crore, small, units), units[0]);
      [[1e5, units[1]], [1e3, units[2]], [100, units[3]]].forEach(([size, name]) => {
        const k = Math.floor(n / size); n %= size;
        if (k) out.push(small(k), name);
      });
      if (n) out.push(small(n));
      return out.join(' ');
    };
    const amt = $('#t-amt');
    on([amt], () => {
      const v = Math.max(0, parseFloat(amt.value) || 0);
      const tk = Math.floor(v), ps = Math.round((v - tk) * 100);
      const b = words(tk, n => BN[n], ['কোটি', 'লক্ষ', 'হাজার', 'শত']) + ' টাকা' + (ps ? ' ' + BN[ps] + ' পয়সা' : '') + ' মাত্র';
      let e = words(tk, en99, ['crore', 'lakh', 'thousand', 'hundred']) + ' taka' + (ps ? ' and ' + en99(ps) + ' paisa' : '') + ' only';
      e = e.replace(/\b\w/g, c => c.toUpperCase());
      $('#t-w-bn').textContent = b;
      $('#t-w-en').textContent = e;
    });
    root.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', () => {
      navigator.clipboard?.writeText(root.querySelector(btn.dataset.copy).textContent).then(() => {
        const old = btn.lastChild.textContent; btn.lastChild.textContent = btn.dataset.done;
        setTimeout(() => { btn.lastChild.textContent = old; }, 1500);
      });
    }));
  }
  /* ── House construction cost (breakdown only when unlocked) ─── */
  if (root.dataset.tool === 'construction-cost') {
    const area = $('#t-area'), floors = $('#t-floors'), quality = $('#t-quality'), pro = $('#t-c-pro');
    const calc = () => {
      const total_area = num(area) * Math.max(1, Math.round(num(floors)));
      const rate = +quality.selectedOptions[0].dataset.rate;
      const total = total_area * rate;
      $('#t-c-total').textContent = taka(total);
      $('#t-c-area').textContent = group(total_area) + (bn ? ' বর্গফুট' : ' sq ft');
      $('#t-c-rate').textContent = taka(rate);
      if (!pro) return;
      const shares = JSON.parse(pro.dataset.shares), mats = JSON.parse(pro.dataset.materials);
      pro.querySelectorAll('#t-c-parts tr[data-k]').forEach(tr => { tr.cells[2].textContent = taka(total * (shares[tr.dataset.k] || 0) / 100); });
      pro.querySelectorAll('#t-c-mat tr[data-k]').forEach(tr => {
        const q = total_area * (mats[tr.dataset.k] || 0);
        tr.cells[1].textContent = group(q, tr.dataset.k === 'rod' ? 2 : 0);
      });
    };
    on([area, floors, quality], calc);
    quality.addEventListener('change', calc);
  }

  /* ── Loan EMI (schedule only when unlocked) ───────────────────── */
  if (root.dataset.tool === 'loan-emi') {
    const loan = $('#t-loan'), rate = $('#t-rate'), years = $('#t-years'), pro = $('#t-e-pro');
    const calc = () => {
      const p = num(loan), r = num(rate) / 1200, n = Math.max(1, Math.round(num(years) * 12));
      const emi = r ? p * r * Math.pow(1 + r, n) / (Math.pow(1 + r, n) - 1) : p / n;
      $('#t-e-emi').textContent = taka(emi);
      $('#t-e-int').textContent = taka(emi * n - p);
      $('#t-e-total').textContent = taka(emi * n);
      if (!pro) return;
      let bal = p; const months = [], yearsOut = [];
      for (let m = 1; m <= n; m++) {
        const int = bal * r, prin = Math.min(bal, emi - int);
        bal = Math.max(0, bal - prin);
        months.push(`<tr><td>${digits(m)}</td><td>${taka(prin)}</td><td>${taka(int)}</td><td>${taka(bal)}</td></tr>`);
        const y = Math.ceil(m / 12) - 1;
        yearsOut[y] = yearsOut[y] || [0, 0, 0];
        yearsOut[y][0] += prin; yearsOut[y][1] += int; yearsOut[y][2] = bal;
      }
      $('#t-e-sched').tBodies[0].innerHTML = months.join('');
      $('#t-e-years').tBodies[0].innerHTML = yearsOut.map(([a, b, c], i) => `<tr><td>${digits(i + 1)}</td><td>${taka(a)}</td><td>${taka(b)}</td><td>${taka(c)}</td></tr>`).join('');
    };
    on([loan, rate, years], calc);
  }
})();
