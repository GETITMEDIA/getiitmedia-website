/* ==========================================================================
   Mobile type scale - phones only (max-width: 767px)
   --------------------------------------------------------------------------
   Makes all text on the page about 15% smaller on phones, without touching
   tablet or desktop.

   Font sizes on this site come from px values, clamp()/vw/cqi fluid sizes and
   inline styles, so one CSS rule cannot scale them all. Instead, on phones
   this reads each text element's computed size once and sets it to 85% of
   that, never going below 13px (text that is already under 13px is left as
   it is, so small labels do not become unreadable).

   - Every size is computed from the ORIGINAL value, so nested text never
     shrinks twice.
   - Leaving the phone range (rotate / resize) puts every original size back.
   - Headings split into lines/words by page scripts after load are picked up
     by a second pass.
   ========================================================================== */
(function () {
  'use strict';

  var MQ = window.matchMedia('(max-width: 767px)');
  var SCALE = 0.85;
  var FLOOR = 13;                 /* px: body text never goes below this */
  var SKIP = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, SVG: 1, PATH: 1, BR: 1, IMG: 1, VIDEO: 1, IFRAME: 1, CANVAS: 1 };
  var touched = [];               /* { el, prev, prevPriority } */

  function hasOwnText(el) {
    if (/^(INPUT|TEXTAREA|SELECT|BUTTON|OPTION)$/.test(el.tagName)) return true;
    for (var n = el.firstChild; n; n = n.nextSibling) {
      if (n.nodeType === 3 && n.nodeValue.trim()) return true;
    }
    return false;
  }

  function restore() {
    for (var i = 0; i < touched.length; i++) {
      var t = touched[i];
      t.el.style.removeProperty('font-size');
      if (t.prev) t.el.style.setProperty('font-size', t.prev, t.prevPriority);
      delete t.el.dataset.mts;
    }
    touched = [];
  }

  function apply() {
    if (!MQ.matches || !document.body) return;

    /* read everything first, then write, so no element is measured after a
       parent or sibling was already resized */
    var all = document.body.getElementsByTagName('*');
    var plan = [];
    for (var i = 0; i < all.length; i++) {
      var el = all[i];
      if (el.closest('[data-mts-skip], .lt-footer')) continue;   /* sized by CSS only */
      if (el.dataset.mts || SKIP[el.tagName.toUpperCase()] || !hasOwnText(el)) continue;
      var size = parseFloat(getComputedStyle(el).fontSize);
      if (!size || size <= FLOOR) continue;
      plan.push([el, Math.max(size * SCALE, FLOOR)]);
    }

    for (var j = 0; j < plan.length; j++) {
      var e = plan[j][0];
      touched.push({
        el: e,
        prev: e.style.getPropertyValue('font-size'),
        prevPriority: e.style.getPropertyPriority('font-size')
      });
      /* important: wins over inline sizes and !important stylesheet rules */
      e.style.setProperty('font-size', plan[j][1].toFixed(2) + 'px', 'important');
      e.dataset.mts = '1';
    }
  }

  function refresh() { restore(); apply(); }

  function start() {
    apply();
    /* second pass for text that page scripts split or inject after load.
       Restore first, then measure again from the original sizes: new child
       spans inside an already-scaled heading would otherwise inherit the
       smaller size and be scaled a second time. */
    setTimeout(refresh, 1200);
  }

  if (document.readyState === 'complete') start();
  else window.addEventListener('load', start);

  var lastW = window.innerWidth;
  var timer;
  window.addEventListener('resize', function () {
    if (window.innerWidth === lastW) return;   /* ignore mobile URL-bar resizes */
    lastW = window.innerWidth;
    clearTimeout(timer);
    timer = setTimeout(refresh, 200);
  });
})();
