// VidyaSetu - tiny progressive-enhancement script (no external libraries)
document.addEventListener('click', function (e) {
  var el = e.target.closest('[data-confirm]');
  if (el && !window.confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); }
});
document.addEventListener('click', function (e) { if (e.target.closest('[data-print]')) window.print(); });
document.querySelectorAll('[data-markall]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var v = btn.getAttribute('data-markall');
    document.querySelectorAll('input[type=radio][value="' + v + '"]').forEach(function (r) { r.checked = true; });
    updateCounts();
  });
});
function updateCounts() {
  var out = document.getElementById('att-counts'); if (!out) return;
  var c = { P: 0, A: 0, L: 0 };
  document.querySelectorAll('input[type=radio]:checked').forEach(function (r) { if (c[r.value] !== undefined) c[r.value]++; });
  out.textContent = 'Present ' + c.P + ' | Absent ' + c.A + ' | Late ' + c.L;
}
document.addEventListener('change', function (e) { if (e.target.matches('input[type=radio]')) updateCounts(); });
updateCounts();
document.querySelectorAll('[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });
// lectures: add more link boxes, list chosen files
(function () {
  var add = document.getElementById('add-link'), box = document.getElementById('link-list');
  if (add && box) add.addEventListener('click', function () {
    var row = box.querySelector('.link-row').cloneNode(true);
    row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    box.appendChild(row); row.querySelector('input').focus();
  });
  var fbox = document.getElementById('file-box'), addf = document.getElementById('add-file'), out = document.getElementById('file-list');
  function summary() {
    if (!fbox || !out) return;
    var n = [];
    fbox.querySelectorAll('input[type=file]').forEach(function (fi) { [].forEach.call(fi.files, function (f) { n.push(f.name + ' (' + (f.size / 1048576).toFixed(1) + ' MB)'); }); });
    out.textContent = n.length ? n.length + ' file(s) selected: ' + n.join(', ') : '';
  }
  if (fbox) fbox.addEventListener('change', summary);
  if (fbox && addf) addf.addEventListener('click', function () {
    var i = fbox.querySelector('input[type=file]').cloneNode(); i.value = ''; i.style.marginTop = '8px';
    fbox.appendChild(i); i.click();
  });
})();

// Motion: header shadow, reveal on scroll, number count-up and the home-page "live board".
// Everything is visible without JavaScript, and all of it is skipped when the user prefers reduced motion.
(function () {
  var head = document.querySelector('.site-header');
  if (head) {
    var onScroll = function () { head.classList.toggle('scrolled', window.scrollY > 8); };
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
  }
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) return;

  function each(sel, fn) { Array.prototype.forEach.call(document.querySelectorAll(sel), fn); }
  // Run fn once when the element reaches the screen. Elements that were jumped past (anchor, End key, fast scroll)
  // also count, so nothing can stay hidden.
  var waiting = [], queued = false;
  function check() {
    queued = false;
    var limit = window.innerHeight * 0.95;
    waiting = waiting.filter(function (w) {
      if (!w.el.getClientRects().length || w.el.getBoundingClientRect().top > limit) return true;
      w.fn(w.el); return false;
    });
  }
  function schedule() { if (!queued) { queued = true; window.setTimeout(check, 60); } }
  function whenSeen(el, fn) { waiting.push({ el: el, fn: fn }); schedule(); }
  window.addEventListener('scroll', schedule, { passive: true });
  window.addEventListener('resize', schedule);
  window.addEventListener('load', schedule);

  // reveal blocks that start below the fold
  var blocks = '.section .sh, .facts .container>div, .versus>div, .bento>article, .roles-tabs, .dayplan>.dp-row, .bells>li, .qa>aside, .faq>details, .values>.value, ' +
    '.steps4>div, .role-card, .feature, .timeline>.tl-item, .split>*, .numbers>div, .compare, .trust>span, .cta-band .container, .post-feature';
  each(blocks, function (el) {
    var below = el.getBoundingClientRect().top > window.innerHeight * 0.92;
    if (below) {
      var index = Array.prototype.indexOf.call(el.parentNode.children, el);
      el.style.setProperty('--d', (Math.min(index, 6) * 70) + 'ms');
      el.classList.add('reveal');
    }
    whenSeen(el, function () {
      el.classList.add('seen');
      if (!below) return;
      el.classList.add('in');
      el.addEventListener('animationend', function done(ev) {
        if (ev.target !== el) return;
        el.classList.remove('reveal', 'in'); el.removeEventListener('animationend', done);
      });
    });
  });

  // numbers count up the first time they are seen
  each('[data-count], .stat-v, .numbers b', function (el) {
    var text = el.textContent.trim(), m = text.match(/^(\d[\d,]*(?:\.(\d+))?)(%?)$/);
    if (!m) return;
    var end = parseFloat(m[1].replace(/,/g, '')), places = m[2] ? m[2].length : 0;
    if (!end) return;
    whenSeen(el, function () {
      var start = null;
      function step(t) {
        if (start === null) start = t;
        var k = Math.min(1, (t - start) / 900), v = end * (1 - Math.pow(1 - k, 3));
        el.textContent = k < 1 ? v.toLocaleString('en-US', { minimumFractionDigits: places, maximumFractionDigits: places }) + m[3] : text;
        if (k < 1) window.requestAnimationFrame(step);
      }
      window.requestAnimationFrame(step);
    });
  });

  // home page: periods being marked, one after another (runs once)
  var board = document.querySelector('.board');
  if (board) whenSeen(board, function () {
    var count = document.getElementById('board-count');
    Array.prototype.forEach.call(board.querySelectorAll('.cell[data-next]'), function (cell, i) {
      window.setTimeout(function () {
        var note = cell.getAttribute('data-note'), absent = parseInt(note, 10);
        cell.classList.add('flip');
        window.setTimeout(function () {
          cell.classList.remove('live'); cell.classList.add(cell.getAttribute('data-next'));
          cell.querySelector('em').textContent = note;
          if (count && /absent/.test(note)) count.textContent = parseInt(count.textContent, 10) + absent;
        }, 270);
      }, 2800 + i * 1200);
    });
  });
})();

