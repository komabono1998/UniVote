// Small helpers that make every "go to" link and button lead somewhere you can see:
// - a link to a part of the page scrolls to it, opens any folded section around it,
//   highlights it for a moment and puts the cursor in the first field to fill in;
// - a form marked data-reload-after (a file download) refreshes the page afterwards,
//   so the counts and the next step are up to date;
// - a button with data-copy copies a field, such as the public voting link.
(function () {
    'use strict';

    var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function reveal(hash) {
        if (!hash || hash.length < 2) {
            return;
        }
        var target;
        try {
            target = document.querySelector(decodeURIComponent(hash));
        } catch (e) {
            return; // not a valid selector
        }
        if (!target) {
            return;
        }

        for (var el = target; el; el = el.parentElement) {
            if (el.tagName === 'DETAILS') {
                el.open = true;
            }
        }

        var box = target.closest('.card, .setup-step, .next-bar') || target;
        target.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' });
        box.classList.remove('flash-target');
        void box.offsetWidth; // restart the highlight when the same link is used twice
        box.classList.add('flash-target');

        var field = target.dataset.focus ? document.querySelector(target.dataset.focus) : null;
        if (!field && /^(INPUT|TEXTAREA|SELECT|BUTTON)$/.test(target.tagName)) {
            field = target;
        }
        if (!field) {
            field = box.querySelector('details[open] input:not([type=hidden]):not([type=file]), details[open] textarea');
        }
        if (field) {
            setTimeout(function () {
                field.focus({ preventScroll: true });
            }, calm ? 0 : 400);
        }
    }

    reveal(window.location.hash);
    window.addEventListener('hashchange', function () {
        reveal(window.location.hash);
    });

    // Clicking a link to the part of the page you are already at changes nothing in the address,
    // so the browser does nothing; show it again instead.
    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[href*="#"]');
        if (!link) {
            return;
        }
        var url = new URL(link.href, window.location.href);
        if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash === window.location.hash) {
            event.preventDefault();
            reveal(url.hash);
        }
    });

    // "Copy link" buttons copy the text of the field they point to.
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var field = document.querySelector(button.dataset.copy);
            if (!field) {
                return;
            }
            var done = function () {
                var label = button.textContent;
                button.textContent = 'Copied ✓';
                setTimeout(function () { button.textContent = label; }, 2000);
            };
            field.select();
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand('copy'); done(); });
            } else {
                document.execCommand('copy'); // older browsers, and pages on plain http such as a local test copy
                done();
            }
        });
    });

    document.querySelectorAll('form[data-reload-after]').forEach(function (form) {
        form.addEventListener('submit', function () {
            setTimeout(function () {
                window.location.reload();
            }, parseInt(form.dataset.reloadAfter, 10) || 2500);
        });
    });
}());
