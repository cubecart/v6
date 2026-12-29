/**
 * Atrium — newsletter signup box.
 *
 * HOUSE RULE: no ES6 template literals in this folder. See 00-boot.js.
 *
 * The captcha block is hidden until the email field is focused, and its widget
 * is not fetched until then, so an unused footer widget never loads third-party
 * captcha JS on every page view. Once revealed it stays revealed — re-hiding it
 * would tear down a widget the customer may already have solved.
 */

/* Deferred captcha widgets (#4798).
 *
 * A widget included with defer=true (templates/content.recaptcha.php) prints its
 * container and the function that renders it, but no provider <script>. The
 * container carries what is needed to fetch it later:
 *   data-cc-captcha-api       the provider's global: grecaptcha, hcaptcha or turnstile
 *   data-cc-captcha-callback  the name of the widget's own render function
 *   data-cc-captcha-src       the provider script, with onload=ccCaptchaOnload
 * ccCaptchaLoad(root) renders every such widget inside root. The provider script is
 * added to the page once, however many widgets wait for it, and not at all if a
 * form on the page has loaded it already.
 */
window.ccCaptchaLoad = function (root) {
    var nodes = (root || document).querySelectorAll('[data-cc-captcha-src]');
    Array.prototype.forEach.call(nodes, function (node) {
        if (node.getAttribute('data-cc-captcha-state')) return;
        node.setAttribute('data-cc-captcha-state', 'wanted');

        var render = function () {
            var fn = window[node.getAttribute('data-cc-captcha-callback')];
            if (typeof fn !== 'function') return;
            try {
                fn();
                node.setAttribute('data-cc-captcha-state', 'rendered');
            } catch (e) {
                if (window.console && console.warn) console.warn('Captcha render failed for #' + node.id, e);
            }
        };

        var api = window[node.getAttribute('data-cc-captcha-api')];
        if (api && typeof api.render === 'function') {
            render();
            return;
        }

        var queue = window.ccCaptchaQueue = window.ccCaptchaQueue || [];
        queue.push(render);
        if (window.ccCaptchaOnload) return;

        // Called by the provider once its script is ready to render
        window.ccCaptchaOnload = function () {
            var waiting = window.ccCaptchaQueue || [];
            window.ccCaptchaQueue = [];
            waiting.forEach(function (fn) { fn(); });
        };
        var script = document.createElement('script');
        script.src = node.getAttribute('data-cc-captcha-src');
        script.async = true;
        document.head.appendChild(script);
    });
};

document.addEventListener('alpine:init', function () {
    window.Alpine.data('ccNewsletter', function () {
        return {
            showCaptcha: false,

            // The first focus of the email field: show the captcha panel and fetch the widget
            reveal: function () {
                if (this.showCaptcha) return;
                this.showCaptcha = true;
                window.ccCaptchaLoad(this.$root);
            }
        };
    });

    /* Exit-intent modal (templates/modal.exit.php). Shown at most once a
       month per browser, and never on a touch device: the pointer leaving the
       viewport top is the only trigger, so there is nothing to fire there. */
    window.Alpine.data('ccExitModal', function () {
        return {
            open: false,

            init: function () {
                if (document.cookie.indexOf('newsletter_exit=') !== -1) return;

                var self = this;
                // Armed late: a pointer that swings off the window while the
                // page is still painting is not an exit.
                var armed = false;
                setTimeout(function () { armed = true; }, 3000);

                document.addEventListener('mouseout', function (event) {
                    if (!armed || self.open) return;
                    // Only a real exit past the top edge. relatedTarget is
                    // null when the pointer leaves the document entirely.
                    if (event.relatedTarget || event.clientY > 0) return;
                    self.show();
                });
            },

            show: function () {
                this.open = true;
                document.cookie = 'newsletter_exit=1;path=/;max-age=2592000;SameSite=Lax';
                // The captcha is only fetched now that the popup is on screen (#4798)
                window.ccCaptchaLoad(this.$root);
            },

            close: function () {
                this.open = false;
            }
        };
    });
});
