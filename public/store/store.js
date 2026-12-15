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
    const digits = el.dataset.bn === '1';
    let end = Date.parse(el.dataset.countdown);
    if (el.dataset.evergreen) { // per-visitor deadline, started on the first visit
      const key = el.dataset.cdKey; let saved = NaN;
      try { saved = parseInt(localStorage.getItem(key), 10); } catch (_) {}
      if (!saved) { saved = Date.now() + el.dataset.evergreen * 3600e3; try { localStorage.setItem(key, saved); } catch (_) {} }
      end = saved;
    }
    if (!end) return;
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
    const form = total.closest('form');
    const fmt = total.dataset.format ? JSON.parse(total.dataset.format) : null;
    const update = () => {
      let sum = +total.dataset.total; // the price tier picker can change it
      $$('input[data-bump-price]', form).forEach(c => { if (c.checked) sum += +c.dataset.bumpPrice; });
      const text = fmt ? fmt.pattern.replace('{n}', Number(sum * fmt.rate).toLocaleString(fmt.locale, {minimumFractionDigits: 0, maximumFractionDigits: fmt.decimals})) : sum;
      $$('[data-total-text]', form).forEach(t => t.textContent = text);
      $$('[data-sum-total]').forEach(t => t.textContent = text);
    };
    $$('input[data-bump-price]', form).forEach(c => c.addEventListener('change', update));
    form.addEventListener('sf:recalc', update);
  });

  /* ── Price tiers (licence / version): swap prices and the chosen tier into every buy form ── */
  $$('[data-tiers]').forEach(box => {
    const fmt = JSON.parse(box.dataset.format);
    const show = n => n <= 0 ? box.dataset.free : fmt.pattern.replace('{n}', Number(n * fmt.rate).toLocaleString(fmt.locale, {minimumFractionDigits: 0, maximumFractionDigits: fmt.decimals}));
    box.addEventListener('change', () => {
      const r = $('input[name=tier]:checked', box);
      if (!r) return;
      const price = +r.dataset.price, was = +r.dataset.regular;
      $$('[data-variant-input]').forEach(i => i.value = r.value);
      $$('[data-tier-price]').forEach(t => t.textContent = show(price));
      $$('[data-tier-was]').forEach(t => { t.hidden = !(was > price); t.textContent = was > price ? show(was) : ''; });
      $$('[data-tier-name]').forEach(t => t.textContent = r.dataset.name);
      $$('.ic-co [data-total]').forEach(t => { t.dataset.total = price; t.closest('form').dispatchEvent(new Event('sf:recalc')); });
      $$('[data-fbt-self]').forEach(c => { c.dataset.fbtPrice = price; c.closest('form').dispatchEvent(new Event('change')); });
    });
  });

  /* ── Submit buttons: one click only ─────────────────────────────────── */
  $$('form[data-once]').forEach(f => f.addEventListener('submit', () => setTimeout(() => $$('button[type=submit]', f).forEach(b => b.disabled = true), 0)));

  /* ── Filter forms: a changed select applies at once ─────────────────── */
  $$('form[data-autosubmit]').forEach(f => f.addEventListener('change', e => { if (e.target.matches('select')) f.requestSubmit ? f.requestSubmit() : f.submit(); }));

  /* ── Checkout forms: save contact details as they are typed, so an abandoned-cart reminder can be sent ── */
  $$('form[data-capture]').forEach(form => {
    let sent = '';
    const capture = () => {
      const f = new FormData(form), body = new FormData();
      ['name', 'email', 'phone', '_token'].forEach(k => body.append(k, f.get(k) || ''));
      body.append('marketing_consent', f.get('marketing_consent') ? 1 : 0);
      const key = [...body.values()].join('|');
      if (key === sent || (!(form.email?.checkValidity() && f.get('email')) && (f.get('phone') || '').length < 10)) return;
      sent = key;
      fetch(form.dataset.capture, {method: 'POST', body, headers: {Accept: 'application/json'}, keepalive: true}).catch(() => {});
    };
    ['email', 'phone', 'marketing_consent'].forEach(n => form.elements[n]?.addEventListener('change', capture));
    document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && capture());
  });

  /* ── Click-to-load video (no third-party requests until the visitor asks) ── */
  $$('[data-embed]').forEach(b => b.addEventListener('click', () => {
    const f = document.createElement('iframe');
    Object.assign(f, {src: b.dataset.embed, title: b.getAttribute('aria-label') || '', allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen', loading: 'lazy'});
    f.setAttribute('allowfullscreen', '');
    b.replaceWith(f);
  }));

  /* ── Product reviews: star filter, sort and "load more" from the JSON endpoint ── */
  const reviewBox = $('[data-reviews]');
  if (reviewBox) {
    const list = $('[data-list]', reviewBox), more = $('[data-more]', reviewBox), all = $('.rtools [data-stars=""]', reviewBox);
    // The page shows the first 5 reviews; the endpoint pages by 10, so the first "more" reloads page 1.
    const state = {sort: 'newest', stars: '', page: 1, fresh: true};
    const star = '<svg class="ic" aria-hidden="true"><use href="' + ($('use', reviewBox)?.getAttribute('href') || '').split('#')[0] + '#i-starf"/></svg>';
    const stars = n => '<span class="stars">' + [1, 2, 3, 4, 5].map(i => star.replace('class="ic"', i > n ? 'class="ic dim"' : 'class="ic"')).join('') + '</span>';
    const date = d => new Date(d).toLocaleDateString(list.dataset.locale, {day: 'numeric', month: 'long', year: 'numeric'});
    const card = r => `<article class="rv"><header>${stars(r.rating)}<b>${esc(r.name)}</b>${r.verified ? `<span class="vb">${esc(list.dataset.verified)}</span>` : ''}<time datetime="${esc(r.date)}">${esc(date(r.date))}</time></header>`
      + (r.title ? `<h3>${esc(r.title)}</h3>` : '') + (r.body ? `<p>${esc(r.body)}</p>` : '')
      + (r.reply ? `<div class="reply"><b>${esc(list.dataset.reply)}</b><p>${esc(r.reply)}</p></div>` : '') + '</article>';
    const load = async (reset) => {
      if (reset || state.fresh) { state.page = 1; reset = true; state.fresh = false; }
      const url = new URL(reviewBox.dataset.reviews, location.href);
      url.search = new URLSearchParams({sort: state.sort, page: state.page, ...(state.stars ? {stars: state.stars} : {})});
      reviewBox.setAttribute('aria-busy', 'true');
      try {
        const d = await (await fetch(url, {headers: {Accept: 'application/json'}})).json();
        list.innerHTML = (reset ? '' : list.innerHTML) + d.data.map(card).join('');
        state.page = d.next_page || state.page;
        if (!d.data.length && reset) list.innerHTML = '<p class="muted">—</p>';
        if (more) more.hidden = !d.next_page;
      } catch (_) {}
      reviewBox.removeAttribute('aria-busy');
    };
    more?.addEventListener('click', () => load(false));
    $$('[data-rsort]', reviewBox).forEach(b => b.addEventListener('click', () => {
      $$('[data-rsort]', reviewBox).forEach(x => x.classList.toggle('on', x === b));
      state.sort = b.dataset.rsort; load(true);
    }));
    $$('[data-stars]', reviewBox).forEach(b => b.addEventListener('click', () => {
      state.stars = b.dataset.stars;
      $$('.rbar', reviewBox).forEach(x => x.classList.toggle('on', x.dataset.stars === state.stars));
      if (all) all.hidden = !state.stars;
      load(true);
    }));
  }

  /* ── Product questions: "load more" ── */
  const qBox = $('[data-questions]');
  $('[data-more]', qBox || document.createElement('i'))?.addEventListener('click', async e => {
    const btn = e.currentTarget, list = $('[data-list]', qBox), url = new URL(qBox.dataset.questions, location.href);
    url.searchParams.set('page', btn.dataset.more);
    try {
      const d = await (await fetch(url, {headers: {Accept: 'application/json'}})).json();
      const shown = new Set($$('[data-id]', list).map(x => x.dataset.id));
      list.insertAdjacentHTML('beforeend', d.data.filter(q => !shown.has(String(q.id))).map(q => `<details class="q" data-id="${q.id}"><summary>${esc(q.question)}</summary><p>${esc(q.answer)}</p></details>`).join(''));
      d.next_page ? (btn.dataset.more = d.next_page) : btn.remove();
    } catch (_) {}
  });

  /* ── Copy buttons (licence keys, referral links, gift card codes) ── */
  // Footer: link groups fold on phones and stay open on wider screens.
  const fmq = matchMedia('(max-width:760px)');
  const fsync = () => $$('.ft details.fg').forEach(d => { d.open = !fmq.matches; });
  fsync(); fmq.addEventListener?.('change', fsync);
  $$('.ft details.fg > summary').forEach(s => s.addEventListener('click', e => { if (!fmq.matches) e.preventDefault(); }));

  // Checkout + product page: recent orders, five shown, "Show more" opens the rest.
  $$('[data-recent-more]').forEach(b => {
    const label = $('span', b), more = label.textContent;
    b.addEventListener('click', () => {
      const open = b.getAttribute('aria-expanded') !== 'true';
      $$('[data-more]', b.closest('.recent')).forEach(li => li.hidden = !open);
      b.setAttribute('aria-expanded', open); label.textContent = open ? b.dataset.less : more;
    });
  });

  $$('[data-copy]').forEach(b => b.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(b.dataset.copy); } catch (_) { return; }
    const was = b.innerHTML; b.textContent = b.dataset.done || '✓'; setTimeout(() => b.innerHTML = was, 1600);
  }));

  $$('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));
  /* ── Help center: live search, "was this helpful?" ─────────────────── */
  $$('[data-help-search]').forEach(form => {
    const input = $('input', form), box = $('.hres', form);
    let timer = 0, ctrl = null, idx = -1;
    const close = () => { box.hidden = true; idx = -1; };
    const run = async () => {
      const q = input.value.trim();
      if (q.length < 2) return close();
      ctrl?.abort(); ctrl = new AbortController();
      try {
        const r = await fetch(form.dataset.helpSearch + '?q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}, signal: ctrl.signal});
        const {data} = await r.json();
        box.innerHTML = data.length
          ? data.map(a => `<a href="${esc(a.url)}"><small>${esc(a.category)}</small><b>${esc(a.title)}</b><span>${esc(a.excerpt)}</span></a>`).join('')
          : `<p>${esc(form.dataset.empty)}</p>`;
        box.hidden = false; idx = -1;
      } catch (e) { /* aborted or offline */ }
    };
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 220); });
    input.addEventListener('keydown', e => {
      const links = $$('a', box);
      if (e.key === 'Escape') return close();
      if (!links.length || !['ArrowDown', 'ArrowUp', 'Enter'].includes(e.key)) return;
      if (e.key === 'Enter') { if (idx >= 0) { e.preventDefault(); location.href = links[idx].href; } return; }
      e.preventDefault();
      idx = (idx + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      links.forEach((l, i) => l.classList.toggle('on', i === idx));
      links[idx].scrollIntoView({block: 'nearest'});
    });
    form.addEventListener('submit', e => { e.preventDefault(); run(); });
    document.addEventListener('click', e => { if (!form.contains(e.target)) close(); });
  });

  $$('[data-vote]').forEach(box => $$('[data-helpful]', box).forEach(btn => btn.addEventListener('click', async () => {
    $$('[data-helpful]', box).forEach(b => b.disabled = true);
    const body = new FormData(); body.append('helpful', btn.dataset.helpful);
    try {
      const r = await fetch(box.dataset.vote, {method: 'POST', body, headers: {'X-CSRF-TOKEN': csrf(), Accept: 'application/json'}});
      const j = await r.json();
      $('output', box).textContent = j.message || '';
      $$('.row', box).forEach(n => n.remove());
    } catch (e) { $$('[data-helpful]', box).forEach(b => b.disabled = false); }
  })));

  /* ── File inputs: list chosen files (max 3) ─────────────────────────── */
  $$('input[type=file][data-files]').forEach(input => input.addEventListener('change', () => {
    const out = input.closest('.fld, div')?.querySelector('.upl-list');
    if (out) out.textContent = [...input.files].slice(0, 3).map(f => f.name).join(' · ');
  }));

  /* ── Affiliate: build a referral link for any page ──────────────────── */
  $$('[data-reflink]').forEach(box => {
    const input = $('input', box), btn = $('button', box), out = box.nextElementSibling;
    const base = new URL(box.dataset.base);
    input.addEventListener('input', () => {
      let url = null;
      try { url = new URL(input.value.trim(), base); } catch (e) { /* not a URL yet */ }
      const ok = url && url.host === base.host;
      if (ok) url.searchParams.set('ref', box.dataset.reflink);
      btn.disabled = !ok; btn.dataset.copy = ok ? url.href : '';
      if (out) out.textContent = ok ? url.href : '';
    });
  });
  /* ── Light / dark mode: follows the system until the visitor picks one ─ */
  const sysDark = matchMedia('(prefers-color-scheme: dark)');
  $$('[data-theme-toggle]').forEach(btn => btn.addEventListener('click', () => {
    const root = document.documentElement;
    const now = root.getAttribute('data-theme') || (sysDark.matches ? 'dark' : 'light');
    const next = now === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('sf-theme', next); } catch (_) { /* private mode */ }
    $$('meta[name="theme-color"]').forEach(m => m.setAttribute('content', next === 'dark' ? '#0D0A2B' : '#FFFFFF'));
  }));
  /* ── Frequently bought together: live total ─────────────────────────── */
  $$('[data-fbt]').forEach(form => {
    const out = $('[data-fbt-total]', form);
    const fmt = (() => { try { return JSON.parse(out.dataset.format); } catch (_) { return null; } })();
    const update = () => {
      const sum = $$('[data-fbt-price]', form).filter(i => i.checked).reduce((t, i) => t + parseFloat(i.dataset.fbtPrice || 0), 0);
      if (fmt) out.textContent = fmt.pattern.replace('{n}', Number(sum * fmt.rate).toLocaleString(fmt.locale, {minimumFractionDigits: 0, maximumFractionDigits: fmt.decimals}));
    };
    form.addEventListener('change', update);
  });

  /* ── Marketing popups: modal / slide-in / bar with delay, scroll, exit or immediate triggers ── */
  const store = {
    get: k => { try { return localStorage.getItem(k); } catch (_) { return null; } },
    set: (k, v) => { try { localStorage.setItem(k, v); } catch (_) {} },
  };
  const firstSeen = +store.get('sf-first') || (store.set('sf-first', Date.now()), Date.now());
  const isNew = Date.now() - firstSeen < 30 * 60e3; // a "new visitor" during their first half hour
  let modalOpen = null;
  $$('[data-popup]').forEach(el => {
    let cfg; try { cfg = JSON.parse(el.dataset.popup); } catch (_) { return; }
    // "0 days" = once per visit (this tab session); otherwise once per N days. Closing or signing up counts.
    const sess = !cfg.frequency_days;
    const shownAt = sess ? (() => { try { return +sessionStorage.getItem(cfg.storage_key); } catch (_) { return 0; } })() : +store.get(cfg.storage_key);
    if (shownAt && (sess || Date.now() - shownAt < cfg.frequency_days * 864e5)) return;
    if (cfg.new_visitors_only && !isNew) return;
    const track = ev => fetch(cfg.track_url.replace('__event__', ev), {method: 'POST', keepalive: true, headers: {'X-CSRF-TOKEN': csrf(), Accept: 'application/json'}}).catch(() => {});
    let opened = false, lastFocus = null;
    const remember = () => { if (sess) { try { sessionStorage.setItem(cfg.storage_key, Date.now()); } catch (_) {} } else store.set(cfg.storage_key, Date.now()); };
    const close = () => {
      el.classList.remove('in'); remember();
      setTimeout(() => el.hidden = true, reduced ? 0 : 220);
      if (cfg.kind === 'modal') { modalOpen = null; document.documentElement.classList.remove('pop-lock'); lastFocus?.focus?.(); }
      if (cfg.kind === 'bar') document.documentElement.style.removeProperty('--barh');
    };
    const open = () => {
      if (opened || (cfg.kind === 'modal' && modalOpen)) return;
      opened = true; el.hidden = false; track('view');
      if (cfg.kind === 'modal') { modalOpen = el; lastFocus = document.activeElement; document.documentElement.classList.add('pop-lock'); }
      requestAnimationFrame(() => {
        el.classList.add('in');
        if (cfg.kind === 'modal') ($('input.f', el) || $('[data-pop-close]', el)).focus({preventScroll: true});
        if (cfg.kind === 'bar') document.documentElement.style.setProperty('--barh', el.offsetHeight + 'px');
      });
      if (cfg.kind !== 'bar') remember(); // a bar stays on every page until it is closed
    };
    $$('[data-pop-close]', el).forEach(b => b.addEventListener('click', close));
    $$('[data-pop-click]', el).forEach(b => b.addEventListener('click', () => track('click')));
    el.addEventListener('click', e => { if (e.target === el && cfg.kind === 'modal') close(); });
    el.addEventListener('keydown', e => {
      if (e.key === 'Escape') close();
      if (e.key === 'Tab' && cfg.kind === 'modal') { // keep focus inside the dialog
        const f = $$('a[href],button:not([disabled]),input:not(.hp)', el).filter(x => x.offsetParent);
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
      }
    });
    $('[data-pop-signup]', el)?.addEventListener('sf:done', () => { track('signup'); remember(); setTimeout(close, 2600); });
    const v = cfg.trigger_value || 0;
    if (cfg.trigger === 'immediate') open();
    else if (cfg.trigger === 'delay') setTimeout(open, Math.max(0, v) * 1000);
    else if (cfg.trigger === 'scroll') {
      const pct = Math.min(95, Math.max(5, v || 50));
      const onScroll = () => {
        const h = document.documentElement.scrollHeight - innerHeight;
        if (h > 0 && scrollY / h * 100 >= pct) { removeEventListener('scroll', onScroll); open(); }
      };
      addEventListener('scroll', onScroll, {passive: true});
    } else if (cfg.trigger === 'exit') {
      if (matchMedia('(hover: hover) and (pointer: fine)').matches) {
        document.addEventListener('mouseout', e => { if (!e.relatedTarget && e.clientY <= 8) open(); });
      } else { // phones have no exit intent: show after a long read or a quick scroll back up
        let maxY = 0;
        setTimeout(() => addEventListener('scroll', () => { maxY = Math.max(maxY, scrollY); if (maxY > 1200 && maxY - scrollY > 500) open(); }, {passive: true}), 8000);
      }
    }
  });

  /* ── Social proof: real recent orders, a few per page view ─────────── */
  const sp = $('[data-social-proof]');
  if (sp) (async () => {
    let d; try { d = await (await fetch(sp.dataset.socialProof, {headers: {Accept: 'application/json'}})).json(); } catch (_) { return; }
    const page = sp.dataset.page || '';
    if (!d.enabled || !d.items?.length || (d.settings.hide_on || []).some(h => page === h || page.startsWith(h + '.'))) return;
    if (store.get('sf-sp-off') > Date.now()) return;
    const cfg = d.settings, items = d.items.slice().sort(() => Math.random() - .5);
    let shown = 0, timer = 0;
    const show = () => {
      if (shown >= Math.min(cfg.per_page_max || 4, items.length) || modalOpen || document.hidden) { if (shown < (cfg.per_page_max || 4) && shown < items.length) timer = setTimeout(show, 3000); return; }
      const it = items[shown++];
      $('[data-sp-who]', sp).textContent = it.place ? sp.dataset.from.replace(':name', it.name).replace(':place', it.place) : it.name;
      $('[data-sp-what]', sp).textContent = it.product;
      $('[data-sp-ago]', sp).textContent = it.ago;
      $('[data-sp-link]', sp).href = it.url;
      const box = $('[data-sp-img]', sp);
      if (it.image) box.innerHTML = '<img src="' + encodeURI(it.image) + '" alt="" width="56" height="56">';
      sp.hidden = false; requestAnimationFrame(() => sp.classList.add('in'));
      setTimeout(() => { sp.classList.remove('in'); setTimeout(() => sp.hidden = true, 300); }, 6500);
      timer = setTimeout(show, Math.max(8, cfg.interval || 25) * 1000);
    };
    $('[data-sp-close]', sp).addEventListener('click', () => {
      clearTimeout(timer); sp.classList.remove('in'); sp.hidden = true;
      store.set('sf-sp-off', Date.now() + 864e5); // quiet for a day
    });
    timer = setTimeout(show, Math.max(2, cfg.first_delay || 8) * 1000);
  })();
})();
