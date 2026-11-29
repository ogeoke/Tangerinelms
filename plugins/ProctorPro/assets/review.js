/*
 * ProctorPro session review: jump both recordings to a moment, and preview images in a modal
 * (native <dialog>: focus trap, Esc and backdrop come from the browser).
 */
(function () {
  'use strict';

  /** Play every recording from `at` ms into the session, in the part that covers that moment. */
  function seek(at) {
    ['screen', 'camera'].forEach(function (kind) {
      var parts = [].slice.call(document.querySelectorAll('video[data-kind="' + kind + '"]'))
        .filter(function (v) { return +v.dataset.offset <= at; });
      var video = parts[parts.length - 1];
      if (video) {
        video.currentTime = Math.max(0, (at - video.dataset.offset) / 1000 - 2); // 2 s of lead-in
        video.play().catch(function () {});
      }
    });
    var main = document.querySelector('.pp-stage');
    if (main && main.getBoundingClientRect().top < 0) main.scrollIntoView({ behavior: 'smooth' });
  }

  var dialog = document.querySelector('.pp-lightbox');
  var thumbs = [].slice.call(document.querySelectorAll('.pp-thumb'));
  var current = 0;

  function show(index) {
    current = (index + thumbs.length) % thumbs.length;
    var t = thumbs[current];
    var img = dialog.querySelector('img');
    img.src = t.dataset.src;
    img.alt = t.dataset.caption;
    dialog.querySelector('#pp-lightbox-caption').textContent = t.dataset.caption;
    dialog.querySelector('.pp-lightbox__count').textContent = thumbs.length > 1 ? (current + 1) + ' / ' + thumbs.length : '';
    dialog.querySelectorAll('.pp-lightbox__nav').forEach(function (b) { b.hidden = thumbs.length < 2; });
    dialog.querySelector('[data-play]').hidden = !('offset' in t.dataset);
  }

  document.addEventListener('click', function (e) {
    var seekBtn = e.target.closest('.proctorpro-seek');
    if (seekBtn) { seek(+seekBtn.dataset.offset); return; }

    var thumb = e.target.closest('.pp-thumb');
    if (thumb && dialog) {
      show(thumbs.indexOf(thumb));
      dialog.showModal();
    }
  });

  if (!dialog) return;

  dialog.addEventListener('click', function (e) {
    if (e.target === dialog || e.target.closest('[data-close]')) { dialog.close(); return; }
    var step = e.target.closest('[data-step]');
    if (step) { show(current + +step.dataset.step); return; }
    if (e.target.closest('[data-play]')) {
      dialog.close();
      seek(+thumbs[current].dataset.offset);
    }
  });
  dialog.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight') show(current + 1);
    if (e.key === 'ArrowLeft') show(current - 1);
  });
  // back on the thumbnail of the image last shown
  dialog.addEventListener('close', function () { thumbs[current].focus(); });

})();
