(function () {
  'use strict';

  var rest = (window.jsdwrhFront && window.jsdwrhFront.rest) || '';
  var defaultSort = (window.jsdwrhFront && window.jsdwrhFront.defaultSort) || 'direct';
  var hideUnknown = !!(window.jsdwrhFront && Number(window.jsdwrhFront.hideUnknown));
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function publicSource(item) {
    var label = (item && item.source_label) || '';
    if (hideUnknown && (!label || label === 'Unknown' || (item && item.source === 'unknown'))) return '';
    return label;
  }

  function formatCount(value) {
    var n = Number(value || 0);
    try { return n.toLocaleString('en-US'); } catch (e) { return String(n); }
  }

  function qs(root, sel) { return root.querySelector(sel); }
  function qsa(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

  function lock(on) {
    document.documentElement.classList.toggle('jsdwrh-lock', !!on);
  }

  function trap(dialog) {
    dialog.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab') return;
      var nodes = qsa(dialog, 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])').filter(function (el) {
        return !el.disabled && el.offsetParent !== null;
      });
      if (!nodes.length) return;
      var first = nodes[0], last = nodes[nodes.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });
  }

  function initRail(root) {
    if (root.getAttribute('data-jsdwrh-ready')) return;
    root.setAttribute('data-jsdwrh-ready', '1');
    var rail = qs(root, '.jsdwrh-rail');
    if (!rail) return;
    var prev = qs(root, '[data-jsdwrh-prev]');
    var next = qs(root, '[data-jsdwrh-next]');
    var range = qs(root, '[data-jsdwrh-range]');
    var track = qs(root, '[data-jsdwrh-track]');
    var home = root.getAttribute('data-home') === '1';
    var hospitality = root.getAttribute('data-presentation') === 'hospitality';
    var saved = 0;

    function step() {
      if (rail.children.length < 2) return rail.clientWidth;
      return rail.children[1].offsetLeft - rail.children[0].offsetLeft;
    }
    function update() {
      if (!rail.isConnected) return;
      var n = rail.children.length;
      var s = step() || 1;
      var vis = Math.max(1, Math.round(rail.clientWidth / s));
      var first = Math.round(rail.scrollLeft / s);
      var last = Math.min(first + vis, n);
      if (prev) prev.disabled = rail.scrollLeft < 2;
      if (next) next.disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 2;
      if (range) range.textContent = (vis > 1 ? (first + 1) + '-' + last : String(first + 1)) + ' of ' + n;
      if (track) {
        track.style.width = (100 * vis / n) + '%';
        track.style.transform = 'translateX(' + (100 * first / vis) + '%)';
      }
      if (n <= vis) {
        if (prev) prev.style.display = 'none';
        if (next) next.style.display = 'none';
      }
      if (hospitality) {
        var canScroll = rail.scrollWidth > rail.clientWidth + 2;
        if (range) range.hidden = !canScroll;
        if (track && track.parentElement) track.parentElement.hidden = !canScroll;
        var bottom = range ? range.parentElement : (track ? track.parentElement.parentElement : null);
        if (bottom) {
          var controls = Array.prototype.slice.call(bottom.children).filter(function (el) { return !el.hidden; });
          bottom.hidden = controls.length === 0;
        }
      }
    }
    function move(dir) {
      rail.scrollBy({ left: dir * step(), behavior: reduce ? 'auto' : 'smooth' });
    }
    if (next) next.addEventListener('click', function () { move(1); });
    if (prev) prev.addEventListener('click', function () { move(-1); });
    rail.addEventListener('scroll', update, { passive: true });
    rail.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault();
        move(e.key === 'ArrowLeft' ? -1 : 1);
      }
    });
    if (window.ResizeObserver) {
      var ro = new ResizeObserver(update);
      ro.observe(rail);
    }
    window.addEventListener('resize', update);
    document.addEventListener('elementor/popup/show', update);
    var tabs = root.closest('.e-n-tabs, .elementor-tabs, .elementor-widget-n-tabs');
    if (tabs) {
      tabs.addEventListener('click', function () { setTimeout(update, 50); });
    }
    if (window.IntersectionObserver) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) { if (entry.isIntersecting) update(); });
      });
      io.observe(root);
    }
    update();

    var dialog = root.nextElementSibling && root.nextElementSibling.matches('[data-jsdwrh-dialog]') ? root.nextElementSibling : document.getElementById(root.id + '-dialog');
    var detail = document.getElementById(root.id + '-detail');
    if (dialog) trap(dialog);
    if (detail) {
      trap(detail);
      var railClose = qs(detail, '[data-jsdwrh-detail-close]');
      if (railClose) railClose.addEventListener('click', function () { detail.close(); });
    }

    var state = { cursor: '', limit: 3, items: [], total: 0, abort: null };

    function fillSelect(sel, values, blank) {
      if (!sel) return;
      var current = sel.value;
      sel.innerHTML = '';
      var opt = document.createElement('option');
      opt.value = '';
      opt.textContent = blank;
      sel.appendChild(opt);
      var hospitality = !!(window.jsdwrhFront && window.jsdwrhFront.presentation === 'hospitality');
      var ordered = values.slice();
      if (hospitality) {
        ordered.sort(function (a, b) {
          var av = (a && typeof a === 'object') ? (a.value || '') : a;
          var bv = (b && typeof b === 'object') ? (b.value || '') : b;
          if (av === 'direct' && bv !== 'direct') return -1;
          if (bv === 'direct' && av !== 'direct') return 1;
          return 0;
        });
      }
      ordered.forEach(function (v) {
        var value = (v && typeof v === 'object') ? (v.value || '') : v;
        var label = (v && typeof v === 'object') ? (v.label || v.value || '') : v;
        if (hideUnknown && (value === 'unknown' || label === 'Unknown' || !value)) return;
        var o = document.createElement('option');
        o.value = value;
        o.textContent = label;
        sel.appendChild(o);
      });
      sel.value = current;
    }

    function cardEl(item, full) {
      var article = document.createElement('article');
      article.className = 'jsdwrh-card';
      if (item.id) article.id = 'review-' + item.id;
      var row = document.createElement('div');
      row.className = 'jsdwrh-row';
      var stars = document.createElement('span');
      stars.className = 'jsdwrh-stars';
      var r = Math.round(item.rating || 0);
      stars.setAttribute('aria-label', (item.rating || 0) + ' out of 5');
      stars.textContent = '★★★★★'.slice(0, r) + '☆☆☆☆☆'.slice(0, 5 - r);
      var src = document.createElement('span');
      src.className = 'jsdwrh-source';
      src.textContent = publicSource(item);
      row.appendChild(stars);
      row.appendChild(src);
      article.appendChild(row);
      if (item.title) {
        var h = document.createElement('h3');
        h.textContent = item.title;
        article.appendChild(h);
      }
      var p = document.createElement('p');
      p.textContent = item.body || item.excerpt || '';
      article.appendChild(p);
      if (!full) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'jsdwrh-link';
        btn.textContent = 'Read review';
        btn.addEventListener('click', function () { openDetail(item.id); });
        article.appendChild(btn);
      }
      var person = document.createElement('div');
      person.className = 'jsdwrh-person';
      var av = document.createElement('span');
      av.className = 'jsdwrh-avatar';
      av.setAttribute('aria-hidden', 'true');
      av.textContent = item.initials || '';
      var meta = document.createElement('div');
      var b = document.createElement('b');
      b.textContent = item.display_name || '';
      meta.appendChild(b);
      if (item.date_label) {
        meta.appendChild(document.createElement('br'));
        var sm = document.createElement('small');
        sm.textContent = item.date_label;
        meta.appendChild(sm);
      }
      person.appendChild(av);
      person.appendChild(meta);
      article.appendChild(person);
      return article;
    }

    function openDetail(id) {
      if (!detail) return;
      var opener = document.activeElement;
      fetch(rest + '/reviews/' + encodeURIComponent(id), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (item) {
          var body = qs(detail, '[data-jsdwrh-detail-body]');
          body.innerHTML = '';
          if (root.getAttribute('data-presentation') === 'hospitality') {
            var stay = railStayCard(item);
            var stayBody = stay.querySelector('p');
            if (stayBody) {
              stayBody.style.display = 'block';
              stayBody.style.overflow = 'visible';
            }
            body.appendChild(stay);
          } else {
            body.appendChild(cardEl(item, true));
          }
          if (typeof detail.showModal === 'function') detail.showModal();
          lock(true);
        });
      detail.addEventListener('close', function restore() {
        lock(false);
        if (opener && opener.focus) opener.focus();
        detail.removeEventListener('close', restore);
      });
    }

    function railStayCard(item) {
      var article = document.createElement('article');
      article.className = 'jsdwrh-card jsdwrh-card--stay';
      var rating = document.createElement('div');
      rating.className = 'jsdwrh-stay-rating';
      var stars = document.createElement('span');
      stars.className = 'jsdwrh-stars';
      stars.setAttribute('aria-label', (item.rating || 0) + ' out of 5 stars');
      stars.textContent = (item.rating || 0) + ' / 5';
      rating.appendChild(stars);
      if (publicSource(item)) {
        var src = document.createElement('span');
        src.className = 'jsdwrh-source';
        src.textContent = publicSource(item);
        rating.appendChild(src);
      }
      article.appendChild(rating);
      if (item.estate_name && home) {
        var place = document.createElement('p');
        place.className = 'jsdwrh-stay-name';
        place.textContent = item.estate_name;
        article.appendChild(place);
      }
      var p = document.createElement('p');
      p.textContent = item.body || item.excerpt || '';
      article.appendChild(p);
      var person = document.createElement('div');
      person.className = 'jsdwrh-person';
      var av = document.createElement('span');
      av.className = 'jsdwrh-avatar';
      av.textContent = item.initials || '';
      var meta = document.createElement('div');
      var b = document.createElement('b');
      b.textContent = item.display_name || '';
      meta.appendChild(b);
      if (item.date_label) {
        meta.appendChild(document.createElement('br'));
        meta.appendChild(document.createTextNode(item.date_label));
      }
      person.appendChild(av);
      person.appendChild(meta);
      article.appendChild(person);
      if (home && item.property_url) {
        var view = document.createElement('a');
        view.className = 'jsdwrh-stay-view';
        view.href = item.property_url;
        view.textContent = 'View property';
        article.appendChild(view);
      }
      return article;
    }

    function loadDialog(reset) {
      if (!dialog) return;
      if (reset) { state.cursor = ''; state.items = []; }
      var tools = qs(dialog, '[data-jsdwrh-dialog-tools]');
      var params = new URLSearchParams();
      params.set('estate_id', root.getAttribute('data-estate') || '');
      params.set('limit', '3');
      params.set('sort', (qs(tools, '[name=sort]') || {}).value || defaultSort);
      var q = (qs(tools, '[name=q]') || {}).value || '';
      var source = (qs(tools, '[name=source]') || {}).value || '';
      var occasion = (qs(tools, '[name=occasion]') || {}).value || '';
      var rating = (qs(tools, '[name=rating]') || {}).value || '';
      if (q) params.set('search', q);
      if (source) params.set('source', source);
      if (occasion) params.set('occasion', occasion);
      if (rating) params.set('rating', rating);
      if (state.cursor) params.set('cursor', state.cursor);
      if (state.abort) state.abort.abort();
      state.abort = new AbortController();
      fetch(rest + '/reviews?' + params.toString(), { credentials: 'same-origin', signal: state.abort.signal })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          state.total = data.total || 0;
          state.cursor = data.next || '';
          state.items = reset ? (data.items || []) : state.items.concat(data.items || []);
          var results = qs(dialog, '[data-jsdwrh-results]');
          results.innerHTML = '';
          if (!state.items.length) {
            var empty = document.createElement('div');
            empty.className = 'jsdwrh-empty';
            empty.textContent = root.getAttribute('data-presentation') === 'hospitality' ? 'No reviews matched your search.' : 'No reviews match these filters. Try another search or select Reset.';
            results.appendChild(empty);
          } else if (root.getAttribute('data-presentation') === 'hospitality') {
            state.items.forEach(function (item) {
              var card = railStayCard(item);
              var text = item.body || item.excerpt || '';
              var needsMore = (item.body_length || text.length) > 280;
              if (needsMore) {
                var read = document.createElement('button');
                read.type = 'button';
                read.className = 'jsdwrh-link jsdwrh-read-more';
                read.setAttribute('data-jsdwrh-read', String(item.id));
                read.textContent = 'Read more';
                read.addEventListener('click', function () { openDetail(item.id); });
                card.appendChild(read);
              }
              results.appendChild(card);
            });
          } else {
            state.items.forEach(function (item) { results.appendChild(cardEl(item, false)); });
          }
          var count = qs(dialog, '[data-jsdwrh-count]');
          var reviewWord = (root.getAttribute('data-presentation') === 'hospitality' && Number(state.total) === 1) ? 'review' : 'reviews';
          count.textContent = 'Showing ' + state.items.length + ' of ' + state.total + ' ' + reviewWord + ' for ' + (root.getAttribute('data-estate-name') || '');
          var more = qs(dialog, '[data-jsdwrh-more]');
          more.innerHTML = '';
          if (state.cursor) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'jsdwrh-primary';
            b.textContent = 'Load more reviews';
            b.addEventListener('click', function () { loadDialog(false); });
            more.appendChild(b);
          }
          if (data.filters) {
            fillSelect(qs(tools, '[name=source]'), data.filters.sources || [], 'All sources');
            fillSelect(qs(tools, '[name=occasion]'), data.filters.occasions || [], 'All occasions');
          }
        })
        .catch(function (err) { if (err.name !== 'AbortError') { /* keep current list */ } });
    }

    qsa(root, '[data-jsdwrh-read]').forEach(function (btn) {
      btn.addEventListener('click', function () { openDetail(btn.getAttribute('data-jsdwrh-read')); });
    });

    var view = qs(root, '[data-jsdwrh-view]');
    if (view && dialog) {
      view.addEventListener('click', function () {
        saved = rail.scrollLeft;
        loadDialog(true);
        if (typeof dialog.showModal === 'function') dialog.showModal();
        lock(true);
        dialog.scrollTop = 0;
      });
    }
    if (dialog) {
      var closeBtn = qs(dialog, '[data-jsdwrh-close]');
      if (closeBtn) closeBtn.addEventListener('click', function () { dialog.close(); });
      dialog.addEventListener('close', function () {
        lock(false);
        rail.scrollLeft = saved;
        if (view) view.focus();
      });
      dialog.addEventListener('click', function (e) {
        if (e.target === dialog) {
          var r = dialog.getBoundingClientRect();
          if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
        }
      });
      var tools = qs(dialog, '[data-jsdwrh-dialog-tools]');
      if (tools) {
        tools.addEventListener('input', function () { loadDialog(true); });
        tools.addEventListener('change', function () { loadDialog(true); });
      }
      var reset = qs(dialog, '[data-jsdwrh-reset]');
      if (reset) reset.addEventListener('click', function () {
        qsa(tools, 'input,select').forEach(function (el) { el.value = el.tagName === 'SELECT' && el.name === 'sort' ? defaultSort : ''; });
        loadDialog(true);
      });
    }
    if (home) return;
  }

  function initDirectory(root) {
    if (root.getAttribute('data-jsdwrh-ready')) return;
    root.setAttribute('data-jsdwrh-ready', '1');
    var form = qs(root, '.jsdwrh-directory-form');
    var results = qs(root, '[data-jsdwrh-results]');
    var more = qs(root, '[data-jsdwrh-more]');
    var count = qs(root, '[data-jsdwrh-count]');
    var abort = null;

    function paramsFromForm(extra) {
      var data = new FormData(form);
      var params = new URLSearchParams();
      data.forEach(function (v, k) {
        if (!v) return;
        if (k === 'q') params.set('search', v);
        else if (k === 'jsdwrh_property') params.set('jsdwrh_property', v);
        else params.set(k, v);
      });
      if (extra) Object.keys(extra).forEach(function (k) { params.set(k, extra[k]); });
      params.set('limit', root.getAttribute('data-limit') || '6');
      return params;
    }

    var hospitality = root.getAttribute('data-presentation') === 'hospitality';
    var detail = document.getElementById(root.id + '-detail');
    var lastFocus = null;
    var loading = false;

    function starsNode(rating) {
      var wrap = document.createElement('span');
      wrap.className = 'jsdwrh-stars jsdwrh-stars--meter';
      wrap.setAttribute('role', 'img');
      wrap.setAttribute('aria-label', (rating || 0) + ' out of 5 stars');
      var track = document.createElement('span');
      track.className = 'jsdwrh-stars-track';
      track.setAttribute('aria-hidden', 'true');
      var fill = document.createElement('span');
      fill.className = 'jsdwrh-stars-fill';
      fill.style.width = Math.max(0, Math.min(100, ((rating || 0) / 5) * 100)) + '%';
      track.appendChild(fill);
      wrap.appendChild(track);
      return wrap;
    }

    function openStayDetail(id) {
      if (!detail) return;
      lastFocus = document.activeElement;
      fetch(rest + '/reviews/' + encodeURIComponent(id), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (item) {
          var body = qs(detail, '[data-jsdwrh-detail-body]');
          body.innerHTML = '';
          var holder = document.createElement('div');
          var previous = results;
          results = holder;
          renderCards([item], true);
          results = previous;
          while (holder.firstChild) body.appendChild(holder.firstChild);
          var clamp = body.querySelector('.jsdwrh-stay-body');
          if (clamp) clamp.classList.remove('is-clamped');
          var moreBtn = body.querySelector('.jsdwrh-read-more');
          if (moreBtn) moreBtn.hidden = true;
          if (typeof detail.showModal === 'function') detail.showModal();
          lock(true);
          var closeBtn = qs(detail, '[data-jsdwrh-detail-close]');
          if (closeBtn) closeBtn.focus();
        });
    }
    function hospitalityCard(item) {
      var article = document.createElement('article');
      article.className = 'jsdwrh-card jsdwrh-card--stay';
      if (item.id) article.id = 'review-' + item.id;
      var linkProperties = root.getAttribute('data-link-properties') === '1' && item.property_url;
      if (item.estate_name || item.image_url) {
        var head = document.createElement('header');
        head.className = 'jsdwrh-stay-head';
        if (item.image_url) {
          var photo = document.createElement(linkProperties ? 'a' : 'span');
          photo.className = 'jsdwrh-stay-photo';
          if (linkProperties) photo.href = item.property_url;
          var img = document.createElement('img');
          img.src = item.image_url;
          img.alt = '';
          img.width = 80;
          img.height = 68;
          img.loading = 'lazy';
          img.decoding = 'async';
          photo.appendChild(img);
          head.appendChild(photo);
        }
        var place = document.createElement('div');
        place.className = 'jsdwrh-stay-place';
        var name = document.createElement(linkProperties ? 'a' : 'span');
        name.className = 'jsdwrh-stay-name';
        if (linkProperties) name.href = item.property_url;
        name.textContent = item.estate_name || '';
        place.appendChild(name);
        if (item.neighborhood) {
          var hood = document.createElement('span');
          hood.className = 'jsdwrh-stay-hood';
          hood.textContent = item.neighborhood;
          place.appendChild(hood);
        }
        head.appendChild(place);
        article.appendChild(head);
      }
      var rating = document.createElement('div');
      rating.className = 'jsdwrh-stay-rating';
      rating.appendChild(starsNode(item.rating));
      if (publicSource(item)) {
        var src = document.createElement('span');
        src.className = 'jsdwrh-source';
        src.textContent = publicSource(item);
        rating.appendChild(src);
      }
      article.appendChild(rating);
      if (item.title) {
        var h = document.createElement('h3');
        h.className = 'jsdwrh-stay-title';
        h.textContent = item.title;
        article.appendChild(h);
      }
      var body = document.createElement('div');
      var text = item.body || item.excerpt || '';
      var needsMore = (item.body_length || text.length) > 280;
      body.className = 'jsdwrh-stay-body' + (needsMore ? ' is-clamped' : '');
      var p = document.createElement('p');
      p.textContent = text;
      body.appendChild(p);
      article.appendChild(body);
      if (needsMore) {
        var read = document.createElement('button');
        read.type = 'button';
        read.className = 'jsdwrh-link jsdwrh-read-more';
        read.setAttribute('data-jsdwrh-read', String(item.id));
        read.textContent = 'Read more';
        article.appendChild(read);
      }
      var foot = document.createElement('footer');
      foot.className = 'jsdwrh-stay-foot';
      var person = document.createElement('div');
      person.className = 'jsdwrh-person';
      var av = document.createElement('span');
      av.className = 'jsdwrh-avatar';
      av.setAttribute('aria-hidden', 'true');
      av.textContent = item.initials || '';
      var meta = document.createElement('div');
      var b = document.createElement('b');
      b.textContent = item.display_name || '';
      meta.appendChild(b);
      if (item.date_label) {
        meta.appendChild(document.createElement('br'));
        var time = document.createElement('time');
        time.textContent = item.date_label;
        meta.appendChild(time);
      }
      person.appendChild(av);
      person.appendChild(meta);
      foot.appendChild(person);
      if (linkProperties) {
        var view = document.createElement('a');
        view.className = 'jsdwrh-stay-view';
        view.href = item.property_url;
        view.innerHTML = 'View property <span aria-hidden="true">&rarr;</span>';
        foot.appendChild(view);
      }
      article.appendChild(foot);
      return article;
    }

    function renderCards(items, append) {
      if (!append) results.innerHTML = '';
      if (!items.length && !append) {
        var empty = document.createElement('div');
        empty.className = 'jsdwrh-empty';
        if (hospitality) {
          var msg = document.createElement('p');
          msg.textContent = 'No reviews matched your search.';
          var clear = document.createElement('a');
          clear.className = 'jsdwrh-link';
          clear.href = form.getAttribute('action') || window.location.pathname;
          clear.textContent = 'Clear filters';
          empty.appendChild(msg);
          empty.appendChild(clear);
        } else {
          empty.textContent = 'No reviews match these filters. Try another search or select Reset.';
        }
        results.appendChild(empty);
        return;
      }
      if (hospitality) {
        items.forEach(function (item) { results.appendChild(hospitalityCard(item)); });
        return;
      }
      items.forEach(function (item) {
        var article = document.createElement('article');
        article.className = 'jsdwrh-card';
        if (item.id) article.id = 'review-' + item.id;
        var row = document.createElement('div');
        row.className = 'jsdwrh-row';
        var stars = document.createElement('span');
        stars.className = 'jsdwrh-stars';
        var r = Math.round(item.rating || 0);
        stars.setAttribute('aria-label', (item.rating || 0) + ' out of 5');
        stars.textContent = '★★★★★'.slice(0, r) + '☆☆☆☆☆'.slice(0, 5 - r);
        var src = document.createElement('span');
        src.className = 'jsdwrh-source';
        src.textContent = publicSource(item);
        row.appendChild(stars); row.appendChild(src);
        article.appendChild(row);
        var tag = document.createElement('div');
        tag.className = 'jsdwrh-tag';
        var linkProperties = root.getAttribute('data-link-properties') === '1' && item.property_url;
        if (linkProperties) {
          var estateLink = document.createElement('a');
          estateLink.className = 'jsdwrh-estate-link';
          estateLink.href = item.property_url;
          estateLink.textContent = item.estate_name || '';
          tag.appendChild(estateLink);
        } else {
          tag.appendChild(document.createTextNode(item.estate_name || ''));
        }
        if (item.occasion) tag.appendChild(document.createTextNode(' · ' + item.occasion));
        article.appendChild(tag);
        if (item.title) { var h = document.createElement('h3'); h.textContent = item.title; article.appendChild(h); }
        var p = document.createElement('p'); p.textContent = item.body || item.excerpt || ''; article.appendChild(p);
        var person = document.createElement('div'); person.className = 'jsdwrh-person';
        var av = document.createElement('span'); av.className = 'jsdwrh-avatar'; av.textContent = item.initials || '';
        var meta = document.createElement('div'); var b = document.createElement('b'); b.textContent = item.display_name || '';
        meta.appendChild(b);
        if (item.date_label) { meta.appendChild(document.createElement('br')); var sm = document.createElement('small'); sm.textContent = item.date_label; meta.appendChild(sm); }
        person.appendChild(av); person.appendChild(meta); article.appendChild(person);
        if (linkProperties) {
          var view = document.createElement('a');
          view.className = 'jsdwrh-link';
          view.href = item.property_url;
          view.textContent = 'View ' + (item.estate_name || 'property');
          article.appendChild(view);
        }
        results.appendChild(article);
      });
    }

    function syncClear() {
      var clear = qs(root, '.jsdwrh-stay-clear');
      if (!clear) return;
      var property = (qs(form, '[name=jsdwrh_property]') || {}).value || '';
      var q = (qs(form, '[name=q]') || {}).value || '';
      var rating = (qs(form, '[name=rating]') || {}).value || '';
      var source = (qs(form, '[name=source]') || {}).value || '';
      var sort = (qs(form, '[name=sort]') || {}).value || '';
      var defaultSortValue = root.getAttribute('data-default-sort') || defaultSort;
      clear.hidden = !(property || q || rating || source || (sort && sort !== defaultSortValue));
    }

    function syncUrl() {
      if (!window.history || !hospitality) return;
      var url = new URL(window.location.href);
      ['q', 'rating', 'sort', 'jsdwrh_property', 'source'].forEach(function (key) { url.searchParams.delete(key); });
      var params = paramsFromForm();
      if (params.get('search')) url.searchParams.set('q', params.get('search'));
      if (params.get('rating')) url.searchParams.set('rating', params.get('rating'));
      if (params.get('source')) url.searchParams.set('source', params.get('source'));
      if (params.get('sort')) url.searchParams.set('sort', params.get('sort'));
      if (params.get('jsdwrh_property')) url.searchParams.set('jsdwrh_property', params.get('jsdwrh_property'));
      window.history.pushState({}, '', url.toString());
    }

    function fetchPage(append, cursor) {
      if (loading && append) return;
      var params = paramsFromForm(cursor ? { cursor: cursor } : {});
      if (abort) abort.abort();
      abort = new AbortController();
      loading = true;
      var loadBtn = qs(more, '[data-jsdwrh-load]');
      if (loadBtn) loadBtn.disabled = true;
      var status = qs(root, '[data-jsdwrh-status]');
      if (status) {
        status.hidden = false;
        status.textContent = append ? 'Loading more reviews' : 'Updating reviews';
      }
      if (!append) syncUrl();
      syncClear();
      fetch(rest + '/reviews?' + params.toString(), { credentials: 'same-origin', signal: abort.signal })
        .then(function (r) {
          if (!r.ok) throw new Error('bad response');
          return r.json();
        })
        .then(function (data) {
          renderCards(data.items || [], append);
          var shown = results.querySelectorAll('.jsdwrh-card').length;
          var active = qs(root, '.jsdwrh-estate-btn[aria-pressed="true"] b');
          var dropdown = qs(root, 'select[name=jsdwrh_property]');
          var suffix = '';
          if (active && active.textContent && active.textContent !== 'All') suffix = ' for ' + active.textContent;
          else if (dropdown && dropdown.value) suffix = ' for ' + dropdown.options[dropdown.selectedIndex].text.replace(/\s+\([\d,]+\)$/, '');
          count.textContent = 'Showing ' + formatCount(shown) + ' of ' + formatCount(data.total || 0) + ' reviews' + suffix;
          root.setAttribute('data-next', data.next || '');
          more.innerHTML = '';
          if (data.next) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'jsdwrh-primary';
            b.setAttribute('data-jsdwrh-load', '1');
            b.textContent = 'Load more reviews';
            more.appendChild(b);
          }
          if (status) {
            more.appendChild(status);
            status.hidden = true;
          }
        })
        .catch(function (err) {
          if (err.name === 'AbortError') return;
          if (status) {
            status.hidden = false;
            status.textContent = 'Reviews could not be loaded. ';
            var retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'jsdwrh-link';
            retry.textContent = 'Try again';
            retry.addEventListener('click', function () { fetchPage(append, cursor); });
            status.appendChild(retry);
          }
        })
        .then(function () { loading = false; });
    }

    qsa(root, '.jsdwrh-estate-btn').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        if (!window.history || !window.fetch) return;
        e.preventDefault();
        qsa(root, '.jsdwrh-estate-btn').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
        btn.setAttribute('aria-pressed', 'true');
        var propertyInput = form.querySelector('input[name=jsdwrh_property]');
        if (!propertyInput) {
          propertyInput = document.createElement('input');
          propertyInput.type = 'hidden';
          propertyInput.name = 'jsdwrh_property';
          form.appendChild(propertyInput);
        }
        propertyInput.value = btn.value;
        var unit = form.querySelector('[name=unit]');
        if (unit) unit.value = '';
        var url = new URL(window.location.href);
        url.searchParams.delete('property');
        if (btn.value) url.searchParams.set('jsdwrh_property', btn.value); else url.searchParams.delete('jsdwrh_property');
        url.searchParams.delete('unit');
        window.history.pushState({}, '', url.toString());
        fetchPage(false);
        btn.focus();
      });
    });

    form.addEventListener('submit', function (e) {
      if (!window.fetch) return;
      e.preventDefault();
      fetchPage(false);
    });
    var searchTimer = null;
    var search = qs(form, 'input[name=q]');
    if (search) {
      search.addEventListener('input', function () {
        if (!window.fetch) return;
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () { fetchPage(false); }, 350);
      });
    }
    form.addEventListener('change', function (e) {
      if (!window.fetch) return;
      if (e.target && e.target.name === 'jsdwrh_property') {
        var url = new URL(window.location.href);
        url.searchParams.delete('property');
        if (e.target.value) url.searchParams.set('jsdwrh_property', e.target.value); else url.searchParams.delete('jsdwrh_property');
        url.searchParams.delete('unit');
        window.history.pushState({}, '', url.toString());
      }
      fetchPage(false);
    });

    more.addEventListener('click', function (e) {
      if (e.target && e.target.closest('[data-jsdwrh-load]')) {
        fetchPage(true, root.getAttribute('data-next'));
      }
    });

    root.addEventListener('click', function (e) {
      var read = e.target.closest('[data-jsdwrh-read]');
      if (read && hospitality) {
        e.preventDefault();
        openStayDetail(read.getAttribute('data-jsdwrh-read'));
      }
    });

    if (detail) {
      trap(detail);
      var closeDetail = qs(detail, '[data-jsdwrh-detail-close]');
      if (closeDetail) closeDetail.addEventListener('click', function () { detail.close(); });
      detail.addEventListener('close', function () {
        lock(false);
        if (lastFocus && lastFocus.focus) lastFocus.focus();
      });
      detail.addEventListener('click', function (e) {
        if (e.target === detail) detail.close();
      });
    }

    var filterToggle = qs(root, '[data-jsdwrh-filters-toggle]');
    var filterPanel = qs(root, '[data-jsdwrh-filters]');
    var filterClose = qs(root, '[data-jsdwrh-filters-close]');
    function setFilters(open) {
      if (!filterPanel || !filterToggle) return;
      filterPanel.classList.toggle('is-open', open);
      filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (filterToggle) filterToggle.addEventListener('click', function () {
      setFilters(!filterPanel.classList.contains('is-open'));
    });
    if (filterClose) filterClose.addEventListener('click', function () { setFilters(false); });

    var sortProxy = qs(root, '[data-jsdwrh-sort-proxy]');
    var sortField = qs(form, 'select[name=sort]');
    if (sortProxy && sortField) {
      sortProxy.addEventListener('change', function () {
        sortField.value = sortProxy.value;
        fetchPage(false);
      });
    }

    var clear = qs(root, '.jsdwrh-stay-clear');
    if (clear) {
      clear.addEventListener('click', function (e) {
        if (!window.fetch) return;
        e.preventDefault();
        qsa(form, 'input, select').forEach(function (el) {
          if (el.name === 'sort') el.value = root.getAttribute('data-default-sort') || defaultSort;
          else if (el.type !== 'submit') el.value = '';
        });
        if (sortProxy) sortProxy.value = root.getAttribute('data-default-sort') || defaultSort;
        fetchPage(false);
      });
    }

    if (hospitality) root.classList.add('js-ready');
    syncClear();

    window.addEventListener('popstate', function () { window.location.reload(); });
  }

  function boot() {
    qsa(document, '[data-jsdwrh-rail]').forEach(initRail);
    qsa(document, '[data-jsdwrh-directory]').forEach(initDirectory);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
  window.addEventListener('elementor/frontend/init', boot);
})();
