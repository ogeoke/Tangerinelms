/* Registers the service worker and adds the "this device" row to the bell panel: notifications on/off, install. */
(function () {
  var config = document.querySelector('script[data-webapp]').dataset;
  if (!('serviceWorker' in navigator)) return; // also the case on plain http

  var OWNER = 'webapp-user'; // who turned notifications on in this browser
  var canPush = 'PushManager' in window && 'Notification' in window;
  var isIos = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var installPrompt = null;
  var registration = null;
  var subscription = null;
  var ui = null;

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    installPrompt = event;
    draw();
  });
  window.addEventListener('appinstalled', function () { installPrompt = null; draw(); });

  navigator.serviceWorker.register(config.base + 'sw.js').then(function () {
    return navigator.serviceWorker.ready;
  }).then(function (ready) {
    registration = ready;
    return canPush ? ready.pushManager.getSubscription() : null;
  }).then(function (current) {
    if (!current) return;
    if (localStorage.getItem(OWNER) !== config.user) return current.unsubscribe(); // somebody else's: never hand it over
    subscription = current;
    // once per sign-in: signing out made the server forget this browser
    if (sessionStorage.getItem(OWNER) === config.signature) return;
    return save(current);
  }).catch(function (error) {
    console.warn('Web app:', error);
  }).then(draw);

  function post(task, data) {
    return fetch('index.php?r=lms/webapp/' + task, {
      method: 'POST', credentials: 'same-origin', headers: { 'X-Signature': config.signature }, body: new URLSearchParams(data)
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (answer) { // signed out: the answer is a page
        if (!answer.ok) throw new Error(answer.error || 'Please reload the page and try again.');
      });
    });
  }

  function save(current) {
    var keys = current.toJSON().keys;
    return post('subscribe', { endpoint: current.endpoint, p256dh: keys.p256dh, auth: keys.auth }).then(function () {
      localStorage.setItem(OWNER, config.user);
      sessionStorage.setItem(OWNER, config.signature);
    });
  }

  function turnOn() {
    return Notification.requestPermission().then(function (permission) {
      if (permission !== 'granted') throw new Error('Notifications are blocked. Allow them for this site in your browser settings.');
      var key = atob(config.key.replace(/-/g, '+').replace(/_/g, '/'));
      return registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: Uint8Array.from(key, function (c) { return c.charCodeAt(0); })
      });
    }).then(function (created) {
      return save(created).then(function () { subscription = created; }, function (error) {
        return created.unsubscribe().then(function () { throw error; });
      });
    });
  }

  function turnOff() {
    var old = subscription;
    return post('unsubscribe', { endpoint: old.endpoint }).then(function () { return old.unsubscribe(); }).then(function () {
      subscription = null;
      localStorage.removeItem(OWNER);
    });
  }

  function button(label, action) {
    var element = document.createElement('button');
    element.type = 'button';
    element.className = 'btn btn-sm btn-outline-primary';
    element.textContent = label;
    element.addEventListener('click', function () {
      element.disabled = true;
      Promise.resolve().then(action).then(function () { draw(); }, function (error) { draw(error.message || 'Something went wrong. Please try again.'); });
    });
    return element;
  }

  function draw(error) {
    var panel = document.querySelector('#gnModal .gn-panel');
    if (!panel) return;
    if (!ui) {
      ui = document.createElement('div');
      ui.className = 'd-flex flex-wrap align-items-center gap-2 pt-3 mt-3 border-top';
      panel.appendChild(ui);
    }
    var text = document.createElement('span');
    text.className = 'me-auto';
    text.setAttribute('role', 'status');
    ui.replaceChildren(text);

    if (canPush && registration) {
      text.textContent = subscription ? 'Notifications are on for this device' : 'Get notifications on this device';
      ui.appendChild(subscription ? button('Turn off', turnOff) : button('Turn on', turnOn));
    } else if (isIos && !installed) { // iPhone and iPad allow notifications only in an installed app
      text.textContent = 'To get notifications here, tap Share, then Add to Home Screen, and open the app from there.';
    }
    if (installPrompt) {
      ui.appendChild(button('Install app', function () {
        var prompt = installPrompt;
        installPrompt = null;
        return prompt.prompt();
      }));
    }
    if (error) text.textContent = error;
    ui.hidden = !text.textContent && !installPrompt;
    ui.classList.toggle('d-flex', !ui.hidden);
  }
})();
