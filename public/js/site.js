/* Public site behaviour that doesn't need the motion bundle. */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  /* Swipe rows: dots show how many cards there are and which one is in view */
  $$('.hs').forEach(function (row) {
    var cards = $$(':scope > *', row);
    if (cards.length < 2) return;
    var dots = document.createElement('div');
    dots.className = 'hs-dots';
    dots.setAttribute('aria-hidden', 'true');
    dots.innerHTML = cards.map(function () { return '<i></i>'; }).join('');
    row.after(dots);
    var marks = dots.children, queued = false;
    function paint() {
      queued = false;
      var max = row.scrollWidth - row.clientWidth;
      var at = max > 0 ? Math.round(row.scrollLeft / max * (cards.length - 1)) : 0;
      for (var i = 0; i < marks.length; i++) marks[i].classList.toggle('on', i === at);
    }
    row.addEventListener('scroll', function () { if (!queued) { queued = true; requestAnimationFrame(paint); } }, { passive: true });
    paint();
  });

  $$('[data-faq-more]').forEach(function (b) {
    b.addEventListener('click', function () {
      var hidden = $$('.faq-item[hidden]', b.closest('.faq-list'));
      hidden.forEach(function (i) { i.hidden = false; });
      b.remove();
      if (hidden[0]) $('button', hidden[0]).focus({ preventScroll: true });
    });
  });

  $$('[data-cmp-diff]').forEach(function (c) {
    c.addEventListener('change', function () { c.closest('.cmp').classList.toggle('only-diff', c.checked); });
  });

  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var label = $('span', b), done = function (t) { var was = label.textContent; label.textContent = t; setTimeout(function () { label.textContent = was; }, 1800); };
      if (!navigator.clipboard) { window.prompt('Copy this link', b.dataset.copy); return; }
      navigator.clipboard.writeText(b.dataset.copy).then(function () { done('Copied'); }, function () { window.prompt('Copy this link', b.dataset.copy); });
    });
  });

  $$('[data-clock]').forEach(function (el) {
    var tick = function () {
      try { el.textContent = new Intl.DateTimeFormat('en-GB', { weekday: 'long', hour: 'numeric', minute: '2-digit', hour12: true, timeZone: el.dataset.clock }).format(new Date()) + ' (Pakistan)'; } catch (e) { /* keep the written time zone */ }
    };
    tick(); setInterval(tick, 20000);
  });

  /* Article contents: folded on phones, current section marked while reading */
  var toc = $('.art-toc');
  if (toc) {
    if (window.innerWidth <= 900) $('details', toc).open = false;
    var links = $$('a', toc);
    if ('IntersectionObserver' in window) {
      var seen = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) links.forEach(function (a) { a.classList.toggle('on', a.hash === '#' + e.target.id); }); });
      }, { rootMargin: '-15% 0px -70% 0px' });
      links.forEach(function (a) { var h = document.getElementById(decodeURIComponent(a.hash.slice(1))); if (h) seen.observe(h); });
    }
  }

  /* A link to one job opens it */
  if (/^#job-\d+$/.test(location.hash)) { var job = $(location.hash + ' .job-head'); if (job) job.click(); }

  /* ── Quote builder ── */
  var dialog = $('#quote-dialog'), raw = $('#quote-data');
  if (!dialog || !raw) return;
  var cfg = JSON.parse(raw.textContent), pages = +cfg.pages || 1, step = 0, ASK = 'Priced in your quote';
  var steps = $$('fieldset', dialog), out = {};
  $$('[data-q]').forEach(function (el) { out[el.dataset.q] = el; });
  var next = $('[data-quote-next]', dialog), back = $('[data-quote-back]', dialog), bar = $('.qd-prog i', dialog);
  var isNum = function (v) { return v !== null && v !== '' && isFinite(v); };
  var money = function (v) {
    try { return new Intl.NumberFormat('en-US', { style: 'currency', currency: cfg.currency || 'USD', maximumFractionDigits: 0 }).format(v); } catch (e) { return cfg.currency + ' ' + v; }
  };
  function picked(name, list) { var el = $('input[name="' + name + '"]:checked', dialog); return el ? list[+el.value] : null; }

  function build() {
    var type = picked('type', cfg.types), level = picked('level', cfg.levels), lines = [];
    if (type) lines.push([type.name, type.price]);
    if (level) lines.push(['Design level', level.price, level.name]);
    lines.push(['Pages', isNum(cfg.page_price) ? cfg.page_price * pages : null, String(pages)]);
    $$('input[name="option"]:checked', dialog).forEach(function (el) { var o = cfg.options[+el.value]; lines.push([o.name, o.price]); });
    var open = lines.filter(function (l) { return !isNum(l[1]); }).length, sum = lines.reduce(function (t, l) { return t + (isNum(l[1]) ? +l[1] : 0); }, 0);
    // A total is only shown as final when every line has a price
    return { type: type, lines: lines, total: open === lines.length ? ASK : open ? 'From ' + money(sum) : money(sum) };
  }
  function row(k, v) { var d = document.createElement('div'), t = document.createElement('dt'), s = document.createElement('dd'); t.textContent = k; s.textContent = v; d.append(t, s); return d; }
  function render() {
    var q = build();
    out.type.textContent = q.type ? q.type.name : '';
    out.pages.textContent = pages;
    out.total.textContent = out.total2.textContent = q.total;
    out.lines.replaceChildren.apply(out.lines, q.lines.slice(1, 7).map(function (l) { return row(l[0], l[2] || (isNum(l[1]) ? money(l[1]) : 'Included')); }));
    out.summary.replaceChildren.apply(out.summary, q.lines.map(function (l) { return row(l[2] ? l[0] + ': ' + l[2] : l[0], isNum(l[1]) ? money(l[1]) : 'To be quoted'); }));
  }
  function go(n) {
    step = Math.max(0, Math.min(steps.length - 1, n));
    steps.forEach(function (f, i) { f.hidden = i !== step; });
    out.step.textContent = step + 1;
    $('#qd-title').textContent = steps[step].dataset.step;
    bar.style.width = (step + 1) / steps.length * 100 + '%';
    back.hidden = step === 0;
    $('span', next).textContent = step === steps.length - 1 ? 'Send my quote request' : 'Continue';
    $('.qd-body', dialog).scrollTop = 0;
  }
  $$('[data-quote-open]').forEach(function (b) {
    b.addEventListener('click', function () { go(+b.dataset.quoteOpen || 0); render(); dialog.showModal(); });
  });
  $('[data-quote-close]', dialog).addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
  dialog.addEventListener('change', render);
  $('form', dialog).addEventListener('submit', function (e) { e.preventDefault(); });
  $$('[data-pages]', dialog).forEach(function (b) { b.addEventListener('click', function () { pages = Math.max(1, Math.min(200, pages + +b.dataset.pages)); render(); }); });
  back.addEventListener('click', function () { go(step - 1); });
  next.addEventListener('click', function () {
    if (step < steps.length - 1) { go(step + 1); return; }
    var q = build();
    var text = "I'd like a quote for:\n" + q.lines.map(function (l) { return '- ' + (l[2] ? l[0] + ': ' + l[2] : l[0]) + (isNum(l[1]) ? ' (' + money(l[1]) + ')' : ''); }).join('\n') + '\n\nTotal shown: ' + q.total + '\n\nAbout my business: ';
    location.href = cfg.contact + '?quote=' + encodeURIComponent(text) + '#contact-form';
  });
  render();
})();
