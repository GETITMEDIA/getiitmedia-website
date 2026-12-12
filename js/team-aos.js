/* ==========================================================================
   Team page scroll animations (AOS). Runs just before AOS.init() and tags the
   blocks here, so it also covers the sections team.php renders from
   data/team.json.

   "tm-up" / "tm-zoom" use the `translate` and `scale` properties, not
   `transform`, so cards that are tilted or positioned with transform keep
   their place. The attributes are removed once an element has appeared, which
   gives it back its own hover transitions.
   ========================================================================== */
(function () {
  'use strict';
  if (typeof AOS === 'undefined') return;

  var style = document.createElement('style');
  style.textContent =
    '[data-aos^="tm-"]{opacity:0;transition-property:opacity,translate,scale}' +
    '[data-aos="tm-up"]{translate:0 36px}' +
    '[data-aos="tm-zoom"]{scale:.92}' +
    '[data-aos^="tm-"].aos-animate{opacity:1;translate:0 0;scale:1}';
  document.head.appendChild(style);

  /* [selector, animation, delay step between neighbours in ms] */
  [
    ['.hz__label, .hz__title, .hz__text, .hz__actions', 'tm-up', 100],
    ['.hz__art', 'tm-zoom'],
    ['.jbs__title, .jbs__subtitle', 'tm-up', 100],
    ['.jbs__person', 'tm-zoom'],
    ['.jbs__card, .jbs__cta', 'tm-up', 100],
    ['.ho__stage', 'tm-zoom'],
    ['.ho__eyebrow, .ho__name, .ho__role, .ho__slides, .ho__cta', 'tm-up', 80],
    ['.bz__head, .sm__head, .vd__head, .cr__head, .cr__bar', 'tm-up'],
    ['.ts-card, .bz-card, .vd-card', 'tm-up', 120],
    ['.cm-card', 'tm-zoom', 120],
    ['.sm-story, .cr-plate', 'tm-up', 120],
    ['.wk__head', 'tm-up'],
    ['.wk__desks > li', 'tm-up', 70],
    ['.wk__bar', 'tm-up']
  ].forEach(function (rule) {
    var count = new Map();               /* position among siblings */
    document.querySelectorAll(rule[0]).forEach(function (el) {
      if (el.hasAttribute('data-aos')) return;   /* keep what the page set */
      var i = count.get(el.parentNode) || 0;
      count.set(el.parentNode, i + 1);
      el.setAttribute('data-aos', rule[1]);
      if (rule[2]) el.setAttribute('data-aos-delay', String(Math.min(i * rule[2], 480)));
    });
  });

  document.addEventListener('transitionend', function (e) {
    var el = e.target;
    var aos = el.getAttribute && (el.getAttribute('data-aos') || '');
    if (!aos || !el.classList.contains('aos-animate')) return;
    var doneProp = aos === 'tm-floor' ? 'transform' : 'opacity';
    if (e.propertyName === doneProp && /^tm-/.test(aos)) {
      el.removeAttribute('data-aos');
      el.removeAttribute('data-aos-delay');
      el.removeAttribute('data-aos-duration');
    }
  });
})();
