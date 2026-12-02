/* Menuchi Dashboard Engine API client — same-origin JSON only. */
(function (global) {
    'use strict';

    var pendingGets = new Map();

    function ApiError(message, status, payload) {
        this.name = 'ApiError';
        this.message = message;
        this.status = status;
        this.payload = payload;
    }
    ApiError.prototype = Object.create(Error.prototype);
    ApiError.prototype.constructor = ApiError;

    function request(path, options) {
        options = options || {};
        if (typeof path !== 'string' || path.charAt(0) !== '/' || path.indexOf('//') === 0) {
            return Promise.reject(new TypeError('API path must be an absolute same-origin path.'));
        }

        var method = String(options.method || 'GET').toUpperCase();
        var key = method + ':' + path;
        if (method === 'GET' && pendingGets.has(key)) {
            return pendingGets.get(key);
        }

        var headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');\n        var csrfMeta = document.querySelector('meta[name="csrf-token"]');\n        var csrfToken = options.csrfToken || (csrfMeta ? csrfMeta.getAttribute('content') : '');\n        if (method !== 'GET' && csrfToken) headers.set('X-CSRF-Token', csrfToken);
        var init = {
            method: method,
            headers: headers,
            credentials: 'same-origin',
            cache: 'no-store'
        };
        if (options.body !== undefined) {
            headers.set('Content-Type', 'application/json');
            init.body = JSON.stringify(options.body);
        }
        if (options.signal) init.signal = options.signal;

        var promise = fetch(path, init).then(function (response) {
            return response.text().then(function (raw) {
                var payload = null;
                if (raw) {
                    try { payload = JSON.parse(raw); }
                    catch (_) { throw new ApiError('پاسخ سرور معتبر نیست.', response.status, null); }
                }
                if (!response.ok) {
                    var messages = {
                        401: 'نشست شما پایان یافته است.',
                        403: 'اجازه دسترسی به این بخش را ندارید.',
                        419: 'درخواست منقضی شده است؛ صفحه را تازه‌سازی کنید.'
                    };
                    throw new ApiError(messages[response.status] || 'ارتباط با سرور ناموفق بود.', response.status, payload);
                }
                return payload;
            });
        }).finally(function () {
            if (method === 'GET') pendingGets.delete(key);
        });

        if (method === 'GET') pendingGets.set(key, promise);
        return promise;
    }

    global.MenuchiDashboardApi = Object.freeze({
        request: request,
        ApiError: ApiError
    });
}(window));
