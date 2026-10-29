// Landing hero slideshow: crossfades the hero photos every 7.5 seconds, in
// order, each with its own feature message. The arrows (or a swipe on touch
// screens) move to the previous or next slide. Also turns the overlay header
// solid once the visitor scrolls past the hero.
(function () {
  'use strict';

  var root = document.querySelector('[data-hero-slideshow]');
  if (!root) return;

  var slides = root.querySelectorAll('.hero-slide');
  var msgs = root.querySelectorAll('.hero-msg');
  var prevBtn = root.querySelector('.hero__nav--prev');
  var nextBtn = root.querySelector('.hero__nav--next');
  var INTERVAL_MS = 7500;

  var current = 0;
  var elapsed = 0;
  var last = null;

  // Only the first photo loads with the page (saves mobile data); the others
  // start downloading once the page has finished loading, or as soon as a
  // visitor moves to them.
  function loadSlide(slide) {
    var img = slide && slide.querySelector('img[data-src]');
    if (!img) return;
    if (img.getAttribute('data-srcset')) img.setAttribute('srcset', img.getAttribute('data-srcset'));
    img.setAttribute('src', img.getAttribute('data-src'));
    img.removeAttribute('data-src');
    img.removeAttribute('data-srcset');
  }
  function loadAll() { for (var i = 0; i < slides.length; i++) loadSlide(slides[i]); }
  if (document.readyState === 'complete') { loadAll(); } else { window.addEventListener('load', loadAll); }

  function show(index) {
    var prev = current;
    current = (index + slides.length) % slides.length;
    if (prev === current) return;
    loadSlide(slides[current]);

    slides[prev].classList.remove('is-active');
    slides[prev].classList.add('is-leaving');
    slides[prev].setAttribute('aria-hidden', 'true');
    window.setTimeout(function () { slides[prev].classList.remove('is-leaving'); }, 1400);

    slides[current].classList.add('is-active');
    slides[current].removeAttribute('aria-hidden');

    if (msgs[prev]) { msgs[prev].classList.remove('is-active'); msgs[prev].setAttribute('aria-hidden', 'true'); }
    if (msgs[current]) { msgs[current].classList.add('is-active'); msgs[current].removeAttribute('aria-hidden'); }

    elapsed = 0; // a manual change restarts the full 7.5 seconds
  }

  // A wall-clock tick (not requestAnimationFrame, which some browsers
  // throttle) keeps the rhythm steady; it pauses while the tab is hidden.
  function tick() {
    var now = Date.now();
    if (last === null) last = now;
    // Clamp the step so a backgrounded tab doesn't skip slides on return.
    var dt = Math.min(now - last, 250);
    last = now;

    if (!document.hidden && slides.length > 1) {
      elapsed += dt;
      if (elapsed >= INTERVAL_MS) show(current + 1);
    }
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', function () { show(current - 1); });
  }
  if (nextBtn) {
    nextBtn.addEventListener('click', function () { show(current + 1); });
  }

  // Swipe left/right on touch screens.
  var startX = null;
  var startY = null;
  root.addEventListener('touchstart', function (e) {
    startX = e.touches[0].clientX;
    startY = e.touches[0].clientY;
  }, { passive: true });
  root.addEventListener('touchend', function (e) {
    if (startX === null) return;
    var dx = e.changedTouches[0].clientX - startX;
    var dy = e.changedTouches[0].clientY - startY;
    startX = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) show(current + (dx < 0 ? 1 : -1));
  }, { passive: true });

  window.setInterval(tick, 100);

  // Overlay header: transparent over the photos, solid once past the hero.
  var header = document.querySelector('.site-header--overlay');
  if (header) {
    var onScroll = function () {
      var limit = root.offsetHeight - header.offsetHeight - 40;
      header.classList.toggle('is-solid', window.scrollY > limit);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    onScroll();
  }

  // Gentle fade-up for landing sections as they scroll into view.
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!reduceMotion && 'IntersectionObserver' in window) {
    var items = document.querySelectorAll('.lp-head, .lp-split__main, .who, .week__copy, .slip, .how-card');
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-in');
        io.unobserve(entry.target);
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    for (var r = 0; r < items.length; r++) {
      items[r].classList.add('reveal');
      io.observe(items[r]);
    }
  }
})();
