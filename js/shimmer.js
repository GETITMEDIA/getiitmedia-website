/* ==========================================================================
   Shimmer loader - a moving placeholder on images, videos and embeds until
   they have loaded. Load in <head> (no defer). Nothing is wrapped or moved:
   one class is added to the element and removed when it is ready.
   ========================================================================== */
(function () {
  'use strict';

  var CLS = 'gm-shimmer';
  var root = document.documentElement;

  var style = document.createElement('style');
  style.textContent =
    '.' + CLS + '{background-color:rgba(140,140,155,.18)!important;' +
      'background-image:linear-gradient(100deg,transparent 30%,rgba(255,255,255,.65) 50%,transparent 70%)!important;' +
      'background-size:200% 100%!important;background-repeat:no-repeat!important;color:transparent!important;' +
      'animation:gm-shimmer 1.3s linear infinite!important}' +
    '@keyframes gm-shimmer{from{background-position:150% 0}to{background-position:-50% 0}}' +
    '@media (prefers-reduced-motion: reduce){.' + CLS + '{animation:none!important}}';
  (document.head || root).appendChild(style);

  function done(el) {
    if (el && el.classList) el.classList.remove(CLS);
  }

  function watch(el) {
    var tag = el.tagName;
    if (tag === 'IMG') {
      if (el.complete || !el.getAttribute('src')) return;
    } else if (tag === 'VIDEO') {
      if (el.readyState >= 2 || el.getAttribute('poster')) return;
      setTimeout(done, 10000, el);          /* some phones never preload video */
    } else if (tag === 'IFRAME') {
      setTimeout(done, 10000, el);
    } else {
      return;
    }
    el.classList.add(CLS);
  }

  /* load / error do not bubble, so listen in the capture phase */
  ['load', 'error', 'loadeddata'].forEach(function (type) {
    document.addEventListener(type, function (e) { done(e.target); }, true);
  });

  /* tag media as the page is parsed, and anything scripts add later */
  new MutationObserver(function (list) {
    for (var i = 0; i < list.length; i++) {
      var added = list[i].addedNodes;
      for (var j = 0; j < added.length; j++) {
        var node = added[j];
        if (node.nodeType !== 1) continue;
        watch(node);
        var inner = node.querySelectorAll('img,video,iframe');
        for (var k = 0; k < inner.length; k++) watch(inner[k]);
      }
    }
  }).observe(root, { childList: true, subtree: true });

  /* safety net: drop the class from any image that finished unnoticed */
  window.addEventListener('load', function () {
    var left = document.querySelectorAll('img.' + CLS);
    for (var i = 0; i < left.length; i++) if (left[i].complete) done(left[i]);
  });
})();
