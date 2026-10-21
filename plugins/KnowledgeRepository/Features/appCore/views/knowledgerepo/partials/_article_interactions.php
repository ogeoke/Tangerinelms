<div class="modal fade kr-video-modal" id="krVideoModal" tabindex="-1" role="dialog" aria-labelledby="krVideoModalTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="krVideoModalTitle">Video</h5>
                <button type="button" class="kr-video-modal-close" data-dismiss="modal" data-bs-dismiss="modal"
                        aria-label="Close" title="Close">
                    <i data-lucide="x" aria-hidden="true"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="kr-video-modal-frame kr-video-modal-external" hidden>
                    <iframe src=""
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen title="Video player"></iframe>
                </div>
                <video class="kr-video-modal-upload" controls preload="metadata" hidden>
                    <source src="" type=""/>
                </video>
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        var modalElement = document.getElementById('krVideoModal'), videoTrigger = null, modalInstance = null;
        if (modalElement && modalElement.parentNode !== document.body) {
            document.body.appendChild(modalElement);
        }

        function resetVideoModal() {
            if (!modalElement) {
                return;
            }
            var iframe = modalElement.querySelector('iframe'), video = modalElement.querySelector('video'),
                source = video.querySelector('source');
            iframe.src = '';
            video.pause();
            source.src = '';
            source.type = '';
            video.removeAttribute('src');
            video.load();
            modalElement.querySelector('.kr-video-modal-external').hidden = true;
            video.hidden = true;
        }

        function openVideoModal(trigger) {
            resetVideoModal();
            videoTrigger = trigger;
            modalElement.querySelector('.modal-title').textContent = trigger.getAttribute('data-video-title') || 'Video';
            if (trigger.getAttribute('data-video-source') === 'upload') {
                var video = modalElement.querySelector('video'), source = video.querySelector('source');
                source.src = trigger.getAttribute('data-video-url');
                source.type = trigger.getAttribute('data-video-mime') || '';
                video.hidden = false;
                video.load();
            } else {
                var frame = modalElement.querySelector('.kr-video-modal-external');
                frame.querySelector('iframe').src = trigger.getAttribute('data-video-url');
                frame.hidden = false;
            }
            if (window.bootstrap && window.bootstrap.Modal) {
                if (!modalInstance) {
                    if (typeof window.bootstrap.Modal.getOrCreateInstance === 'function') {
                        modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalElement);
                    } else if (typeof window.bootstrap.Modal.getInstance === 'function') {
                        modalInstance = window.bootstrap.Modal.getInstance(modalElement) || new window.bootstrap.Modal(modalElement);
                    } else {
                        modalInstance = new window.bootstrap.Modal(modalElement);
                    }
                }
                modalInstance.show();
            } else if (window.jQuery && window.jQuery.fn.modal) {
                window.jQuery(modalElement).modal('show');
            }
        }

        document.addEventListener('click', function (event) {
            var toggle = event.target.closest('.kr-preview-faq-toggle');
            if (toggle) {
                var item = toggle.closest('.kr-preview-faq-item'),
                    answer = item.querySelector('.kr-preview-faq-answer'),
                    open = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                answer.hidden = !open;
                item.classList.toggle('is-open', open);
                toggle.querySelector('[data-lucide]').setAttribute('data-lucide', open ? 'chevron-up' : 'chevron-down');
                lucide.createIcons({root: toggle});
                return;
            }
            var watch = event.target.closest('.js-kr-watch-video');
            if (watch && modalElement) {
                openVideoModal(watch);
            }
        });
        if (modalElement) {
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons({root: modalElement});
            }
            var onHidden = function () {
                resetVideoModal();
                if (videoTrigger) {
                    videoTrigger.focus();
                    videoTrigger = null;
                }
            };
            // stop playback as soon as the modal starts closing (close icon, Escape or backdrop), not after the fade
            var onHide = function () { resetVideoModal(); };
            modalElement.addEventListener('hide.bs.modal', onHide);
            modalElement.addEventListener('hidden.bs.modal', onHidden);
            if (window.jQuery) {
                // Bootstrap 4 triggers these through jQuery only
                window.jQuery(modalElement).on('hide.bs.modal', onHide).on('hidden.bs.modal', onHidden);
            }
        }
    }());
</script>
