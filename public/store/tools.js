/* ShebaFile free tools: land converter, income tax, age, taka in words. Runs only on /free-tools/* pages. */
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
})();
