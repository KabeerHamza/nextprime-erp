(function () {
    const contentSelector = '#main-content';
    const spinner = `
        <div class="ajax-loading-overlay" data-ajax-loader role="status" aria-label="Loading page">
            <div class="dual-spinner dual-spinner-medium" aria-hidden="true">
                <span class="dual-spinner-border"></span>
                <span class="dual-spinner-grow"></span>
            </div>
            <span class="sr-only">Loading...</span>
        </div>`;

    function content() {
        return document.querySelector(contentSelector);
    }

    function showContentLoader(target) {
        target.querySelector('[data-ajax-loader]')?.remove();
        target.classList.add('is-ajax-loading');
        target.insertAdjacentHTML('beforeend', spinner);
    }

    function hideContentLoader(target) {
        target.classList.remove('is-ajax-loading');
        target.querySelector('[data-ajax-loader]')?.remove();
    }

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function syncCsrf(token) {
        if (!token) return;

        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
        document.querySelectorAll('input[name="csrf_token"]').forEach((field) => {
            field.value = token;
        });
    }

    function fallbackToast(icon, message) {
        let container = document.getElementById('app-toast-container');

        if (!container) {
            container = document.createElement('div');
            container.id = 'app-toast-container';
            container.className = 'app-toast-container';
            container.setAttribute('aria-live', 'polite');
            document.body.appendChild(container);
        }

        const item = document.createElement('div');
        const safeIcon = ['success', 'error', 'warning', 'info'].includes(icon) ? icon : 'info';
        const symbols = {
            success: 'OK',
            error: '!',
            warning: '!',
            info: 'i'
        };

        item.className = `app-toast app-toast-${safeIcon}`;
        item.setAttribute('role', safeIcon === 'error' ? 'alert' : 'status');
        item.innerHTML = `
            <span class="app-toast-icon" aria-hidden="true">${symbols[safeIcon]}</span>
            <span class="app-toast-message"></span>
            <button class="app-toast-close" type="button" aria-label="Dismiss notification">&times;</button>
        `;
        item.querySelector('.app-toast-message').textContent = message;
        item.querySelector('.app-toast-close').addEventListener('click', () => item.remove());
        container.appendChild(item);

        requestAnimationFrame(() => item.classList.add('is-visible'));
        window.setTimeout(() => {
            item.classList.remove('is-visible');
            window.setTimeout(() => item.remove(), 180);
        }, 3200);
    }

    function showAlert(icon, title, message, options = {}) {
        if (!title && !message) return;

        if (window.Swal && typeof window.Swal.fire === 'function') {
            try {
                window.Swal.fire({
                    title,
                    text: message,
                    icon,
                    draggable: true,
                    timer: options.timer || undefined,
                    showConfirmButton: options.showConfirmButton ?? true,
                    confirmButtonText: 'OK',
                    customClass: {
                        container: 'sales-erp-swal-container'
                    }
                });
            } catch (error) {
                fallbackToast(icon, message || title);
            }
            return;
        }

        fallbackToast(icon, message || title);
    }

    function runScripts(scope) {
        scope.querySelectorAll('script').forEach((script) => {
            const fresh = document.createElement('script');
            Array.from(script.attributes).forEach((attr) => fresh.setAttribute(attr.name, attr.value));
            fresh.text = script.textContent || '';
            script.replaceWith(fresh);
        });
    }

    function highlight(page) {
        document.querySelectorAll('[data-load-page]').forEach((link) => {
            link.classList.toggle('menu-dropdown-item-active', link.dataset.loadPage === page);
            link.classList.toggle('menu-dropdown-item-inactive', link.dataset.loadPage !== page);
        });
    }

    window.loadPage = function loadPage(page) {
        const target = content();

        if (!target) return;

        const nextPage = page || '__home';
        showContentLoader(target);

        fetch('landingPage.php?ajax=1&landing_page=' + encodeURIComponent(nextPage), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(async (response) => {
                if (response.redirected) {
                    window.location.href = response.url;
                    return null;
                }

                const contentType = response.headers.get('content-type') || '';

                if (contentType.includes('application/json')) {
                    return response.json();
                }

                const text = await response.text();

                if (text.trim().startsWith('{')) {
                    try {
                        return JSON.parse(text);
                    } catch (error) {
                    }
                }

                const html = extractHtmlFragment(text);

                return {
                    status: html ? 'success' : 'error',
                    page: nextPage,
                    html: html || buildErrorHtml(text),
                    message: text.includes('session') || text.includes('Session') ? 'Your session has expired. Please sign in again.' : 'Unable to load the selected page.'
                };
            })
            .then((payload) => {
                if (!payload) return;

                syncCsrf(payload.csrf);
                hideContentLoader(target);
                target.innerHTML = payload.html || '';
                runScripts(target);
                highlight(payload.page || nextPage);

                if (payload.status !== 'success') {
                    showAlert('error', 'Error', payload.message || 'Unable to load page.');
                }
            })
            .catch((error) => {
                hideContentLoader(target);
                target.innerHTML = `
                    <div class="p-4 md:p-6">
                        <div class="rounded-xl border border-error-200 bg-error-50 p-4 text-error-700">
                            Request failed: ${error.message}
                        </div>
                    </div>`;
                showAlert('error', 'Server Error', error.message || 'Could not connect to the server. Please try again later.');
            });
    };

    window.gotox = window.loadPage;

    function extractHtmlFragment(html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();

        const fullContent = template.content.querySelector('#main-content');
        if (fullContent) {
            return fullContent.innerHTML;
        }

        const legacyContent = template.content.querySelector('.cont');
        if (legacyContent) {
            return legacyContent.innerHTML;
        }

        const main = template.content.querySelector('main');
        if (main) {
            return main.innerHTML;
        }

        const contentWrapper = template.content.querySelector('.content-wrapper');
        if (contentWrapper) {
            return contentWrapper.innerHTML;
        }

        const adminWrap = template.content.querySelector('.admin-page-wrap');
        if (adminWrap) {
            return adminWrap.outerHTML;
        }

        const body = template.content.querySelector('body');
        if (body && !/session has expired|sign in again/i.test(body.textContent || '')) {
            return body.innerHTML;
        }

        if (!/<[a-z][\s\S]*>/i.test(html) && html.trim() !== '') {
            return '<div class="p-4 md:p-6"><div class="rounded-xl border border-error-200 bg-error-50 p-4 text-error-700">' + escapeHtml(html.trim()) + '</div></div>';
        }

        return '';
    }

    function buildErrorHtml(text) {
        const message = /session has expired|sign in again/i.test(text || '')
            ? 'Your session has expired. Please sign in again.'
            : 'Unable to load the selected page. The route may be missing or the server returned an empty response.';

        return '<div class="p-4 md:p-6"><div class="rounded-xl border border-error-200 bg-error-50 p-4 text-error-700">' + escapeHtml(message) + '</div></div>';
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    window.submitFeatureForm = function submitFeatureForm(formOrId, options = {}) {
        const form = typeof formOrId === 'string'
            ? document.getElementById(formOrId)
            : formOrId;

        if (!(form instanceof HTMLFormElement)) {
            showAlert('error', 'Error', 'The requested form could not be found.');
            return Promise.resolve(null);
        }

        const data = new FormData(form);
        const submit = form.querySelector('[type="submit"]');
        const original = submit ? submit.innerHTML : '';

        data.set('ajax', '1');
        data.set('csrf_token', csrfToken());

        if (options.task) {
            data.set('task', options.task);
        }

        if (submit) {
            submit.disabled = true;
            submit.innerHTML = options.loadingText || 'Saving...';
        }

        return fetch(options.url || form.getAttribute('action') || 'landingPage.php', {
            method: 'POST',
            body: data,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(async (response) => {
                const contentType = response.headers.get('content-type') || '';

                if (contentType.includes('application/json')) {
                    return response.json();
                }

                const text = await response.text();
                const redirectedToSession = response.redirected && /sessionExpired\.php/i.test(response.url || '');
                const looksLikeSessionPage = /session has expired|sign in again|sessionExpired\.php/i.test(text || '');

                if (redirectedToSession || looksLikeSessionPage) {
                    return {
                        status: 'error',
                        message: 'Your session has expired. Please sign in again.',
                        redirect: response.url || 'sessionExpired.php'
                    };
                }

                return {
                    status: 'error',
                    message: 'The server returned HTML instead of JSON.'
                };
            })
            .then((payload) => {
                syncCsrf(payload.csrf);

                if (payload.status !== 'success') {
                    showAlert('error', options.errorTitle || 'Error', payload.message || 'Unable to save.');
                    return payload;
                }

                showAlert(
                    'success',
                    options.successTitle || 'Success!',
                    payload.message || 'Saved successfully.',
                    {
                        timer: options.successTimer ?? 5000,
                        showConfirmButton: options.showSuccessButton ?? false
                    }
                );

                if (options.reset === true) {
                    form.reset();
                }

                if (typeof options.onSuccess === 'function') {
                    options.onSuccess(payload, form);
                }

                if (payload.refresh && payload.page) {
                    window.loadPage(payload.page);
                    return payload;
                }

                if (payload.html && content()) {
                    content().innerHTML = payload.html;
                    runScripts(content());
                }

                return payload;
            })
            .catch((error) => {
                showAlert(
                    'error',
                    options.serverErrorTitle || 'Server Error',
                    error.message || 'Could not connect to the server. Please try again later.'
                );

                return null;
            })
            .finally(() => {
                if (submit) {
                    submit.disabled = false;
                    submit.innerHTML = original;
                }
            });
    };

    window.submitAjaxForm = window.submitFeatureForm;

    document.addEventListener('click', function (event) {
        const link = event.target.closest('[data-load-page]');

        if (!link) return;

        event.preventDefault();
        window.loadPage(link.dataset.loadPage);
    });

    document.addEventListener('submit', function (event) {
        const form = event.target;

        if (event.defaultPrevented) {
            return;
        }

        if (!(form instanceof HTMLFormElement) || form.dataset.noAjax === 'true' || !form.closest(contentSelector)) {
            return;
        }

        event.preventDefault();
        window.submitFeatureForm(form);
    });
})();
