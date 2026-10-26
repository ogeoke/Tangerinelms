// Moved out of base.js. Loaded by base.html.twig only when TOUR_DRIVER=enjoyhint (see tours.js).
// Patches the EnjoyHint library: dark overlay, hiding steps whose target is not visible, button alignment.

// ===== EnjoyHint Enhancements (Dark Theme Overlay, Element Visibility Filtering, Active Element Focus) =====
(function () {
    // EnjoyHint places the button row 100px left of the hint and can pull it toward the target.
    // Centre the row under the hint and keep it inside the viewport once a step is rendered.
    function alignTourButtons() {
        var $ = window.jQuery;
        var label = document.getElementById('enjoyhint_label');
        // The library renders its own "Skip" label on every step and ignores a per-step skipButton.
        $('.enjoyhint_skip_btn').text('Skip tour');
        var $btns = $('.enjoyhint_prev_btn, .enjoyhint_next_btn, .enjoyhint_skip_btn').not('.enjoyhint_hide').filter(':visible');
        if (!label || !$btns.length) return;

        var rowLeft = Infinity;
        var rowRight = -Infinity;
        $btns.each(function () {
            var r = this.getBoundingClientRect();
            rowLeft = Math.min(rowLeft, r.left);
            rowRight = Math.max(rowRight, r.right);
        });
        var rowWidth = rowRight - rowLeft;
        var labelRect = label.getBoundingClientRect();
        var target = labelRect.left + (labelRect.width - rowWidth) / 2;
        target = Math.max(10, Math.min(window.innerWidth - rowWidth - 10, target));

        var shift = target - rowLeft;
        $btns.each(function () {
            var $b = $(this);
            $b.css('left', (parseFloat($b.css('left')) || 0) + shift + 'px');
        });
    }

    // Wrap the jQuery plugin once so every step's render is followed by an alignment pass.
    function hookTourPlacement() {
        var $ = window.jQuery;
        if (!$ || !$.fn.enjoyhint || $.fn.enjoyhint.alignsButtons) return;
        var plugin = $.fn.enjoyhint;
        $.fn.enjoyhint = function (method) {
            var result = plugin.apply(this, arguments);
            if (method === 'render_label_with_shape') {
                // The hint is swapped into the DOM after animation_time / 2; align once it is there.
                var obj = this[0] && this[0].enjoyhint_obj;
                var swapDelay = obj && obj.options ? obj.options.animation_time / 2 : 0;
                setTimeout(alignTourButtons, swapDelay + 10);
            }
            return result;
        };
        $.fn.enjoyhint.alignsButtons = true;
    }

    function patchEnjoyHint(EnjoyHintCtor) {
        if (!EnjoyHintCtor || EnjoyHintCtor.__enhanced) return EnjoyHintCtor;

        function EnhancedEnjoyHint(configs) {
            var opts = configs || {};
            if (!opts.backgroundColor) {
                var isDark = document.body.classList.contains('dark-skin') ||
                             document.body.classList.contains('dark') ||
                             document.documentElement.classList.contains('dark') ||
                             (document.documentElement.getAttribute('data-theme') === 'dark');
                opts.backgroundColor = isDark ? 'rgba(0, 0, 0, 0.82)' : 'rgba(0, 0, 0, 0.6)';
            }

            var origOnEnd = opts.onEnd;
            var origOnSkip = opts.onSkip;

            opts.onEnd = function () {
                if (window.jQuery) {
                    window.jQuery('.enjoyhint-active-element').removeClass('enjoyhint-active-element');
                }
                if (typeof origOnEnd === 'function') origOnEnd.apply(this, arguments);
            };

            opts.onSkip = function () {
                if (window.jQuery) {
                    window.jQuery('.enjoyhint-active-element').removeClass('enjoyhint-active-element');
                }
                if (typeof origOnSkip === 'function') origOnSkip.apply(this, arguments);
            };

            hookTourPlacement();
            var instance = new EnjoyHintCtor(opts);

            function getStepSelector(step) {
                if (!step) return null;
                if (step.selector) return step.selector;
                for (var prop in step) {
                    if (step.hasOwnProperty(prop) && prop.split(' ')[1]) {
                        return prop.split(' ')[1];
                    }
                }
                return null;
            }

            function isNodeVisible(node) {
                if (!node) return false;
                var rect = node.getBoundingClientRect ? node.getBoundingClientRect() : null;
                var hasDimensions = (node.offsetWidth > 0 && node.offsetHeight > 0) || (rect && rect.width > 0 && rect.height > 0);
                var style = window.getComputedStyle(node);
                var isCssVisible = style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
                var parentHidden = Boolean(node.closest && node.closest('.d-none, [hidden]'));
                return hasDimensions && isCssVisible && !parentHidden;
            }

            function unclusterTourButtons() {
                if (!window.jQuery) return;
                var $ = window.jQuery;
                var btns = [];
                var $prev = $('.enjoyhint_prev_btn');
                var $next = $('.enjoyhint_next_btn');
                var $skip = $('.enjoyhint_skip_btn');

                if ($prev.length && $prev.is(':visible') && !$prev.hasClass('enjoyhint_hide')) btns.push($prev);
                if ($next.length && !$next.hasClass('enjoyhint_hide') && ($next.is(':visible') || $next.css('visibility') !== 'hidden')) btns.push($next);
                if ($skip.length && !$skip.hasClass('enjoyhint_hide') && ($skip.is(':visible') || $skip.css('visibility') !== 'hidden')) btns.push($skip);

                if (btns.length < 2) return;
                var gap = 12;
                for (var i = 1; i < btns.length; i++) {
                    var prevEl = btns[i - 1];
                    var currEl = btns[i];
                    var prevLeft = parseFloat(prevEl.css('left')) || 0;
                    var prevW = Math.max(prevEl.outerWidth() || 0, 80);
                    var currLeft = parseFloat(currEl.css('left')) || 0;
                    if (currLeft < prevLeft + prevW + gap) {
                        currEl.css('left', (prevLeft + prevW + gap) + 'px');
                    }
                }
            }

            window.addEventListener('resize', unclusterTourButtons);

            var origSet = instance.set;
            if (typeof origSet === 'function') {
                instance.set = function (steps) {
                    if (Array.isArray(steps)) {
                        steps = steps.filter(function (step) {
                            var sel = getStepSelector(step);
                            if (!sel) return true;
                            if (typeof step.onBeforeStart === 'function') return true;
                            var el = document.querySelector(sel);
                            return el && isNodeVisible(el);
                        });

                        steps.forEach(function (step) {
                            var sel = getStepSelector(step);
                            var origBefore = step.onBeforeStart;

                            step.onBeforeStart = function () {
                                if (typeof origBefore === 'function') {
                                    origBefore.apply(this, arguments);
                                }
                                setTimeout(function () {
                                    if (!sel) return;
                                    var el = document.querySelector(sel);
                                    if (!el || !isNodeVisible(el)) {
                                        if (typeof instance.trigger === 'function') {
                                            instance.trigger('next');
                                        }
                                    } else if (window.jQuery) {
                                        window.jQuery('.enjoyhint-active-element').removeClass('enjoyhint-active-element');
                                        window.jQuery(el).addClass('enjoyhint-active-element');
                                    }
                                }, 120);

                                [50, 150, 300, 500].forEach(function (d) {
                                    setTimeout(unclusterTourButtons, d);
                                });
                            };
                        });
                    }
                    return origSet.call(this, steps);
                };
            }

            return instance;
        }

        EnhancedEnjoyHint.prototype = EnjoyHintCtor.prototype;
        EnhancedEnjoyHint.__enhanced = true;
        return EnhancedEnjoyHint;
    }

    var _eh = window.EnjoyHint;
    if (_eh) {
        window.EnjoyHint = patchEnjoyHint(_eh);
    } else {
        Object.defineProperty(window, 'EnjoyHint', {
            configurable: true,
            enumerable: true,
            get: function () {
                return _eh;
            },
            set: function (val) {
                _eh = patchEnjoyHint(val);
            }
        });
    }
})();
