/*
 * ProctorPro bridge, loaded on every proctored test page. The page runs inside the exam room
 * (window.top, see proctorpro.js); this script carries the session token to the next page,
 * tells the room how the learner is leaving, and blocks the clipboard.
 */
(function () {
  'use strict';

  var room = null;
  try { room = window.top !== window && window.top.ProctorPro; } catch (e) { /* not same origin */ }

  if (!room || !room.isActive()) {
    // opened outside the exam room (another tab, a copied link): the test stays hidden
    document.documentElement.classList.add('proctorpro-outside');
    document.addEventListener('DOMContentLoaded', function () {
      document.body.innerHTML = '<main class="proctorpro-outside-msg"><p>This proctored test can only be taken from its introduction page.</p></main>';
    });
    return;
  }

  document.documentElement.classList.add('proctorpro-embedded');

  window.ProctorProBridge = {
    /** Used by the room to submit the test (auto-submit after repeated violations). */
    submit: function () {
      var form = document.getElementById('test_play');
      if (!form) return;
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'show_result';
      input.value = '1';
      form.appendChild(input);
      form.submit();
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('test_play');
    if (!form) return;
    // every test page request must carry the session token (checked by lms.test.play.starting)
    var token = document.createElement('input');
    token.type = 'hidden';
    token.name = 'pp_token';
    token.value = room.token();
    form.appendChild(token);

    form.addEventListener('submit', function (e) {
      var name = e.submitter && e.submitter.name;
      room.leaving(name === 'show_result' ? 'submitted' : name === 'test_save_keep' ? 'saved_for_later' : '');
    });
  });

  // the timer submits the form without a submit event
  window.addEventListener('pagehide', function () {
    var elapsed = document.getElementById('time_elapsed');
    if (elapsed && elapsed.value === '1') room.leaving('submitted');
  });

  if (room.has('clipboard')) {
    ['copy', 'cut', 'paste', 'contextmenu'].forEach(function (type) {
      document.addEventListener(type, function (e) {
        e.preventDefault();
        room.report('CLIPBOARD', type);
      }, true);
    });
  }
})();
