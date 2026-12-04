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
        headers.set('Accept', 'application/json');
        var csrfMeta = document.querySelector('meta[name="csrf-token"]');
        var csrfToken = options.csrfToken || (csrfMeta ? csrfMeta.getAttribute('content') : '');
        if (method !== 'GET' && csrfToken) headers.set('X-CSRF-Token', csrfToken);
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

/* Dashboard industry workflow controls. State options come from server-owned definitions. */
(function (global) {
    'use strict';

    var root = document.querySelector('.dashboard-engine[data-workflow-api]');
    if (!root || !global.MenuchiDashboardApi) return;

    var apiBase;
    try {
        apiBase = new URL(root.getAttribute('data-workflow-api'), global.location.href).pathname;
    } catch (_) {
        return;
    }
    var branchId = root.getAttribute('data-workflow-branch') || '0';
    var kitchenApiBase = null;
    if (root.getAttribute('data-kitchen-api')) {
        try {
            kitchenApiBase = new URL(root.getAttribute('data-kitchen-api'), global.location.href).pathname;
        } catch (_) {
            kitchenApiBase = null;
        }
    }
    var dialog = root.querySelector('[data-workflow-dialog]');
    var detailContent = root.querySelector('[data-workflow-detail-content]');

    function request(path, method, body) {
        method = method || 'GET';
        var separator = path.indexOf('?') === -1 ? '?' : '&';
        var payload = body;
        if (method !== 'GET') {
            payload = Object.assign({}, body || {}, { branch_id: Number(branchId) });
        }
        return global.MenuchiDashboardApi.request(
            path + separator + 'branch_id=' + encodeURIComponent(branchId),
            { method: method, body: payload }
        );
    }

    function element(tag, value) {
        var item = document.createElement(tag);
        item.textContent = value == null ? '' : String(value);
        return item;
    }

    root.querySelectorAll('[data-workflow-options-path]').forEach(function (select) {
        var path;
        try {
            path = new URL(select.getAttribute('data-workflow-options-path'), global.location.href).pathname;
        } catch (_) {
            return;
        }
        var query = path.indexOf('?') === -1 ? '?' : '&';
        global.MenuchiDashboardApi.request(
            path + query + 'branch_id=' + encodeURIComponent(branchId),
            { method: 'GET' }
        ).then(function (payload) {
            var key = select.getAttribute('data-workflow-options-key');
            var labelKey = select.getAttribute('data-workflow-option-label');
            var options = payload && key && Array.isArray(payload[key]) ? payload[key] : [];
            var placeholder = element('option', options.length ? 'انتخاب کنید' : 'موردی ثبت نشده است');
            placeholder.value = '';
            select.replaceChildren(placeholder);
            options.forEach(function (item) {
                var option = element('option', item[labelKey] || item.name || item.display_name || item.id);
                option.value = String(item.id);
                select.appendChild(option);
            });
        }).catch(function () {
            select.replaceChildren(element('option', 'بارگذاری فهرست ناموفق بود'));
            select.disabled = true;
        });
    });

    function showError(error) {
        if (!detailContent) return;
        var message = error && error.payload && error.payload.error
            ? error.payload.error
            : (error && error.message ? error.message : error);
        detailContent.replaceChildren(element('p', message || 'عملیات انجام نشد. دوباره تلاش کنید.'));
        if (dialog && !dialog.open) dialog.showModal();
    }

    root.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-workflow-create-form]');
        if (!form) return;
        event.preventDefault();
        var submitButton = form.querySelector('button[type="submit"]');
        var errorTarget = form.querySelector('[data-workflow-create-error]');
        var payload = {};
        new FormData(form).forEach(function (value, key) {
            if (value === '') return;
            var input = form.elements.namedItem(key);
            var fieldType = input && input.getAttribute ? input.getAttribute('data-workflow-field-type') : '';
            if (fieldType === 'datetime') value = String(value).replace('T', ' ') + ':00';
            payload[key] = value;
        });
        if (errorTarget) errorTarget.textContent = '';
        if (submitButton) submitButton.disabled = true;
        request(apiBase, 'POST', payload).then(function () {
            global.location.reload();
        }).catch(function (error) {
            if (errorTarget) {
                errorTarget.textContent = error && error.payload && error.payload.error
                    ? String(error.payload.error)
                    : (error && error.message ? error.message : 'ثبت رکورد انجام نشد.');
            }
            if (submitButton) submitButton.disabled = false;
        });
    });

    root.addEventListener('click', function (event) {
        var detailButton = event.target.closest('[data-workflow-detail]');
        if (detailButton) {
            var recordId = detailButton.getAttribute('data-workflow-detail');
            if (!recordId || recordId === '0') return;
            detailContent.replaceChildren(element('p', 'در حال دریافت اطلاعات…'));
            if (dialog && !dialog.open) dialog.showModal();
            Promise.all([
                request(apiBase + '/' + encodeURIComponent(recordId), 'GET'),
                request(apiBase + '/' + encodeURIComponent(recordId) + '/history', 'GET').catch(function () { return null; })
            ]).then(function (results) {
                var record = results[0] && results[0].record ? results[0].record : {};
                var history = results[1] && results[1].history && Array.isArray(results[1].history.events)
                    ? results[1].history.events : [];
                var fragment = document.createDocumentFragment();
                var fields = element('dl', '');
                Object.keys(record).forEach(function (key) {
                    if (key === 'payload_json' || key === 'tenant_id' || key === 'product_id' || key === 'branch_id') return;
                    fields.appendChild(element('dt', key.replace(/_/g, ' ')));
                    fields.appendChild(element('dd', record[key]));
                });
                fragment.appendChild(fields);
                fragment.appendChild(element('h4', 'تاریخچه تغییر وضعیت'));
                if (history.length) {
                    var historyList = element('ol', '');
                    history.forEach(function (item) {
                        historyList.appendChild(element('li',
                            String(item.from_state || '—') + ' ← ' + String(item.to_state || '—') +
                            ' | ' + String(item.created_at || '')
                        ));
                    });
                    fragment.appendChild(historyList);
                } else {
                    fragment.appendChild(element('p', 'تاریخچه در دسترس نیست یا هنوز رویدادی ثبت نشده است.'));
                }
                detailContent.replaceChildren(fragment);
            }).catch(function (error) {
                showError(error);
            });
            return;
        }

        var closeButton = event.target.closest('[data-workflow-close]');
        if (closeButton && dialog) dialog.close();
    });

    root.addEventListener('click', function (event) {
        var kitchenCreateButton = event.target.closest('[data-workflow-kitchen-create]');
        if (kitchenCreateButton && kitchenApiBase) {
            var orderId = kitchenCreateButton.getAttribute('data-workflow-kitchen-create');
            if (!orderId || orderId === '0') return;
            kitchenCreateButton.disabled = true;
            request(kitchenApiBase + '/orders/' + encodeURIComponent(orderId) + '/ticket', 'POST', { station: 'main', priority: 0 })
                .then(function () { global.location.reload(); })
                .catch(function (error) {
                    kitchenCreateButton.disabled = false;
                    showError(error);
                });
            return;
        }

        var kitchenTransitionButton = event.target.closest('[data-workflow-kitchen-transition]');
        if (kitchenTransitionButton && kitchenApiBase) {
            var ticketId = kitchenTransitionButton.getAttribute('data-workflow-kitchen-transition');
            var kitchenRow = kitchenTransitionButton.closest('tr');
            var kitchenSelect = kitchenRow ? kitchenRow.querySelector('[data-workflow-kitchen-next]') : null;
            var kitchenStatus = kitchenSelect ? kitchenSelect.value : '';
            if (!ticketId || ticketId === '0' || !kitchenStatus) {
                showError('مرحله بعدی تیکت آشپزخانه را انتخاب کنید.');
                return;
            }
            kitchenTransitionButton.disabled = true;
            request(kitchenApiBase + '/tickets/' + encodeURIComponent(ticketId) + '/transition', 'POST', { status: kitchenStatus, note: '' })
                .then(function () { global.location.reload(); })
                .catch(function (error) {
                    kitchenTransitionButton.disabled = false;
                    showError(error);
                });
            return;
        }

        var kitchenDetailButton = event.target.closest('[data-workflow-kitchen-detail]');
        if (kitchenDetailButton && kitchenApiBase) {
            var detailTicketId = kitchenDetailButton.getAttribute('data-workflow-kitchen-detail');
            if (!detailTicketId || detailTicketId === '0') return;
            detailContent.replaceChildren(element('p', 'در حال دریافت رویدادهای آشپزخانه…'));
            if (dialog && !dialog.open) dialog.showModal();
            request(kitchenApiBase + '/tickets/' + encodeURIComponent(detailTicketId) + '/events', 'GET')
                .then(function (payload) {
                    var events = payload && Array.isArray(payload.events) ? payload.events : [];
                    var fragment = document.createDocumentFragment();
                    fragment.appendChild(element('h4', 'تاریخچه تیکت آشپزخانه'));
                    if (!events.length) {
                        fragment.appendChild(element('p', 'رویدادی برای این تیکت ثبت نشده است.'));
                    } else {
                        var list = element('ol', '');
                        events.forEach(function (item) {
                            list.appendChild(element('li',
                                String(item.from_status || '—') + ' ← ' + String(item.to_status || '—') +
                                ' | ' + String(item.note || '') + ' | ' + String(item.created_at || '')
                            ));
                        });
                        fragment.appendChild(list);
                    }
                    detailContent.replaceChildren(fragment);
                }).catch(function (error) {
                    showError(error);
                });
            return;
        }

        var transitionButton = event.target.closest('[data-workflow-transition]');
        if (!transitionButton) return;
        var recordId = transitionButton.getAttribute('data-workflow-transition');
        var row = transitionButton.closest('tr');
        var select = row ? row.querySelector('[data-workflow-next]') : null;
        var nextStatus = select ? select.value : '';
        if (!recordId || recordId === '0' || !nextStatus) {
            showError('ابتدا وضعیت مقصد را انتخاب کنید.');
            return;
        }
        if (nextStatus === 'canceled' && !global.confirm('از لغو این مورد مطمئن هستید؟')) return;
        transitionButton.disabled = true;
        request(apiBase + '/' + encodeURIComponent(recordId) + '/transition', 'POST', { status: nextStatus })
            .then(function () { global.location.reload(); })
            .catch(function (error) {
                transitionButton.disabled = false;
                showError(error && error.message);
            });
    });
}(window));
