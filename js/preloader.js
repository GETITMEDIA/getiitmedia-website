/* ==========================================================================
   Logo preloader - plays logo_loader/splash_frame/logo-animation_000..120.jpg
   --------------------------------------------------------------------------
   Load this in <head> (no defer) so the screen is covered before the page
   paints. Plays every time a page is opened. Click / tap skips it.
   ========================================================================== */
(function () {
  'use strict';

  /* ---- settings ---- */
  var FRAMES = 121;
  var FPS = 30;                 /* 121 frames at 30fps = about 4 seconds */
  var HOLD = 350;               /* ms the finished logo stays on screen */
  var MAX_WAIT = 9000;          /* never keep a visitor waiting longer */
  var BG = '#fcfcfc';           /* same colour as the frames' background */

  var root = document.documentElement;

  /* the old "Loading" preloader on some pages is replaced by this one */
  var style = document.createElement('style');
  style.textContent =
    '.preloader{display:none!important}' +
    '#gm-preloader{position:fixed;inset:0;z-index:2147483647;display:flex;align-items:center;' +
      'justify-content:center;background:' + BG + ';cursor:pointer;transition:opacity .45s ease,visibility .45s}' +
    '#gm-preloader.is-done{opacity:0;visibility:hidden;pointer-events:none}' +
    '#gm-preloader canvas{width:min(92vw,720px,150vh);aspect-ratio:16/9;height:auto}' +
    'html.gm-loading,html.gm-loading body{overflow:hidden!important}';
  (document.head || root).appendChild(style);

  /* the logo animation plays on the home page only; other pages get no preloader */
  if (!/\/(index(\.html)?)?$/i.test(location.pathname)) return;

  var box = document.createElement('div');
  box.id = 'gm-preloader';
  box.setAttribute('aria-hidden', 'true');
  var canvas = document.createElement('canvas');
  canvas.width = 960;
  canvas.height = 540;
  box.appendChild(canvas);
  root.appendChild(box);
  root.classList.add('gm-loading');
  var ctx = canvas.getContext('2d');

  var done = false;
  function finish() {
    if (done) return;
    done = true;
    root.classList.remove('gm-loading');
    box.classList.add('is-done');
    setTimeout(function () { box.remove(); }, 600);
  }
  box.addEventListener('click', finish);
  setTimeout(finish, MAX_WAIT);

  function load(i) {
    var img = new Image();
    var n = ('00' + i).slice(-3);
    img.onerror = function () { img.failed = true; };
    img.src = 'logo_loader/splash_frame/logo-animation_' + n + '.jpg';
    return img;
  }

  /* reduced motion: show the finished logo briefly, no animation */
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var last = load(FRAMES - 1);
    last.onload = function () { ctx.drawImage(last, 0, 0); setTimeout(finish, 900); };
    last.onerror = finish;
    return;
  }

  var frames = [];
  for (var i = 0; i < FRAMES; i++) frames.push(load(i));

  var current = 0;
  var prev = null;
  var elapsed = 0;

  function tick(now) {
    if (done) return;
    if (prev !== null) elapsed += Math.min(now - prev, 100);
    prev = now;

    var target = Math.min(Math.floor(elapsed * FPS / 1000), FRAMES - 1);
    var img = frames[target];
    if (img.failed) {
      current = target;
    } else if (img.complete && img.naturalWidth) {
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      current = target;
    } else {
      /* slow connection: wait on this frame instead of skipping ahead */
      elapsed = current * 1000 / FPS;
    }

    if (current >= FRAMES - 1) { setTimeout(finish, HOLD); return; }
    requestAnimationFrame(tick);
  }
  requestAnimationFrame(tick);
})();
