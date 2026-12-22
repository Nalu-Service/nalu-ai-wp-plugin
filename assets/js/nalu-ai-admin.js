/**
 * The Noevora screen:
 * - "Add another agent" appends an empty row to the More agents table.
 * - "Test connection" and "Check for updates" run in place through admin-ajax.php and show the
 *   result under the button.
 * - Copy buttons, and a note beside Save when there are unsaved changes.
 * Without this script the rest still works: saving adds a fresh empty row, and the action forms post
 * to admin-post.php and reload the page with the result.
 */
(function () {
    'use strict';

    var button = document.querySelector('[data-nalu-ai-add-agent]');
    var rows = document.querySelector('[data-nalu-ai-agent-rows]');
    var template = document.querySelector('[data-nalu-ai-agent-row-template]');

    if (!button || !rows || !template) {
        return;
    }

    var nextIndex = parseInt(rows.getAttribute('data-next-index'), 10) || rows.children.length;

    button.hidden = false;
    button.addEventListener('click', function () {
        var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
        nextIndex += 1;

        var holder = document.createElement('tbody');
        holder.innerHTML = html.trim();

        var row = holder.querySelector('tr');

        if (!row) {
            return;
        }

        rows.appendChild(row);

        var firstInput = row.querySelector('input');

        if (firstInput) {
            firstInput.focus();
        }
    });
})();

(function () {
    'use strict';

    if (!window.fetch || !window.FormData) {
        return;
    }

    document.querySelectorAll('[data-nalu-ai-action]').forEach(function (form) {
        var output = form.querySelector('[data-nalu-ai-action-result]');
        var button = form.querySelector('[type="submit"]');
        var spinner = form.querySelector('.spinner');

        function showResult(result) {
            var notice = document.createElement('div');
            notice.className = 'notice inline notice-' + (result.ok ? 'success' : 'error');

            var message = document.createElement('p');
            message.textContent = result.message;
            notice.appendChild(message);

            if (result.link) {
                var link = document.createElement('a');
                link.href = result.link.url;
                link.textContent = result.link.label;
                message.append(' ', link);
            }

            if (result.details) {
                var details = document.createElement('p');
                var code = document.createElement('code');
                code.className = 'nalu-ai-action-details';
                code.textContent = result.details;
                details.appendChild(code);
                notice.appendChild(details);
            }

            output.replaceChildren(notice);
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            if (button.disabled) {
                return;
            }

            button.disabled = true;
            spinner.classList.add('is-active');
            output.replaceChildren();

            fetch(form.getAttribute('data-ajax-url'), {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (result) {
                    if (!result || typeof result.message !== 'string') {
                        throw new Error('Unexpected response');
                    }

                    showResult(result);
                })
                .catch(function () {
                    // A non-JSON reply, e.g. an expired nonce ("-1") or a network error.
                    showResult({ ok: false, message: form.getAttribute('data-error-message') });
                })
                .finally(function () {
                    button.disabled = false;
                    spinner.classList.remove('is-active');
                });
        });
    });
})();

(function () {
    'use strict';

    // The clipboard is only available on https (and localhost); elsewhere the buttons stay hidden.
    if (navigator.clipboard) {
        document.querySelectorAll('[data-nalu-ai-copy]').forEach(function (button) {
            var label = button.textContent;

            button.hidden = false;
            button.addEventListener('click', function () {
                navigator.clipboard.writeText(button.getAttribute('data-nalu-ai-copy')).then(function () {
                    button.textContent = button.getAttribute('data-copied-label');
                    setTimeout(function () {
                        button.textContent = label;
                    }, 2000);
                }, function () {});
            });
        });
    }

    var settings = document.querySelector('[data-nalu-ai-settings]');
    var unsaved = document.querySelector('[data-nalu-ai-unsaved]');

    if (settings && unsaved) {
        settings.addEventListener('input', function () {
            unsaved.textContent = unsaved.getAttribute('data-nalu-ai-unsaved');
        });
    }
})();
