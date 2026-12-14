// Refreshes the live results every 10 seconds without reloading the page.
// When the election is closed, loads the final results instead.
(function () {
    'use strict';
    var box = document.getElementById('live-results');
    var note = document.getElementById('live-updated');
    if (!box || !window.fetch) {
        return;
    }

    function refresh() {
        if (document.hidden) {
            return; // no need to poll a tab nobody is looking at
        }
        fetch(box.dataset.source, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
            .then(function (response) {
                if (response.redirected || !response.ok) {
                    throw new Error('status ' + response.status); // signed out, or the page is gone
                }
                return response.text();
            })
            .then(function (html) {
                if (html.indexOf('data-closed="1"') !== -1) {
                    window.location.href = box.dataset.final;
                    return;
                }
                box.innerHTML = html;
                note.textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            })
            .catch(function () {
                note.textContent = 'Could not update. Retrying…';
            });
    }

    setInterval(refresh, 10000);
    document.addEventListener('visibilitychange', refresh);
}());
