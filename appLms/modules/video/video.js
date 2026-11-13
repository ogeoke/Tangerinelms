/*
 * Video learning object player: until it is completed the learner may not seek past the furthest point watched, and
 * the object is completed (through organization&op=mark_item_as_completed) by the author's rule (data-mode): once the
 * video plays to its end ("end"), or once the watched part reaches data-percent of it ("percent"). "open" is
 * completed by the server when the video is opened.
 */
function ogVideoInit() {
    const box = document.getElementById('og-video');
    const el = document.getElementById('og-video-player');
    if (!box || !el) {
        return;
    }
    const status = document.getElementById('og-video-status');
    const mode = box.dataset.mode || 'end';
    const percent = Math.min(100, Math.max(1, parseInt(box.dataset.percent, 10) || 90));
    let done = box.dataset.completed === '1';
    let watched = 0; // furthest second reached by playing, not by seeking
    let duration = 0;

    function setStatus(html) {
        status.innerHTML = html;
        if (window.lucide && window.lucide.createIcons) {
            window.lucide.createIcons();
        }
    }

    // called with the current time while playing; returns the time to jump back to when the learner skipped ahead
    function progress(t) {
        if (done || t <= watched + 2) {
            watched = Math.max(watched, t);
            if (!done && mode === 'percent' && duration && watched >= duration * percent / 100) {
                complete();
            }
            return null;
        }
        return watched;
    }

    function ended() {
        if (done || mode === 'open') {
            return;
        }
        if (duration && watched < duration - 3) {
            return; // reached the end by skipping, which the seek guard missed
        }
        complete();
    }

    function complete() {
        done = true;
        if (!box.dataset.completeUrl) {
            setStatus('<i data-lucide="circle-check" aria-hidden="true"></i> Finished');
            return;
        }
        setStatus('Saving your progress…');
        // the completion is saved before the redirect to the course materials, which is not worth rendering
        fetch(box.dataset.completeUrl, {credentials: 'same-origin', redirect: 'manual'})
            .then(function (res) {
                if (!res.ok && res.type !== 'opaqueredirect') {
                    throw new Error(res.status);
                }
                setStatus('<i data-lucide="circle-check" aria-hidden="true"></i> Completed');
            })
            .catch(function () {
                done = false;
                setStatus('Your progress could not be saved. Please check your connection and keep watching.');
            });
    }

    function loadScript(src, onload) {
        const s = document.createElement('script');
        s.src = src;
        s.onload = onload || null;
        document.head.appendChild(s);
    }

    if (el.tagName === 'VIDEO') {
        el.addEventListener('loadedmetadata', function () { duration = el.duration || 0; });
        el.addEventListener('timeupdate', function () {
            if (!el.seeking) {
                progress(el.currentTime);
            }
        });
        el.addEventListener('seeking', function () {
            if (!done && el.currentTime > watched + 2) {
                el.currentTime = watched;
            }
        });
        el.addEventListener('ended', ended);
    } else if (el.dataset.youtube) {
        let player;
        window.onYouTubeIframeAPIReady = function () {
            player = new YT.Player(el, {
                videoId: el.dataset.youtube,
                playerVars: {rel: 0, playsinline: 1},
                events: {
                    onReady: function () {
                        setInterval(function () {
                            duration = player.getDuration() || duration;
                            const back = progress(player.getCurrentTime() || 0);
                            if (back !== null) {
                                player.seekTo(back, true);
                            }
                        }, 500);
                    },
                    onStateChange: function (e) {
                        if (e.data === YT.PlayerState.ENDED) {
                            ended();
                        }
                    },
                },
            });
        };
        loadScript('https://www.youtube.com/iframe_api');
    } else if (el.dataset.vimeo) {
        loadScript('https://player.vimeo.com/api/player.js', function () {
            const player = new Vimeo.Player(el);
            player.on('timeupdate', function (d) {
                duration = d.duration || duration;
                progress(d.seconds);
            });
            player.on('seeked', function (d) {
                if (!done && d.seconds > watched + 2) {
                    player.setCurrentTime(watched);
                }
            });
            player.on('ended', ended);
        });
    }
}
// the script is loaded in the page head, before the player markup
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ogVideoInit);
} else {
    ogVideoInit();
}
