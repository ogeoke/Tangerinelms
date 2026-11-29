/*
 * ProctorPro runtime, loaded on the test intro page.
 *
 * The intro page becomes the "exam room": it keeps the camera, microphone and screen streams,
 * the recorders and the detectors, and the test pages run inside an iframe in it. Test pages
 * reload on every question page; the room never does, so recording is never interrupted.
 * bridge.js (on each test page) talks back to window.top.ProctorPro.
 */
(function () {
  'use strict';

  var C = window.ProctorProConfig;
  var form = document.getElementById('test_intro');
  if (!C || !form) return;

  var FINISH_WAIT_MS = 20000; // longest the learner waits for the recording upload before seeing the result
  var CHUNK_MS = 10000;      // recorder timeslice: at most this much video is lost on a crash
  var HEARTBEAT_MS = 20000;
  var FACE_EVERY_MS = 2000;
  var COOLDOWN_MS = 10000;   // same violation type is not reported again within this window
  var NOISE_WINDOW = 10;     // noise: the last 2 s ...
  var NOISE_LOUD = 5;        // ... loud for at least half of it
  var MIN_BRIGHTNESS = 45;   // average camera luma (0-255) below which the room is too dark
  // common virtual camera / microphone drivers (a renamed device still gets through)
  var VIRTUAL_DEVICE = /virtual|\bobs\b|manycam|snap camera|xsplit|droidcam|epoccam|iriun|camtwist|\bndi\b|vb-audio|voicemeeter|blackhole|loopback|soundflower/i; // whole words: OBSBOT webcams are real
  var FRAME = 'proctorpro-exam';
  var START_REFUSED_KEY = 'proctorpro-start-refused';

  var MESSAGES = {
    TAB_HIDDEN: 'You left the exam tab. Stay on the exam page.',
    FOCUS_LOST: 'Another window or application took focus. Stay in the exam.',
    FULLSCREEN_EXIT: 'You left fullscreen.',
    MULTIPLE_MONITORS: 'An extra monitor is connected. Use a single screen.',
    CLIPBOARD: 'Copy, paste and right click are not allowed.',
    NO_FACE: 'Your face is not visible. Look at the camera.',
    MULTIPLE_FACES: 'More than one person is in view.',
    FACE_MISMATCH: 'The person in view does not match the enrolled face.',
    FACE_SPOOF: 'The camera image does not look like a live person.',
    NOISE: 'Noise or voices detected. Keep the room quiet.',
    SCREEN_SHARE_STOPPED: 'Screen sharing stopped.',
    CAMERA_LOST: 'The camera or microphone was disconnected.',
    LOOKING_AWAY: 'Keep your eyes on the screen.',
    TALKING: 'Talking is not allowed during the exam.'
  };

  var S = {
    sessionId: 0, token: '', startedAt: 0, active: false, finishing: false,
    camera: null, screen: null, human: null, reference: null, referenceJpeg: null,
    recorders: {}, segment: { screen: 0, camera: 0 }, queue: [], uploading: false, drained: [],
    last: {}, count: 0, reason: '', autoSubmitting: false, timers: [], audio: null,
    breakLeftMs: (C.breakMinutes || 0) * 60000, onBreak: false
  };

  var has = function (d) { return C.detectors.indexOf(d) !== -1; };
  var needsCamera = ['camera', 'face', 'identity', 'noise', 'talking', 'idcheck', 'roomscan', 'gaze'].some(has);
  var needsFace = has('face') || has('identity') || has('idcheck') || has('gaze');
  var ROOM_SCAN_MS = 20000;
  var GAZE_YAW = 0.45;       // radians (~26°) of head turn left/right counted as looking away
  var GAZE_PITCH = 0.40;     // radians (~23°) of head tilt up/down
  var sleep = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };

  // ------------------------------------------------------------------ server

  function api(task, body) {
    var headers = { 'X-Signature': C.signature };
    if (S.token) headers['X-ProctorPro-Token'] = S.token;
    if (!(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body || {});
    }
    return fetch(C.endpoint + task, { method: 'POST', headers: headers, body: body, credentials: 'same-origin' })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) {
          if (!r.ok || !j.success) {
            var err = new Error(j.error || ('HTTP ' + r.status));
            err.status = r.status;
            throw err;
          }
          return j;
        });
      });
  }

  // --------------------------------------------------------------- intro gate

  // the room left after the server refused to start the exam (see onFrameLoad)
  (function () {
    var refused = false;
    try { refused = sessionStorage.getItem(START_REFUSED_KEY) === '1'; sessionStorage.removeItem(START_REFUSED_KEY); } catch (e) { /* storage blocked */ }
    if (!refused) return;
    var note = document.createElement('p');
    note.className = 'proctorpro-start-error';
    note.setAttribute('role', 'alert');
    note.textContent = 'The exam could not start: the proctoring server did not accept the session. Please try again; if this happens again, contact your administrator.';
    var intro = document.getElementById('proctorpro-intro');
    intro.insertBefore(note, intro.querySelector('.proctorpro-rules'));
    note.scrollIntoView({ block: 'center' });
  })();

  document.getElementById('proctorpro-consent').addEventListener('change', function () {
    this.closest('.form-check').classList.remove('proctorpro-required');
  });

  form.addEventListener('submit', function (ev) {
    var submitter = ev.submitter;
    if (submitter && submitter.name === 'show_review') return; // reviewing a finished attempt is not an exam
    ev.preventDefault();
    var consent = document.getElementById('proctorpro-consent');
    if (!consent.checked) {
      consent.focus();
      consent.closest('.form-check').classList.add('proctorpro-required');
      return;
    }
    if (supported()) openWizard(submitter, false);
  });

  // the same checks without starting anything, so learners can fix their setup before test day
  document.getElementById('proctorpro-check').addEventListener('click', function () {
    if (supported()) openWizard(null, true);
  });

  // the face models are large and slow on a busy server: fetch them while the learner reads the rules,
  // so the face step does not wait for the download (later visits load them from the browser's cache)
  if (needsFace) {
    var preloadFaces = function () { loadHuman().catch(function () { /* the face step retries and reports it */ }); };
    if (window.requestIdleCallback) window.requestIdleCallback(preloadFaces, { timeout: 3000 }); else setTimeout(preloadFaces, 1500);
  }

  // appeal against a reviewed session (learner's review results on the intro page)
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-appeal]');
    if (!btn) return;
    var box = btn.closest('.proctorpro-appeal');
    var status = box.querySelector('.proctorpro-appeal__status');
    btn.disabled = true;
    api('appeal', { session_id: +btn.dataset.appeal, message: box.querySelector('textarea').value }).then(function () {
      box.outerHTML = '<p class="proctorpro-outcomes__appeal">Your appeal: <em>waiting for a reviewer</em></p>';
    }, function (err) {
      status.textContent = err.message;
      btn.disabled = false;
    });
  });

  /** WebM where the browser can (Chrome, Edge, Firefox), otherwise fragmented MP4 (Safari). */
  function recordingType() {
    if (!window.MediaRecorder || !MediaRecorder.isTypeSupported) return null;
    var mime = ['video/webm;codecs=vp8,opus', 'video/webm;codecs=vp8', 'video/webm', 'video/mp4;codecs=avc1,mp4a.40.2', 'video/mp4']
      .filter(function (m) { return MediaRecorder.isTypeSupported(m); })[0];
    return mime ? { mime: mime, format: mime.indexOf('mp4') > -1 ? 'mp4' : 'webm' } : null;
  }

  function supported() {
    if (navigator.mediaDevices && (!has('screen') || navigator.mediaDevices.getDisplayMedia) && recordingType()) return true;
    alert('This browser cannot run a proctored test. Use a recent Chrome, Edge, Firefox or Safari on a computer.');
    return false;
  }

  // ------------------------------------------------------------------ wizard

  function openWizard(submitter, practice) {
    S.idImage = S.idSimilarity = S.roomScan = null; // nothing from an earlier try (or a setup test) is reused
    var steps = [];
    if (needsCamera) steps.push({ label: 'Allow camera' + (has('camera') || has('noise') ? ' and microphone' : ''), action: 'Allow camera', run: enableCamera });
    if (needsFace) steps.push({ label: 'Verify your face', action: 'Capture my face', run: enrolFace });
    if (has('idcheck')) steps.push({ label: 'Show your photo ID', action: 'Capture my ID', run: idCheck });
    if (has('roomscan')) steps.push({ label: 'Scan your room and desk', action: 'Start the 20-second scan', run: roomScan });
    if (has('screen')) steps.push({ label: 'Share your entire screen', action: 'Share entire screen', run: shareScreen });
    if (has('monitors')) steps.push({ label: 'Use a single monitor', action: 'Check monitors', run: checkMonitors });
    if (practice) {
      steps.push({ label: 'All set', action: 'Finish', run: function () {
        stopTracks();
        document.getElementById('proctorpro-check-result').textContent = 'Your setup passed all checks.';
      } });
    } else {
      steps.push({ label: 'Start the exam' + (has('fullscreen') ? ' in fullscreen' : ''), action: 'Start the exam', run: function () { return start(submitter); } });
    }

    var dlg = document.createElement('dialog');
    dlg.className = 'proctorpro-wizard';
    dlg.setAttribute('aria-labelledby', 'proctorpro-wizard-title');
    dlg.innerHTML =
      '<h2 id="proctorpro-wizard-title">' + (practice ? 'Test my setup' : 'Proctoring checks') + '</h2>' +
      '<ol class="proctorpro-steps">' + steps.map(function (s) { return '<li>' + s.label + '</li>'; }).join('') + '</ol>' +
      '<video class="proctorpro-preview" muted playsinline hidden></video>' +
      '<div class="proctorpro-meter" hidden><span class="proctorpro-meter__label">Microphone</span><span class="proctorpro-meter__bar"><span></span></span></div>' +
      '<p class="proctorpro-status" role="status" aria-live="polite"></p>' +
      '<div class="proctorpro-actions"><button type="button" class="forma-button forma-button--light" data-cancel>Cancel</button>' +
      '<button type="button" class="forma-button" data-next></button></div>';
    document.body.appendChild(dlg);

    var i = 0;
    var items = dlg.querySelectorAll('.proctorpro-steps li');
    var next = dlg.querySelector('[data-next]');
    var status = dlg.querySelector('.proctorpro-status');
    var show = function () {
      items.forEach(function (li, n) { li.className = n < i ? 'done' : (n === i ? 'current' : ''); });
      next.textContent = steps[i].action;
      next.disabled = false;
    };
    S.say = function (text) { status.textContent = text; };
    S.preview = dlg.querySelector('.proctorpro-preview');

    next.addEventListener('click', function () {
      next.disabled = true;
      S.say('');
      // called synchronously inside the click, as browsers require for fullscreen
      if (!practice && i === steps.length - 1 && has('fullscreen') && document.documentElement.requestFullscreen) {
        document.documentElement.requestFullscreen().catch(function () {});
      }
      if (!practice && i === steps.length - 1 && navigator.clipboard) {
        navigator.clipboard.writeText('').catch(function () {}); // nothing copied before the exam can be pasted into it
      }
      // audio contexts made outside a click stay suspended: the meter and the noise check need one
      if (steps[i].run === enableCamera || (!practice && i === steps.length - 1 && has('noise'))) audioContext();
      Promise.resolve().then(steps[i].run).then(function () {
        if (++i < steps.length) show(); else dlg.close();
      }).catch(function (err) {
        S.say(err && err.message ? err.message : String(err));
        next.textContent = steps[i].action;
        next.disabled = false;
      });
    });
    dlg.querySelector('[data-cancel]').addEventListener('click', function () {
      if (S.stopRoomScan) S.stopRoomScan();
      stopTracks();
      dlg.close();
    });
    dlg.addEventListener('close', function () { dlg.remove(); });
    show();
    dlg.showModal();
  }

  function enableCamera() {
    if (S.camera) S.camera.getTracks().forEach(function (t) { t.stop(); });
    return navigator.mediaDevices.getUserMedia({
      video: { width: { ideal: 640 }, height: { ideal: 480 } },
      // raw microphone: the browser's noise suppression and gain control would hide the noise we measure
      audio: has('camera') || has('noise') ? { echoCancellation: true, noiseSuppression: false, autoGainControl: false } : false
    }).catch(function (err) {
      throw new Error(err.name === 'NotAllowedError'
        ? 'Camera access was blocked. Allow it in the browser address bar, then try again.'
        : 'No usable camera or microphone was found (' + err.name + ').');
    }).then(function (stream) {
      var fake = stream.getTracks().filter(function (t) { return VIRTUAL_DEVICE.test(t.label); })[0];
      if (fake) {
        stream.getTracks().forEach(function (t) { t.stop(); });
        throw new Error('Virtual cameras and microphones are not allowed ("' + fake.label + '"). Choose your real camera and microphone in the browser settings, then try again.');
      }
      S.camera = stream;
      S.preview.srcObject = stream;
      S.preview.hidden = false;
      return S.preview.play();
    }).then(checkLight).then(showMeter);
  }

  /** Average brightness of the camera picture, once the camera has adjusted its exposure. */
  function checkLight() {
    return sleep(800).then(function () {
      var video = S.preview;
      if (!video.videoWidth) return;
      var canvas = document.createElement('canvas');
      canvas.width = 64;
      canvas.height = 48;
      var ctx = canvas.getContext('2d');
      ctx.drawImage(video, 0, 0, 64, 48);
      var px = ctx.getImageData(0, 0, 64, 48).data;
      var sum = 0;
      for (var i = 0; i < px.length; i += 4) sum += 0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2];
      if (sum / (px.length / 4) < MIN_BRIGHTNESS) {
        throw new Error('Your room is too dark for the camera. Turn on a light or face a window, then try again.');
      }
    });
  }

  /** Live microphone level in the checks dialog, marked when it would count as noise. */
  function showMeter() {
    var meter = document.querySelector('.proctorpro-wizard .proctorpro-meter');
    var track = S.camera && S.camera.getAudioTracks()[0];
    if (!meter || !track) return;
    var ctx = audioContext();
    var analyser = ctx.createAnalyser();
    analyser.fftSize = 2048;
    var source = ctx.createMediaStreamSource(new MediaStream([track]));
    source.connect(analyser);
    var samples = new Float32Array(analyser.fftSize);
    var fill = meter.querySelector('.proctorpro-meter__bar span');
    meter.hidden = false;
    (function draw() {
      if (!meter.isConnected) { source.disconnect(); return; }
      analyser.getFloatTimeDomainData(samples);
      var sum = 0;
      for (var i = 0; i < samples.length; i++) sum += samples[i] * samples[i];
      var db = 20 * Math.log10(Math.sqrt(sum / samples.length) || 1e-8);
      fill.style.width = Math.max(0, Math.min(100, (db + 70) * 2)) + '%';
      meter.classList.toggle('is-loud', db > C.noiseThresholdDb);
      requestAnimationFrame(draw);
    })();
  }

  /** Face recognition (~10 MB of models), loaded once per page; Human keeps the models in IndexedDB for later visits. */
  function loadHuman() {
    if (S.human) return Promise.resolve(S.human);
    if (S.say) S.say('Loading face recognition…');
    if (S.humanLoading) return S.humanLoading; // the intro page may already be fetching it
    S.humanLoading = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = C.assets + 'vendor/human/human.js';
      s.onload = resolve;
      s.onerror = function () { reject(new Error('Face recognition could not be loaded.')); };
      document.head.appendChild(s);
    }).then(function () {
      var human = new window.Human.Human({
        modelBasePath: C.assets + 'vendor/human/models/',
        debug: false, warmup: 'none', cacheSensitivity: 0,
        face: {
          enabled: true,
          // low on purpose: a photo ID's face scores ~0.25-0.35; faces() decides what counts
          detector: { rotation: false, maxDetected: 4, minConfidence: 0.2, return: false },
          mesh: { enabled: true }, iris: { enabled: false }, emotion: { enabled: false },
          description: { enabled: true }, antispoof: { enabled: true }, liveness: { enabled: true }
        },
        body: { enabled: false }, hand: { enabled: false },
        object: { enabled: false },
        gesture: { enabled: false }, segmentation: { enabled: false }
      });
      return human.load().then(function () { S.human = human; return human; });
    }).catch(function (err) {
      S.humanLoading = null; // so the face step can try again
      throw err;
    });
    return S.humanLoading;
  }

  /** Faces whose detection confidence is at least minBox (0.5 for people in front of the camera). */
  function faces(minBox) {
    return S.human.detect(S.preview).then(function (res) {
      return (res.face || []).filter(function (f) { return f.boxScore >= (minBox || 0.5) && f.faceScore >= 0.5; });
    });
  }

  /**
   * The learner holds the photo ID on its own close to the camera, so the stored image is large enough
   * for the reviewer to read. Its photo must match the face enrolled in the previous step; the name on
   * the ID and that it is a real ID document are checked by the reviewer.
   */
  function idCheck() {
    S.say('Hold your photo ID close to the camera so it fills the picture, photo side towards the camera, and keep still…');
    // the ID photo is not found in every frame: look at up to 8 frames
    var tries = 0;
    var look = function () {
      return faces(0.2).then(function (found) {
        if (found.length >= 1 || ++tries >= 8) return found;
        return sleep(600).then(look);
      });
    };
    return sleep(1000).then(look).then(function (found) {
      if (!found.length) throw new Error('No photo was found on your ID. Hold it closer, flat and in good light, then try again.');
      // if the learner is also in view, the ID is the face that looks least like a live person
      var realness = function (f) { return typeof f.real === 'number' ? f.real : 0; };
      var idFace = found.slice().sort(function (a, b) { return realness(a) - realness(b); })[0];
      if (!idFace.embedding || !idFace.embedding.length) throw new Error('The photo on your ID could not be read. Hold it closer and in good light.');
      var similarity = S.human.match.similarity(S.reference, idFace.embedding);
      if (similarity < Math.max(0.3, C.faceMatchThreshold - 0.15)) {
        throw new Error('The photo on your ID does not match your face. Use your own government photo ID.');
      }
      S.idSimilarity = Math.round(similarity * 100) / 100;
      S.idImage = snapshot(S.preview.videoWidth || 640, 0.9); // full camera resolution, so the ID is readable
      S.say('ID photo checked.');
    });
  }

  /** A 20-second camera recording of the room, desk and floor, uploaded once the session starts. */
  function roomScan() {
    if (!live(S.camera)) return enableCamera().then(roomScan);
    return new Promise(function (resolve, reject) {
      var type = recordingType();
      var rec = new MediaRecorder(S.camera, { mimeType: type.mime, videoBitsPerSecond: 600000 });
      var parts = [];
      var left = ROOM_SCAN_MS / 1000;
      rec.ondataavailable = function (e) { if (e.data.size) parts.push(e.data); };
      rec.onstop = function () {
        clearInterval(timer);
        if (left > 0) { reject(new Error('The room scan was interrupted. Start it again.')); return; }
        S.roomScan = new Blob(parts, { type: type.mime });
        S.roomScan.format = type.format;
        S.say('Room scan recorded.');
        resolve();
      };
      var button = document.querySelector('.proctorpro-wizard [data-next]');
      var say = function () {
        S.say('Recording: slowly turn your camera around the whole room, then show your desk and the floor under it. ' + left + ' s left.');
        if (button) button.textContent = 'Scanning… ' + left + ' s';
      };
      var timer = setInterval(function () {
        left -= 1;
        if (left > 0) say(); else rec.stop();
      }, 1000);
      say();
      rec.start();
      S.stopRoomScan = function () { if (rec.state !== 'inactive') rec.stop(); };
    });
  }

  function enrolFace() {
    return loadHuman().then(function () {
      S.say('Look straight at the camera…');
      return faces();
    }).then(function (found) {
      if (found.length === 0) throw new Error('No face found. Sit in good light, facing the camera, then try again.');
      if (found.length > 1) throw new Error('More than one face is in view. Only you may be in front of the camera.');
      var face = found[0];
      if (!face.embedding || !face.embedding.length) throw new Error('Your face could not be read clearly. Try again.');
      if (typeof face.real === 'number' && face.real < 0.4) throw new Error('The camera image does not look like a live person.');
      // a resumed attempt stays locked to the face enrolled when it first started
      if (C.priorEmbedding) {
        if (S.human.match.similarity(C.priorEmbedding, face.embedding) < C.faceMatchThreshold) {
          throw new Error('Your face does not match the person who started this attempt.');
        }
        S.reference = C.priorEmbedding;
      } else {
        S.reference = Array.prototype.slice.call(face.embedding);
      }
      S.referenceJpeg = snapshot();
      S.say('Face verified.');
    });
  }

  function shareScreen() {
    return navigator.mediaDevices.getDisplayMedia({ video: { displaySurface: 'monitor', frameRate: 10 }, audio: false })
      .then(function (stream) {
        var surface = stream.getVideoTracks()[0].getSettings().displaySurface;
        if (surface && surface !== 'monitor') {
          stream.getTracks().forEach(function (t) { t.stop(); });
          throw new Error('Share your entire screen, not a window or a tab.');
        }
        if (S.screen) S.screen.getTracks().forEach(function (t) { t.stop(); });
        S.screen = stream;
      }, function (err) {
        throw new Error(err.name === 'NotAllowedError' ? 'Screen sharing is required to take this test.' : 'Screen sharing failed (' + err.name + ').');
      });
  }

  function checkMonitors() {
    if (window.screen.isExtended) throw new Error('A second monitor is connected. Disconnect it, then check again.');
  }

  // ------------------------------------------------------------------- start

  /** True when the stream exists and none of its tracks has ended. */
  function live(stream) {
    return !!stream && stream.getTracks().length > 0 && stream.getTracks().every(function (t) { return t.readyState === 'live'; });
  }

  /**
   * The screen share or the camera can end between its setup step and the start (Chrome's "Stop sharing" bar,
   * a camera taken by another app or unplugged). A recorder cannot start on an ended stream ("There was an error
   * starting the MediaRecorder"), so get them again first: this still runs inside the Start click, which the
   * screen-share prompt needs.
   */
  function ensureStreams() {
    var ready = Promise.resolve();
    if (needsCamera && !live(S.camera)) {
      ready = ready.then(function () { S.say('The camera stopped. Reconnecting it…'); return enableCamera(); });
    }
    if (has('screen') && !live(S.screen)) {
      ready = ready.then(function () { S.say('Screen sharing stopped. Share your entire screen again.'); return shareScreen(); });
    }
    return ready;
  }

  function start(submitter) {
    return ensureStreams().then(function () {
      S.say('Starting…');
      return api('start', {
        idTrack: C.idTrack, embedding: S.reference, reference: S.referenceJpeg,
        id_image: S.idImage, id_similarity: S.idSimilarity, room_scan: !!S.roomScan
      });
    }).then(function (res) {
      S.sessionId = res.session_id;
      S.token = res.token;
      S.startedAt = Date.now();
      S.active = true;

      buildRoom();
      if (has('screen') && S.screen) record('screen', S.screen);
      if (has('camera') && S.camera) record('camera', S.camera);
      if (S.roomScan) {
        S.queue.push({ kind: 'roomscan', segment: 1, index: 0, offset: 0, blob: S.roomScan, format: S.roomScan.format });
        pump();
      }
      startDetectors();
      var misses = 0;
      S.timers.push(setInterval(function () {
        api('heartbeat', { session_id: S.sessionId }).then(function () {
          if (misses >= 2) unblock('offline');
          misses = 0;
        }, function (err) {
          if (err.status === 403) { sessionClosed(); return; }
          // the server refuses test pages after 90 s without a heartbeat: hold the exam before that
          if (++misses === 2) block('The connection to the proctoring server was lost. Reconnecting… Your answers on this page are kept.', null, null, 'offline');
        });
      }, HEARTBEAT_MS));
      window.addEventListener('beforeunload', guardUnload);

      // the test pages open inside the room, carrying the session token
      hidden(form, 'pp_token', S.token);
      if (submitter && submitter.name) hidden(form, submitter.name, submitter.value);
      form.target = FRAME;
      block('Loading your exam…', null, null, 'loading'); // the frame stays blank until the first test page arrives
      form.submit();
    });
  }

  function hidden(target, name, value) {
    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    target.appendChild(input);
  }

  /** The server closed this session (reviewer, stale-session cleanup): stop the room and offer a reload. */
  function sessionClosed() {
    if (S.closed) return;
    S.closed = true;
    S.active = false; // no more heartbeats or violations, and the reload is not held by the leave-page prompt
    S.timers.forEach(clearInterval);
    block('The proctoring session was closed. Reload the page to continue.', 'Reload', function () {
      window.removeEventListener('beforeunload', guardUnload);
      window.location.reload();
      return new Promise(function () {}); // keep the cover until the page goes
    }, 'closed');
  }

  function guardUnload(ev) {
    if (S.active || S.queue.length) {
      ev.preventDefault();
      ev.returnValue = '';
    }
  }

  // -------------------------------------------------------------------- room

  function buildRoom() {
    var room = document.createElement('div');
    room.id = 'proctorpro-room';
    room.innerHTML =
      '<iframe name="' + FRAME + '" title="Exam"></iframe>' +
      '<aside class="proctorpro-hud" tabindex="0" aria-label="Proctoring status. Drag or use the arrow keys to move it.">' +
      (S.camera ? '<video muted playsinline aria-hidden="true"></video>' : '') +
      '<div><strong></strong><span class="proctorpro-rec">Recording</span><span class="proctorpro-count">Violations: 0</span>' +
      (S.breakLeftMs > 0 ? '<button type="button" class="proctorpro-break-btn"></button>' : '') + '</div></aside>' +
      '<div class="proctorpro-toast" role="status" aria-live="polite"></div>' +
      '<div class="proctorpro-block" role="alertdialog" aria-modal="true" aria-labelledby="proctorpro-block-msg" hidden>' +
      '<div><p id="proctorpro-block-msg"></p><div class="proctorpro-block-actions"><button type="button" class="forma-button"></button>' +
      '<button type="button" class="forma-button forma-button--light proctorpro-block-alt" hidden></button></div></div></div>';
    document.body.appendChild(room);
    document.documentElement.classList.add('proctorpro-in-room');
    room.querySelector('.proctorpro-hud strong').textContent = C.userName;
    var bubble = room.querySelector('.proctorpro-hud video');
    if (bubble) {
      bubble.srcObject = S.camera;
      bubble.play().catch(function () {});
      S.preview = bubble; // the wizard's video leaves the page (and pauses); face checks and snapshots use this one
    }
    S.room = room;
    S.frame = room.querySelector('iframe');
    S.frame.addEventListener('load', onFrameLoad);
    movable(room.querySelector('.proctorpro-hud'));
    var breakBtn = room.querySelector('.proctorpro-break-btn');
    if (breakBtn) {
      breakBtn.addEventListener('click', startBreak);
      breakLabel();
    }
  }

  /** The badge can be dragged (or moved with the arrow keys) anywhere inside the room, off whatever it covers. */
  function movable(el) {
    function moveTo(x, y) {
      el.style.transform = 'none';
      el.style.bottom = 'auto';
      el.style.left = Math.max(0, Math.min(x, S.room.clientWidth - el.offsetWidth)) + 'px';
      el.style.top = Math.max(0, Math.min(y, S.room.clientHeight - el.offsetHeight)) + 'px';
    }
    el.addEventListener('pointerdown', function (e) {
      if (e.button !== 0 || e.target.closest('button')) return;
      var r = el.getBoundingClientRect(); // the room covers the viewport: client and room coordinates match
      var dx = e.clientX - r.left, dy = e.clientY - r.top;
      el.setPointerCapture(e.pointerId);
      el.classList.add('dragging');
      var move = function (ev) { moveTo(ev.clientX - dx, ev.clientY - dy); };
      var up = function () {
        el.classList.remove('dragging');
        el.removeEventListener('pointermove', move);
        el.removeEventListener('pointerup', up);
        el.removeEventListener('pointercancel', up);
      };
      el.addEventListener('pointermove', move);
      el.addEventListener('pointerup', up);
      el.addEventListener('pointercancel', up);
    });
    el.addEventListener('keydown', function (e) {
      var step = { ArrowLeft: [-20, 0], ArrowRight: [20, 0], ArrowUp: [0, -20], ArrowDown: [0, 20] }[e.key];
      if (!step || e.target !== el) return;
      e.preventDefault();
      var r = el.getBoundingClientRect();
      moveTo(r.left + step[0], r.top + step[1]);
    });
    // keep it on screen when the window is resized (e.g. leaving fullscreen)
    window.addEventListener('resize', function () { if (el.style.top) { var r = el.getBoundingClientRect(); moveTo(r.left, r.top); } });
  }

  function onFrameLoad() {
    var inExam = false;
    try {
      // a new iframe first "loads" about:blank before the test page arrives
      if (S.frame.contentWindow.location.href === 'about:blank') return;
      inExam = !!S.frame.contentWindow.ProctorProBridge;
    } catch (e) { /* left the site */ }
    if (inExam) { S.examSeen = true; unblock('loading'); return; }
    if (!S.active) return;
    if (!S.examSeen) {
      // the server refused the very first test page: the exam never started. Leave the room and say so on the
      // intro page, rather than leaving the learner inside the room's frame on an error page.
      S.startRefused = true;
      finish('error');
      return;
    }
    finish(S.autoSubmitting ? 'auto_submitted' : (S.reason || 'left_exam'));
  }

  function toast(text) {
    var el = S.room.querySelector('.proctorpro-toast');
    el.textContent = text;
    el.classList.add('show');
    clearTimeout(S.toastTimer);
    S.toastTimer = setTimeout(function () { el.classList.remove('show'); }, 5000);
  }

  /** Cover the exam until the learner fixes the problem (fullscreen, screen share, camera). */
  /** `alt` ({ label, run }): a second way out of the cover, e.g. submitting the exam instead of sharing the screen again. */
  function block(message, label, fix, key, alt) {
    var el = S.room.querySelector('.proctorpro-block');
    if (key !== 'confirm-submit' && key !== 'loading') S.lastBlock = [message, label, fix, key, alt]; // what Cancel on the submit confirmation returns to
    el.dataset.key = key || '';
    var seq = S.blockSeq = (S.blockSeq || 0) + 1; // a fix may open another cover: only this one is closed after it
    var btn = el.querySelector('button');
    var altBtn = el.querySelector('.proctorpro-block-alt');
    altBtn.hidden = !alt;
    altBtn.textContent = alt ? alt.label : '';
    altBtn.onclick = alt ? alt.run : null;
    el.querySelector('p').textContent = message;
    btn.hidden = !label;
    btn.textContent = label || '';
    btn.onclick = function () {
      btn.disabled = true;
      Promise.resolve().then(fix).then(function () { if (S.blockSeq === seq) el.hidden = true; }, function (err) {
        el.querySelector('p').textContent = message + ' ' + (err && err.message ? err.message : '');
      }).then(function () { btn.disabled = false; });
    };
    el.hidden = false;
    if (label) btn.focus();
  }

  /**
   * Runs one of our own recovery prompts (the screen picker, the camera permission). Chrome takes the
   * page out of fullscreen and moves focus for these, so nothing is reported until they are done (plus a
   * short grace period); fullscreen is then asked back without counting a violation.
   */
  function recover(prompt) {
    S.recovering = true;
    var done = function () {
      setTimeout(function () { S.recovering = false; }, 2000);
      if (has('fullscreen') && !document.fullscreenElement) {
        block('Return to fullscreen to continue the exam.', 'Return to fullscreen', function () {
          return document.documentElement.requestFullscreen();
        });
      }
    };
    return Promise.resolve().then(prompt).then(done, function (err) {
      S.recovering = false;
      throw err; // the cover stays, with the error, so the learner can try again
    });
  }

  /** Remove the cover only if it is still the one shown for `key`. */
  function unblock(key) {
    var el = S.room.querySelector('.proctorpro-block');
    if (el.dataset.key === key) el.hidden = true;
  }

  // ------------------------------------------------------------------- breaks

  function mmss(ms) {
    var sec = Math.max(0, Math.ceil(ms / 1000));
    return Math.floor(sec / 60) + ':' + ('0' + sec % 60).slice(-2);
  }

  function breakLabel() {
    var btn = S.room.querySelector('.proctorpro-break-btn');
    if (!btn) return;
    btn.textContent = S.breakLeftMs > 0 ? 'Take a break (' + mmss(S.breakLeftMs) + ' left)' : 'No break time left';
    btn.disabled = S.breakLeftMs <= 0;
  }

  /**
   * The checks pause and the exam is covered; recording continues and the test timer keeps running.
   * The break ends when the learner resumes or the allowed time is used up.
   */
  function startBreak() {
    if (!S.active || S.onBreak || S.breakLeftMs <= 0) return;
    S.onBreak = true;
    var startedAt = Date.now();
    var offset = startedAt - S.startedAt;
    var update = function () {
      var left = S.breakLeftMs - (Date.now() - startedAt);
      if (left <= 0) { end(true); return; }
      S.room.querySelector('.proctorpro-block p').textContent =
        'You are on a break. Proctoring checks are paused, but recording continues and your test time keeps running. Break time left: ' + mmss(left) + '.';
    };
    var timer = setInterval(update, 1000);
    var end = function (timeUp) {
      if (!S.onBreak) return;
      clearInterval(timer);
      var used = Date.now() - startedAt;
      S.breakLeftMs = Math.max(0, S.breakLeftMs - used);
      S.onBreak = false;
      unblock('break');
      breakLabel();
      // logged for the reviewer as a break, not a violation
      api('violation', { session_id: S.sessionId, type: 'BREAK', detail: mmss(used) + (timeUp ? ' (all break time used)' : ''), offset_ms: offset }).catch(function () {});
      if (timeUp) toast('Your break time is over.');
      if (has('fullscreen') && !document.fullscreenElement) {
        block('Return to fullscreen to continue the exam.', 'Return to fullscreen', function () { return document.documentElement.requestFullscreen(); });
      }
    };
    block('', 'Resume the exam', function () { end(false); }, 'break');
    update();
  }

  // --------------------------------------------------------------- recording

  function record(kind, stream) {
    var seg = ++S.segment[kind];
    var offset = Date.now() - S.startedAt;
    var index = 0;
    var type = recordingType();
    var rec = new MediaRecorder(stream, { mimeType: type.mime, videoBitsPerSecond: kind === 'screen' ? 1200000 : 500000 });
    rec.ondataavailable = function (e) {
      if (e.data && e.data.size) {
        S.queue.push({ kind: kind, segment: seg, index: index++, offset: offset, blob: e.data, format: type.format });
        pump();
      }
    };
    rec.done = new Promise(function (resolve) { rec.onstop = resolve; });
    try {
      rec.start(CHUNK_MS);
    } catch (err) {
      throw new Error(kind === 'screen'
        ? 'Screen recording could not start (' + err.name + '). Share your entire screen again, then try again.'
        : 'Camera recording could not start (' + err.name + '). Reconnect your camera, then try again.');
    }
    S.recorders[kind] = rec;
  }

  function sha256(blob) {
    return blob.arrayBuffer().then(function (buf) { return crypto.subtle.digest('SHA-256', buf); }).then(function (hash) {
      return Array.prototype.map.call(new Uint8Array(hash), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    });
  }

  /** One chunk at a time, in order, retried until it is stored. */
  function pump() {
    if (S.uploading) return;
    S.uploading = true;
    var failures = 0;
    (function nextChunk() {
      var c = S.queue[0];
      if (!c) {
        S.uploading = false;
        S.drained.splice(0).forEach(function (resolve) { resolve(); });
        return;
      }
      sha256(c.blob).then(function (hash) {
        var data = new FormData();
        data.append('session_id', S.sessionId);
        data.append('kind', c.kind);
        data.append('segment', c.segment);
        data.append('index', c.index);
        data.append('offset_ms', c.offset);
        data.append('sha256', hash);
        data.append('format', c.format);
        data.append('chunk', c.blob, c.kind + '.' + c.format);
        return api('chunk', data);
      }).then(function () {
        S.queue.shift();
        failures = 0;
        nextChunk();
      }, function (err) {
        failures++;
        // 4xx (refused, too large) will never be accepted; a server error is given a few minutes, then the chunk is
        // dropped so the upload can't hang forever (the review shows a gap there)
        var permanent = err.status >= 400 && err.status < 500 && err.status !== 408 && err.status !== 429;
        if (permanent || (err.status >= 500 && failures > 8)) { S.queue.shift(); failures = 0; nextChunk(); return; }
        if (S.room && failures === 3) toast('Connection problem: the recording will be uploaded when the connection is back.');
        sleep(Math.min(30000, 1000 * Math.pow(2, failures))).then(nextChunk);
      });
    })();
  }

  function drained() {
    return S.queue.length || S.uploading ? new Promise(function (r) { S.drained.push(r); }) : Promise.resolve();
  }

  // --------------------------------------------------------------- detectors

  function report(type, detail, withSnapshot) {
    // paused during a break, and while one of our own prompts (screen picker, camera) has the page
    if (!S.active || S.onBreak || S.recovering) return;
    // the exam is being handed in (submit from a cover or the test's own button, save for later, auto-submit):
    // leaving the page, focus and fullscreen changes that follow are part of submitting, not violations
    if (S.submitting || S.autoSubmitting || S.finishing || S.reason === 'submitted' || S.reason === 'saved_for_later') return;
    var now = Date.now();
    if (now - (S.last[type] || 0) < COOLDOWN_MS) return;
    S.last[type] = now;
    toast(MESSAGES[type] || 'Proctoring rule broken.');
    var body = { session_id: S.sessionId, type: type, detail: detail || '', offset_ms: now - S.startedAt };
    if (withSnapshot) body.snapshot = snapshot();
    api('violation', body).then(function (res) {
      S.count = res.total;
      S.room.querySelector('.proctorpro-count').textContent = 'Violations: ' + res.total;
      if (res.auto_submit) autoSubmit();
    }).catch(function () { /* the recording still shows what happened */ });
  }

  function startDetectors() {
    if (has('tab')) {
      document.addEventListener('visibilitychange', function () { if (document.hidden) report('TAB_HIDDEN'); });
      // focus inside the exam iframe still counts as focus on this document
      var focused = true;
      S.timers.push(setInterval(function () {
        var now = document.hasFocus();
        if (focused && !now && !document.hidden) report('FOCUS_LOST');
        focused = now;
      }, 1000));
    }

    if (has('fullscreen')) {
      document.addEventListener('fullscreenchange', function () {
        if (!document.fullscreenElement && S.active && !S.onBreak && !S.recovering) {
          report('FULLSCREEN_EXIT');
          block('You left fullscreen. Return to fullscreen to continue the exam.', 'Return to fullscreen', function () {
            return document.documentElement.requestFullscreen();
          });
        }
      });
      if (!document.fullscreenElement) {
        block('This exam runs in fullscreen.', 'Enter fullscreen', function () { return document.documentElement.requestFullscreen(); });
      }
    }

    if (has('monitors') && 'isExtended' in window.screen) {
      var extended = false;
      S.timers.push(setInterval(function () {
        if (window.screen.isExtended && !extended) report('MULTIPLE_MONITORS');
        extended = window.screen.isExtended;
      }, 3000));
    }

    if (S.screen) {
      S.screen.getVideoTracks()[0].addEventListener('ended', function onEnded() {
        if (!S.active) return;
        report('SCREEN_SHARE_STOPPED');
        block('Screen sharing stopped. Share your entire screen again to continue, or submit the exam now.', 'Share entire screen', function () {
          return recover(function () {
            return shareScreen().then(function () {
              if (has('screen')) record('screen', S.screen);
              S.screen.getVideoTracks()[0].addEventListener('ended', onEnded);
            });
          });
        }, 'screen', { label: 'Submit exam', run: submitExam });
      });
    }

    if (S.camera) {
      S.camera.getTracks().forEach(function (track) {
        track.addEventListener('ended', function () {
          if (!S.active) return;
          report('CAMERA_LOST');
          block('The camera or microphone was disconnected. Reconnect it to continue.', 'Reconnect camera', function () {
            S.preview = S.room.querySelector('.proctorpro-hud video');
            return recover(function () {
              return enableCamera().then(function () {
                if (has('camera')) record('camera', S.camera);
                if (has('noise') || has('talking')) listenNoise();
              });
            });
          });
        });
      });
    }

    if (needsFace && S.human) watchFace();
    if (has('noise') || has('talking')) listenNoise();
  }

  /** Each problem must persist over consecutive checks before it is reported, to avoid false alarms. */
  function watchFace() {
    var streak = { none: 0, many: 0, other: 0, spoof: 0, look: 0 };
    var lastSeen = Date.now();
    var warned = false;
    var maxAway = (C.maxAwaySeconds || 0) * 1000;
    (function check() {
      if (!S.active) return;
      faces().then(function (found) {
        if (found.length || S.onBreak) { lastSeen = Date.now(); warned = false; } // a break does not count as away
        var away = Date.now() - lastSeen;
        if (maxAway && away > maxAway) {
          report('NO_FACE', 'away ' + Math.round(away / 1000) + ' s', true);
          autoSubmit('You left the camera view for more than ' + C.maxAwaySeconds + ' seconds, so the test is being submitted.');
          return;
        }
        if (maxAway && away > maxAway / 2 && !warned) {
          warned = true;
          toast('Return to the camera within ' + Math.round((maxAway - away) / 1000) + ' seconds or the test is submitted.');
        }
        streak.none = found.length === 0 ? streak.none + 1 : 0;
        streak.many = found.length > 1 ? streak.many + 1 : 0;
        var one = found.length === 1 ? found[0] : null;
        // a turned head scores lower against the enrolled (frontal) face: compare identity only when facing the camera
        var pose = one && one.rotation && one.rotation.angle;
        var frontal = !pose || (Math.abs(pose.yaw) < 0.3 && Math.abs(pose.pitch) < 0.3);
        var similarity = one && one.embedding && S.reference ? S.human.match.similarity(S.reference, one.embedding) : 1;
        if (frontal) streak.other = has('identity') && one && similarity < C.faceMatchThreshold ? streak.other + 1 : 0;
        streak.spoof = has('face') && one && typeof one.real === 'number' && one.real < 0.4 ? streak.spoof + 1 : 0;

        if (has('face') && streak.none === 3) report('NO_FACE', '', true);
        if ((has('face') || has('identity')) && streak.many === 2) report('MULTIPLE_FACES', found.length + ' faces', true);
        if (streak.other === 2) report('FACE_MISMATCH', 'similarity ' + similarity.toFixed(2), true);
        if (streak.spoof === 3) report('FACE_SPOOF', 'real ' + one.real.toFixed(2), true);

        // looking away: the head turned or tilted for 3 checks in a row (about 6 s)
        var angle = one && one.rotation && one.rotation.angle;
        var turned = angle && (Math.abs(angle.yaw) > GAZE_YAW || Math.abs(angle.pitch) > GAZE_PITCH);
        streak.look = has('gaze') && turned ? streak.look + 1 : 0;
        if (streak.look === 3) {
          report('LOOKING_AWAY', 'head turned ' + Math.round(Math.abs(angle.yaw) * 57.3) + '°, tilted ' + Math.round(Math.abs(angle.pitch) * 57.3) + '°', true);
        }
      }).catch(function () {}).then(function () { setTimeout(check, FACE_EVERY_MS); });
    })();
  }

  /** The context must be created (or resumed) inside a click, or Chrome keeps it suspended and it hears silence. */
  function audioContext() {
    if (!S.audio || S.audio.state === 'closed') S.audio = new (window.AudioContext || window.webkitAudioContext)();
    if (S.audio.state === 'suspended') S.audio.resume().catch(function () {});
    return S.audio;
  }

  /**
   * Loud in at least NOISE_LOUD of the last NOISE_WINDOW samples (200 ms each): speech has gaps between
   * words, so a run of consecutive loud samples would almost never happen while someone talks.
   */
  function listenNoise() {
    var track = S.camera && S.camera.getAudioTracks()[0];
    if (!track) return;
    var ctx = audioContext();
    if (S.noiseSource) S.noiseSource.disconnect(); // a reconnected microphone replaces the old one
    var analyser = ctx.createAnalyser();
    analyser.fftSize = 2048;
    S.noiseSource = ctx.createMediaStreamSource(new MediaStream([track]));
    S.noiseSource.connect(analyser);
    var samples = new Float32Array(analyser.fftSize);
    var spectrum = new Float32Array(analyser.frequencyBinCount);
    var binHz = ctx.sampleRate / analyser.fftSize;
    var recent = [];
    var voiced = [];
    var bandLevels = []; // last 10 s of speech-band levels, for the room's own background level
    clearInterval(S.noiseTimer);
    S.noiseTimer = setInterval(function () {
      if (ctx.state === 'closed') { clearInterval(S.noiseTimer); return; }
      if (ctx.state === 'suspended') { ctx.resume().catch(function () {}); return; }
      analyser.getFloatTimeDomainData(samples);
      var sum = 0;
      for (var i = 0; i < samples.length; i++) sum += samples[i] * samples[i];
      recent.push(20 * Math.log10(Math.sqrt(sum / samples.length) || 1e-8));
      if (recent.length > NOISE_WINDOW) recent.shift();
      var loud = recent.filter(function (db) { return db > C.noiseThresholdDb; }).length;

      // voice: most of the sound energy in the speech band (300-3400 Hz), clearly above the room's background
      analyser.getFloatFrequencyData(spectrum);
      var band = 0;
      var all = 0;
      for (var b = 1; b < spectrum.length; b++) {
        var hz = b * binHz;
        if (hz < 80 || hz > 8000) continue;
        var power = Math.pow(10, spectrum[b] / 10);
        all += power;
        if (hz >= 300 && hz <= 3400) band += power;
      }
      var bandDb = 10 * Math.log10(band || 1e-12);
      bandLevels.push(bandDb);
      if (bandLevels.length > 50) bandLevels.shift();
      var floor = bandLevels.slice().sort(function (x, y) { return x - y; })[Math.floor(bandLevels.length * 0.2)];
      voiced.push(all > 0 && band / all > 0.6 && bandDb > floor + 10);
      if (voiced.length > NOISE_WINDOW) voiced.shift();

      if (has('noise') && loud >= NOISE_LOUD) {
        report('NOISE', 'peak ' + Math.round(Math.max.apply(null, recent)) + ' dBFS');
        recent = [];
        voiced = []; // loud speech is already reported as noise
      } else if (has('talking') && bandLevels.length >= 15 && voiced.filter(Boolean).length >= NOISE_LOUD) {
        report('TALKING', 'voice for about 2 s');
        voiced = [];
      }
    }, 200);
    S.timers.push(S.noiseTimer);
  }

  function snapshot(width, quality) {
    var video = S.preview;
    if (!video || !video.videoWidth) return null;
    var canvas = document.createElement('canvas');
    canvas.width = width || 320;
    canvas.height = Math.round(canvas.width * video.videoHeight / video.videoWidth);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    return canvas.toDataURL('image/jpeg', quality || 0.7);
  }

  /** The learner ends the exam from a cover (e.g. rather than sharing the screen again): the answers so far are submitted. */
  function submitExam() {
    if (S.submitting || S.autoSubmitting) return;
    // asked on the room's own cover (a browser confirm() looks out of place and can drop fullscreen); Cancel goes back
    var previous = S.lastBlock;
    block('Submit the exam now? Your answers so far are submitted and you cannot change them afterwards.', 'Submit exam', sendExam, 'confirm-submit', {
      label: 'Cancel',
      run: function () { if (previous) block.apply(null, previous); }
    });
  }

  function sendExam() {
    if (S.submitting || S.autoSubmitting) return;
    S.submitting = true;
    S.reason = 'submitted'; // the result page that loads next ends the session as submitted, not auto-submitted
    block('Submitting your exam…', null);
    try { S.frame.contentWindow.ProctorProBridge.submit(); } catch (e) { finish('submitted'); }
  }

  function autoSubmit(message) {
    if (S.autoSubmitting) return;
    S.autoSubmitting = true;
    block(message || 'The test is being submitted automatically because of repeated violations.', null);
    try { S.frame.contentWindow.ProctorProBridge.submit(); } catch (e) { finish('auto_submitted'); }
  }

  // ------------------------------------------------------------------ finish

  function stopTracks() {
    [S.camera, S.screen].forEach(function (s) { if (s) s.getTracks().forEach(function (t) { t.stop(); }); });
  }

  function finish(reason) {
    if (S.finishing) return;
    S.finishing = true;
    S.finishReason = reason;
    S.active = false;
    S.timers.forEach(clearInterval);
    if (S.audio) S.audio.close();
    block('Saving the exam recording. Do not close this page…', null);

    var stops = Object.keys(S.recorders).map(function (k) {
      var rec = S.recorders[k];
      if (rec.state !== 'inactive') rec.stop();
      return Promise.race([rec.done, sleep(3000)]); // a recorder that never fires stop must not hold the exam
    });
    Promise.all(stops).then(function () {
      stopTracks(); // the recording is complete: release the camera and the screen share now, not after the upload
      if (navigator.clipboard) navigator.clipboard.writeText('').catch(function () {}); // may need focus; best effort
      if (document.fullscreenElement) document.exitFullscreen().catch(function () {});
      if (S.startRefused) return drained().then(endSession).then(function () {
        try { sessionStorage.setItem(START_REFUSED_KEY, '1'); } catch (e) { /* storage blocked: the page still reloads */ }
        window.location.reload(); // the intro page, with the message below
      });
      // on a slow connection the rest of the recording uploads behind the result page instead of keeping
      // the learner on this cover; leaving the page before it is done still asks for confirmation (guardUnload)
      var total = S.queue.length;
      var progress = setInterval(function () {
        var pct = total ? Math.round(100 * (total - S.queue.length) / total) : 100;
        block('Saving the exam recording (' + pct + '%). Do not close this page…', null);
      }, 1000);
      return Promise.race([drained(), sleep(FINISH_WAIT_MS)]).then(function () {
        clearInterval(progress);
        showResult();
        return drained();
      }).then(endSession);
    });
  }

  function endSession() {
    return api('end', { session_id: S.sessionId, reason: S.finishReason }).catch(function () {}).then(function () {
      window.removeEventListener('beforeunload', guardUnload);
      var note = S.room.querySelector('.proctorpro-uploading');
      if (note) note.remove();
    });
  }

  function showResult() {
    var hud = S.room.querySelector('.proctorpro-hud');
    if (hud) hud.remove();
    S.room.querySelector('.proctorpro-block').hidden = true;
    if (S.queue.length || S.uploading) {
      S.room.insertAdjacentHTML('beforeend', '<div class="proctorpro-uploading" role="status">Uploading the rest of your exam recording. Keep this page open.</div>');
    }
    document.documentElement.classList.add('proctorpro-finished');
    // links and forms of the result page leave the room
    try { S.frame.contentDocument.head.insertAdjacentHTML('afterbegin', '<base target="_top">'); } catch (e) { /* not same origin */ }
  }

  window.ProctorPro = {
    isActive: function () { return S.active; },
    has: has,
    token: function () { return S.token; },
    report: report,
    leaving: function (reason) { S.reason = reason; }
  };
})();
