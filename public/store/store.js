/* ShebaFile storefront: small vanilla JS, no dependencies. Every page works without it;
   this adds mega menus, live search, tabs, the hero stepper, countdowns and AJAX niceties. */
(() => {
  'use strict';
  // A product image that fails to load is hidden; its box keeps the placeholder background.
  document.addEventListener('error', (e) => { if (e.target.tagName === 'IMG') e.target.classList.add('img-broken'); }, true);
  document.querySelectorAll('img').forEach((i) => { if (i.complete && i.src && !i.naturalWidth) i.classList.add('img-broken'); });
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const csrf = () => $('meta[name="csrf-token"]')?.content || '';
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const hoverable = matchMedia('(hover: hover)').matches;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

  /* ── Mega menus ─────────────────────────────────────────────────────── */
  const hdr = $('#hdr');
  let openMega = null, hoverTimer = 0, leaveTimer = 0;
  const closeMega = () => {
    if (!openMega) return;
    $('#mega-' + openMega)?.setAttribute('hidden', '');
    $(`[data-mega="${openMega}"]`)?.classList.remove('on');
    $(`[data-mega="${openMega}"]`)?.setAttribute('aria-expanded', 'false');
    openMega = null;
  };
  const showMega = key => {
    if (openMega === key) return;
    closeMega();
    const panel = $('#mega-' + key), btn = $(`[data-mega="${key}"]`);
    if (!panel || !btn) return;
    panel.removeAttribute('hidden');
    btn.classList.add('on');
    btn.setAttribute('aria-expanded', 'true');
    openMega = key;
  };
  $$('[data-mega]').forEach(btn => {
    const key = btn.dataset.mega;
    btn.addEventListener('click', () => openMega === key ? closeMega() : showMega(key));
    if (hoverable) {
      btn.addEventListener('mouseenter', () => { clearTimeout(leaveTimer); clearTimeout(hoverTimer); hoverTimer = setTimeout(() => showMega(key), openMega ? 0 : 120); });
      btn.addEventListener('mouseleave', () => clearTimeout(hoverTimer));
    }
  });
  if (hdr && hoverable) {
    hdr.addEventListener('mouseleave', () => { clearTimeout(hoverTimer); leaveTimer = setTimeout(closeMega, 220); });
    hdr.addEventListener('mouseenter', () => clearTimeout(leaveTimer));
  }
  // Category list: hovering (or focusing) a category shows its products.
  $$('[data-mcat]').forEach(a => {
    const show = () => {
      $$('[data-mcat]').forEach(x => x.classList.toggle('on', x === a));
      $$('[data-mpanel]').forEach(p => p.hidden = p.dataset.mpanel !== a.dataset.mcat);
    };
    a.addEventListener('mouseenter', show);
    a.addEventListener('focus', show);
  });

  /* ── Dropdowns (currency, language) ────────────────────────────────── */
  const closeDropdowns = except => $$('[data-dd]').forEach(b => {
    if (b === except) return;
    b.setAttribute('aria-expanded', 'false');
    b.nextElementSibling?.setAttribute('hidden', '');
  });
  $$('[data-dd]').forEach(b => b.addEventListener('click', e => {
    e.stopPropagation();
    const open = b.getAttribute('aria-expanded') === 'true';
    closeDropdowns(b);
    b.setAttribute('aria-expanded', String(!open));
    b.nextElementSibling?.toggleAttribute('hidden', open);
  }));
  document.addEventListener('click', e => {
    if (!e.target.closest('.dd')) closeDropdowns();
    if (openMega && !e.target.closest('#hdr')) closeMega();
    if (!e.target.closest('.hsr')) $$('.sug').forEach(s => s.hidden = true);
  });

  /* ── Mobile drawer ─────────────────────────────────────────────────── */
  const mob = $('#mob'), scrim = $('[data-scrim]');
  const setDrawer = open => {
    if (!mob) return;
    if (open) {
      mob.hidden = false; scrim.hidden = false;
      requestAnimationFrame(() => mob.classList.add('open'));
      document.body.style.overflow = 'hidden';
      mob.querySelector('input, a, button')?.focus({preventScroll: true});
    } else {
      mob.classList.remove('open'); scrim.hidden = true;
      document.body.style.overflow = '';
      setTimeout(() => { if (!mob.classList.contains('open')) mob.hidden = true; }, 260);
    }
    $$('[data-mob]').forEach(b => b.setAttribute('aria-expanded', String(open)));
  };
  $$('[data-mob]').forEach(b => b.addEventListener('click', () => setDrawer(true)));
  $$('[data-mob-close]').forEach(b => b.addEventListener('click', () => setDrawer(false)));
  scrim?.addEventListener('click', () => setDrawer(false));

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeMega(); closeDropdowns(); setDrawer(false); $$('.sug').forEach(s => s.hidden = true); }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      const input = $('.hsr input');
      if (input && input.offsetParent) { e.preventDefault(); input.focus(); input.select(); }
    }
  });

  /* ── Live search ───────────────────────────────────────────────────── */
  $$('input[data-suggest]').forEach(input => {
    const box = input.parentElement.querySelector('.sug');
    let timer = 0, last = '', active = -1, ctrl = null;
    const render = data => {
      const items = data.items || [];
      if (!items.length) { box.innerHTML = `<p class="none">${esc(box.dataset.none || '…')}</p>`; box.hidden = false; return; }
      box.innerHTML = items.map(i => `<a href="${esc(i.url)}">${i.image ? `<img src="${esc(i.image)}" alt="" width="44" height="44">` : '<span class="noimg"></span>'}<span><span class="t">${esc(i.name)}</span><span class="c">${esc(i.category)}</span></span><b>${esc(i.price)}</b></a>`).join('')
        + `<a class="all" href="${esc(data.all)}">${esc(box.dataset.all || '→')}</a>`;
      box.hidden = false; active = -1;
    };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { box.hidden = true; return; }
      timer = setTimeout(async () => {
        if (q === last) { box.hidden = false; return; }
        last = q; ctrl?.abort(); ctrl = new AbortController();
        try {
          const r = await fetch(input.dataset.suggest + '?q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}, signal: ctrl.signal});
          if (r.ok && input.value.trim() === q) render(await r.json());
        } catch (_) { /* offline or aborted */ }
      }, 200);
    });
    input.addEventListener('focus', () => { if (box.innerHTML && input.value.trim().length > 1) box.hidden = false; });
    input.addEventListener('keydown', e => {
      const links = $$('a', box);
      if (box.hidden || !links.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
        links.forEach((l, i) => l.classList.toggle('act', i === active));
      } else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault(); location.href = links[active].href;
      }
    });
  });

  /* ── Generic tabs: [data-tab] ↔ [data-tabpanel], [data-ttab] ↔ [data-tpanel] ── */
  const tabs = (btnAttr, panelAttr) => $$(`[${btnAttr}]`).forEach(btn => btn.addEventListener('click', () => {
    const group = btn.parentElement, key = btn.getAttribute(btnAttr);
    $$(`[${btnAttr}]`, group).forEach(b => { const on = b === btn; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); });
    const scope = group.parentElement;
    $$(`[${panelAttr}]`, scope).forEach(p => p.hidden = p.getAttribute(panelAttr) !== key);
  }));
  tabs('data-tab', 'data-tabpanel');
  tabs('data-ttab', 'data-tpanel');
  tabs('data-spot', 'data-spotpanel');

  // Galleries: thumbnails switch the big image inside the same card.
  $$('[data-th]').forEach(btn => btn.addEventListener('click', () => {
    const card = btn.closest('.gal, .pgal');
    $$('[data-th]', card).forEach(b => b.classList.toggle('on', b === btn));
    $$('[data-big]', card).forEach(img => img.hidden = img.dataset.big !== btn.dataset.th);
  }));

  /* ── Hero stepper ──────────────────────────────────────────────────── */
  const hero = $('[data-hero]');
  if (hero) {
    const steps = $$('[data-step]', hero), n = steps.length;
    const track = $('.track', hero), notch = $('.notch', hero);
    let cur = 0, auto = 0;
    const place = () => {
      if (!n) return;
      const pc = (cur + 0.5) / n * 100;
      if (track) {
        $('.fill', track).style.width = pc + '%';
        $('.knob', track).style.left = pc + '%';
        $('.chev', track).style.left = pc + '%';
      }
      const r = steps[cur].getBoundingClientRect(), hr = hero.getBoundingClientRect();
      if (notch) notch.style.left = (r.left - hr.left + r.width / 2) + 'px';
    };
    const go = i => {
      cur = (i + n) % n;
      steps.forEach((b, k) => { b.classList.toggle('on', k === cur); b.setAttribute('aria-selected', String(k === cur)); });
      $$('[data-win]', hero).forEach(w => w.hidden = +w.dataset.win !== cur);
      $$('[data-band]').forEach(b => b.hidden = +b.dataset.band !== cur);
      place();
    };
    const play = () => { if (!reduced && n > 1) { clearInterval(auto); auto = setInterval(() => go(cur + 1), 7000); } };
    steps.forEach((b, k) => b.addEventListener('click', () => { go(k); play(); }));
    hero.addEventListener('mouseenter', () => clearInterval(auto));
    hero.addEventListener('mouseleave', play);
    addEventListener('resize', place);
    if (n) { go(0); play(); } else if (notch) notch.style.left = '50%';
  }

  /* ── Flash messages ────────────────────────────────────────────────── */
  $$('[data-close]').forEach(b => b.addEventListener('click', () => b.parentElement.remove()));

  /* ── Wishlist hearts (JSON; guests are sent to log in) ─────────────── */
  $$('form[data-wish]').forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const btn = $('button', form);
    try {
      const r = await fetch(form.action, {method: 'POST', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: new FormData(form)});
      if (r.status === 401 || r.status === 403 || r.redirected) { location.href = '/login'; return; }
      if (!r.ok) return form.submit();
      const d = await r.json();
      btn.classList.toggle('on', !!d.saved);
      btn.setAttribute('aria-pressed', String(!!d.saved));
    } catch (_) { form.submit(); }
  }));

  /* ── Forms that answer with a short JSON message (newsletter, questions) ── */
  $$('form[data-ajax]').forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const out = $('output, .msg', form), btn = $('button[type=submit]', form);
    btn && (btn.disabled = true);
    try {
      const r = await fetch(form.action, {method: 'POST', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: new FormData(form)});
      const d = await r.json().catch(() => ({}));
      if (out) {
        out.textContent = d.message || Object.values(d.errors || {}).flat()[0] || '';
        out.classList.toggle('bad', !r.ok);
      }
      if (r.ok) { form.reset(); form.dispatchEvent(new CustomEvent('sf:done', {detail: d})); }
    } catch (_) { form.submit(); }
    btn && (btn.disabled = false);
  }));

  /* ── Countdown: [data-countdown="ISO date"] with [data-cd=d|h|m|s] ─── */
  $$('[data-countdown]').forEach(el => {
    const end = Date.parse(el.dataset.countdown), digits = el.dataset.bn === '1';
    const fmt = v => { const s = String(v).padStart(2, '0'); return digits ? s.replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) : s; };
    const tick = () => {
      let left = Math.max(0, Math.floor((end - Date.now()) / 1000));
      if (!left) { el.closest('[data-countdown-wrap]')?.setAttribute('hidden', ''); return; }
      const parts = {d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60};
      $$('[data-cd]', el).forEach(s => s.firstChild.nodeValue = fmt(parts[s.dataset.cd]));
      setTimeout(tick, 1000);
    };
    tick();
  });

  /* ── Product page: table of contents highlight ─────────────────────── */
  const toc = $$('.toc a[href^="#"]');
  if (toc.length && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) toc.forEach(a => a.classList.toggle('on', a.getAttribute('href') === '#' + en.target.id));
    }), {rootMargin: '-30% 0px -60% 0px'});
    toc.forEach(a => { const s = $(a.getAttribute('href')); s && io.observe(s); });
  }

  /* ── Order bumps: keep the shown total in step with the ticked boxes ── */
  $$('[data-total]').forEach(total => {
    const form = total.closest('form'), base = +total.dataset.total;
    const fmt = total.dataset.format ? JSON.parse(total.dataset.format) : null;
    const update = () => {
      let sum = base;
      $$('input[data-bump-price]', form).forEach(c => { if (c.checked) sum += +c.dataset.bumpPrice; });
      const text = fmt ? fmt.pattern.replace('{n}', Number(sum * fmt.rate).toLocaleString(fmt.locale, {minimumFractionDigits: fmt.decimals, maximumFractionDigits: fmt.decimals})) : sum;
      $$('[data-total-text]', form).forEach(t => t.textContent = text);
    };
    $$('input[data-bump-price]', form).forEach(c => c.addEventListener('change', update));
  });

  /* ── Submit buttons: one click only ─────────────────────────────────── */
  $$('form[data-once]').forEach(f => f.addEventListener('submit', () => setTimeout(() => $$('button[type=submit]', f).forEach(b => b.disabled = true), 0)));
})();