// "Set password" fields: show/hide, and tell the user before submitting if the two entries differ.
(function () {
  document.addEventListener('change', function (e) {
    if (!e.target.matches('[data-showpw]')) return;
    e.target.form.querySelectorAll('[data-pw]').forEach(function (i) { i.type = e.target.checked ? 'text' : 'password'; });
  });
  document.addEventListener('input', function (e) {
    if (!e.target.matches('[data-pw]')) return;
    e.target.form.querySelectorAll('[data-pw-confirm]').forEach(function (c) {
      var first = e.target.form.elements[c.getAttribute('data-pw-confirm')];
      c.setCustomValidity(first && first.value !== c.value ? 'The two passwords do not match.' : '');
    });
  });
})();

// Pagination: after changing page, bring the top of that list into view instead of the top of the site.
(function () {
  var pager = /^#pg\d?$/.test(location.hash) && document.getElementById(location.hash.slice(1));
  if (!pager) return;
  var box = pager.closest('.card') || pager.parentElement;
  window.requestAnimationFrame(function () { box.scrollIntoView({ block: 'start', behavior: 'auto' }); });
})();

// Lecture player: YouTube links and uploaded videos play in a pop-up on the portal. When a video ends, the lecture's
// MCQ test is offered. The YouTube frame may not open windows or leave this page.
(function () {
  var YT = 'https://www.youtube-nocookie.com';
  function make(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function clock(s) { s = Math.max(0, Math.floor(s || 0)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-play]'); if (!b) return;
    var kind = b.getAttribute('data-play'), src = b.getAttribute('data-src'), lecture = b.getAttribute('data-lecture'), test = b.getAttribute('data-test');
    if (kind === 'yt' && !/^[A-Za-z0-9_-]{11}$/.test(src)) return;
    if (kind === 'file' && !/^\/file\/lecture\/\d+$/.test(src)) return;
    var hi = document.documentElement.lang === 'hi', start = parseInt(b.getAttribute('data-start'), 10) || 0, watched = false, timers = [], listener = null;
    var pop = make('dialog', 'video-pop'), head = make('div', 'vp-head'), names = make('div'), close = make('button', 'vp-btn vp-close', '\u2715');
    names.appendChild(make('b', '', b.getAttribute('data-title') || 'Lecture video')); names.appendChild(make('small', '', b.getAttribute('data-sub') || ''));
    close.type = 'button'; close.setAttribute('aria-label', hi ? 'बंद करें' : 'Close');
    var stage = make('div', 'vp-frame'), bar = make('div', 'vp-controls'), foot = make('div', 'vp-foot');
    head.appendChild(names); head.appendChild(close); pop.appendChild(head); pop.appendChild(stage); pop.appendChild(bar); pop.appendChild(foot);
    if (test) foot.appendChild(make('p', 'vp-hint', (hi ? 'वीडियो पूरा होने पर टेस्ट खुलेगा: ' : 'The test opens when the video ends: ') + (b.getAttribute('data-testinfo') || '')));

    function stop() { timers.forEach(clearInterval); timers = []; if (listener) { window.removeEventListener('message', listener); listener = null; } }
    function report() {
      if (!lecture || watched) return Promise.resolve();
      watched = true;
      return fetch('/student/watched', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ _csrf: b.getAttribute('data-csrf'), lecture: lecture }) }).catch(function () { watched = false; });
    }
    function ended() {
      stop(); if (document.fullscreenElement) document.exitFullscreen();
      stage.textContent = ''; bar.textContent = ''; foot.textContent = '';
      var end = make('div', 'vp-end'), again = make('button', 'btn', hi ? 'दोबारा देखें' : 'Watch again');
      end.appendChild(make('span', 'vp-tick', '\u2713')); end.appendChild(make('h3', '', hi ? 'पाठ पूरा हुआ' : 'Lecture finished'));
      var row = make('div', 'vp-actions'); again.type = 'button'; again.addEventListener('click', function () { stage.textContent = ''; play(); });
      report().then(function () {
        if (!test) return;
        var go = make('a', 'btn btn-accent btn-lg', hi ? 'टेस्ट खोलें' : 'Open the MCQ test'); go.href = test; row.insertBefore(go, row.firstChild); go.focus();
      });
      if (test) end.appendChild(make('p', '', b.getAttribute('data-testinfo') || ''));
      row.appendChild(again); end.appendChild(row); stage.appendChild(end);
    }
    function manualFinish() { // used only when the player cannot tell us that the video ended
      if (!lecture || foot.querySelector('.vp-done')) return;
      var d = make('button', 'btn btn-sm vp-done', hi ? 'मैंने पूरा वीडियो देख लिया' : 'I have finished watching'); d.type = 'button'; d.addEventListener('click', ended); foot.appendChild(d);
    }
    function play() {
      bar.textContent = ''; stage.textContent = '';
      if (kind === 'file') {
        var v = make('video'); v.controls = true; v.autoplay = true; v.setAttribute('playsinline', ''); v.setAttribute('controlslist', 'nodownload'); v.src = src;
        v.addEventListener('ended', ended); v.addEventListener('error', manualFinish); stage.appendChild(v); return;
      }
      var frame = make('iframe'), state = -1, duration = 0, now = 0, muted = false, heard = false, dragging = false;
      frame.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');
      frame.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
      frame.setAttribute('allowfullscreen', ''); frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      frame.title = names.firstChild.textContent;
      // controls=0 turns off YouTube's own bar; the buttons below the video are ours
      frame.src = YT + '/embed/' + src + '?autoplay=1&controls=0&rel=0&playsinline=1&iv_load_policy=3&fs=0&enablejsapi=1&origin=' + encodeURIComponent(location.origin) + (start ? '&start=' + start : '');
      stage.appendChild(frame);
      function send(msg) { if (frame.contentWindow) frame.contentWindow.postMessage(JSON.stringify(msg), YT); }
      function cmd(func, args) { send({ event: 'command', func: func, args: args || [] }); }
      var pp = make('button', 'vp-btn', '\u275A\u275A'), time = make('span', 'vp-time', '0:00'), seek = make('input', 'vp-seek'), mute = make('button', 'vp-btn', '\uD83D\uDD0A'), full = make('button', 'vp-btn', '\u26F6');
      pp.type = mute.type = full.type = 'button'; seek.type = 'range'; seek.min = 0; seek.max = 1000; seek.value = 0;
      pp.setAttribute('aria-label', 'Play or pause'); mute.setAttribute('aria-label', 'Sound on or off'); full.setAttribute('aria-label', 'Full screen'); seek.setAttribute('aria-label', 'Move in the video');
      [pp, seek, time, mute, full].forEach(function (n) { bar.appendChild(n); });
      pp.addEventListener('click', function () { cmd(state === 1 || state === 3 ? 'pauseVideo' : 'playVideo'); });
      mute.addEventListener('click', function () { cmd(muted ? 'unMute' : 'mute'); muted = !muted; mute.textContent = muted ? '\uD83D\uDD07' : '\uD83D\uDD0A'; });
      full.addEventListener('click', function () { if (document.fullscreenElement) document.exitFullscreen(); else if (pop.requestFullscreen) pop.requestFullscreen(); });
      seek.addEventListener('input', function () { dragging = true; if (duration) time.textContent = clock(duration * seek.value / 1000) + ' / ' + clock(duration); });
      seek.addEventListener('change', function () { if (duration) cmd('seekTo', [duration * seek.value / 1000, true]); dragging = false; });
      listener = function (ev) {
        if (ev.origin !== YT || ev.source !== frame.contentWindow) return;
        var data; try { data = JSON.parse(ev.data); } catch (x) { return; }
        var info = data.info;
        if (data.event === 'onStateChange') state = info;
        else if (info && typeof info === 'object') {
          if (typeof info.playerState === 'number') state = info.playerState;
          if (typeof info.duration === 'number' && info.duration > 0) duration = info.duration;
          if (typeof info.currentTime === 'number') now = info.currentTime;
          if (typeof info.muted === 'boolean') { muted = info.muted; mute.textContent = muted ? '\uD83D\uDD07' : '\uD83D\uDD0A'; }
        } else return;
        heard = true;
        pp.textContent = state === 1 || state === 3 ? '\u275A\u275A' : '\u25B6';
        if (duration && !dragging) { seek.value = Math.round(now / duration * 1000); time.textContent = clock(now) + ' / ' + clock(duration); }
        if (state === 0) ended();
      };
      window.addEventListener('message', listener);
      var tries = 0;
      timers.push(setInterval(function () { // introduce ourselves until the player answers
        if (heard) return; send({ event: 'listening', id: 'vs-player', channel: 'widget' }); cmd('addEventListener', ['onStateChange']);
        if (++tries === 32) manualFinish();
      }, 250));
    }
    close.addEventListener('click', function () { pop.close(); });
    pop.addEventListener('click', function (ev) { if (ev.target === pop) pop.close(); }); // click on the dark area
    pop.addEventListener('close', function () { stop(); pop.remove(); if (watched) location.reload(); else b.focus(); });
    document.body.appendChild(pop); pop.showModal(); play();
  });
})();

