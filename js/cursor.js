(function () {
  'use strict';

  // Skip entirely on touch/coarse-pointer devices
  if (!window.matchMedia || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    return;
  }

  var root = document.documentElement;
  root.classList.add('has-custom-cursor');

  // Create custom image cursor element
  var cursorEl = document.createElement('div');
  cursorEl.className = 'custom-cursor';
  cursorEl.setAttribute('aria-hidden', 'true');

  var cursorImg = document.createElement('img');
  cursorImg.className = 'custom-cursor__img';
  cursorImg.src = 'images/cursor.png';
  cursorImg.alt = '';
  cursorImg.draggable = false;
  cursorEl.appendChild(cursorImg);

  function mountCursor() {
    if (document.body && !cursorEl.parentNode) {
      document.body.appendChild(cursorEl);
    }
  }

  if (document.body) {
    mountCursor();
  } else {
    document.addEventListener('DOMContentLoaded', mountCursor);
  }

  var mouseX = window.innerWidth / 2;
  var mouseY = window.innerHeight / 2;
  var ringX = mouseX;
  var ringY = mouseY;
  var EASE = 0.16; /* <- CHANGE CURSOR TRAIL SPEED HERE (0..1, higher = snappier) */

  function updatePosition(x, y) {
    cursorEl.style.transform = 'translate3d(' + x + 'px, ' + y + 'px, 0)';
  }

  window.addEventListener('mousemove', function (e) {
    mouseX = e.clientX;
    mouseY = e.clientY;
    updatePosition(mouseX, mouseY);
    cursorEl.classList.add('is-visible');
    root.classList.remove('cursor-hidden');
  }, { passive: true });

  document.addEventListener('mouseleave', function () {
    root.classList.add('cursor-hidden');
  });
  document.addEventListener('mouseenter', function () {
    root.classList.remove('cursor-hidden');
  });

  document.addEventListener('mousedown', function () {
    root.classList.add('cursor-down');
  });
  document.addEventListener('mouseup', function () {
    root.classList.remove('cursor-down');
  });

  // Keep __cursorRingPos updated for text-reveal.js spotlight
  window.__cursorRingPos = { x: ringX, y: ringY };

  function tick() {
    ringX += (mouseX - ringX) * EASE;
    ringY += (mouseY - ringY) * EASE;
    window.__cursorRingPos.x = ringX;
    window.__cursorRingPos.y = ringY;
    requestAnimationFrame(tick);
  }
  requestAnimationFrame(tick);

  var hoverSelector = 'a, button, input, textarea, select, [role="button"]';

  document.addEventListener('mouseover', function (e) {
    if (e.target.closest && e.target.closest(hoverSelector)) {
      root.classList.add('cursor-hover');
    }
  });
  document.addEventListener('mouseout', function (e) {
    if (e.target.closest && e.target.closest(hoverSelector)) {
      root.classList.remove('cursor-hover');
    }
  });
})();