// MCQ test: countdown, answers saved as they are chosen, automatic submit when the time ends.
(function () {
  var box = document.getElementById('quiz-timer'), form = document.getElementById('quiz-form'); if (!box || !form) return;
  var left = parseInt(box.getAttribute('data-left'), 10), total = parseInt(box.getAttribute('data-total'), 10), began = Date.now(), sent = false, wait = null;
  var out = box.querySelector('b'), bar = box.querySelector('i'), done = document.getElementById('quiz-done');
  function tick() {
    var s = Math.max(0, left - Math.floor((Date.now() - began) / 1000));
    out.textContent = ('0' + Math.floor(s / 60)).slice(-2) + ':' + ('0' + (s % 60)).slice(-2);
    bar.style.width = Math.max(0, Math.min(100, s / total * 100)) + '%';
    box.classList.toggle('warn', s <= Math.min(60, total / 5));
    if (s === 0 && !sent) { sent = true; box.classList.add('over'); form.submit(); }
  }
  function save() {
    var data = new FormData(form); data.set('action', 'save');
    fetch(form.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: data })
      .then(function (r) { box.classList.toggle('unsaved', r.status !== 204); }).catch(function () { box.classList.add('unsaved'); });
  }
  form.addEventListener('change', function () {
    if (done) done.textContent = [].filter.call(form.querySelectorAll('input[type=radio]:checked'), function (i) { return i.value !== ''; }).length;
    clearTimeout(wait); wait = setTimeout(save, 250);
  });
  setInterval(tick, 500); tick();
})();

// A short shower of confetti after passing a test (not when the reader prefers less motion).
(function () {
  if (!document.querySelector('[data-confetti]') || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
  var colours = ['#6c63ff', '#ff5c8a', '#ffc857', '#2cc58a', '#37b6c9'], layer = document.createElement('div'); layer.className = 'confetti'; layer.setAttribute('aria-hidden', 'true');
  for (var i = 0; i < 80; i++) { var p = document.createElement('i'); p.style.left = Math.random() * 100 + '%'; p.style.background = colours[i % colours.length]; p.style.animationDelay = Math.random() * 0.8 + 's'; p.style.animationDuration = 2.2 + Math.random() * 1.6 + 's'; layer.appendChild(p); }
  document.body.appendChild(layer); setTimeout(function () { layer.remove(); }, 4800);
})();
