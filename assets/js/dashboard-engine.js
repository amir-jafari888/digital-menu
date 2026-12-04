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
    var sharedFormsBase = null;
    var sharedActionsBase = null;
    var useSharedActionEngine = root.getAttribute('data-shared-workflow-action-engine') === '1';
    try {
        if (root.getAttribute('data-shared-workflow-forms-api')) sharedFormsBase = new URL(root.getAttribute('data-shared-workflow-forms-api'), global.location.href).pathname;
        if (root.getAttribute('data-shared-workflow-actions-api')) sharedActionsBase = new URL(root.getAttribute('data-shared-workflow-actions-api'), global.location.href).pathname;
    } catch (_) {
        sharedFormsBase = null;
        sharedActionsBase = null;
    }
    var kitchenApiBase = null;
    if (root.getAttribute('data-kitchen-api')) {
        try {
            kitchenApiBase = new URL(root.getAttribute('data-kitchen-api'), global.location.href).pathname;
        } catch (_) {
            kitchenApiBase = null;
        }
    }
    var travelApiBase = null;
    if (root.getAttribute('data-travel-api')) {
        try { travelApiBase = new URL(root.getAttribute('data-travel-api'), global.location.href).pathname; } catch (_) { travelApiBase = null; }
    }
    var travelTrips = [];
    var travelResources = [];
    var travelCustomers = [];
    var educationActionsBase = null;
    var educationFormsBase = null;
    try {
        var actionsUrl = root.getAttribute('data-dashboard-actions-api') || root.getAttribute('data-education-actions-api');
        var formsUrl = root.getAttribute('data-dashboard-forms-api') || root.getAttribute('data-education-forms-api');
        if (actionsUrl) educationActionsBase = new URL(actionsUrl, global.location.href).pathname;
        if (formsUrl) educationFormsBase = new URL(formsUrl, global.location.href).pathname;
    } catch (_) {
        educationActionsBase = null;
        educationFormsBase = null;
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

    function idempotencyKey() {
        if (global.crypto && typeof global.crypto.randomUUID === 'function') return global.crypto.randomUUID();
        return 'dashboard-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }

    function populateSelect(select, items, valueKey, labelFactory) {
        if (!select) return;
        select.replaceChildren();
        var placeholder = element('option', items.length ? 'انتخاب کنید' : 'موردی ثبت نشده است');
        placeholder.value = '';
        select.appendChild(placeholder);
        items.forEach(function (item) {
            var option = element('option', labelFactory(item));
            option.value = String(item[valueKey]);
            if (item.capacity_units != null) option.dataset.capacity = String(item.capacity_units);
            if (item.display_name != null) option.dataset.customerName = String(item.display_name);
            if (item.phone != null) option.dataset.customerPhone = String(item.phone);
            select.appendChild(option);
        });
    }

    if (travelApiBase) {
        request(travelApiBase + '/trips', 'GET').then(function (payload) {
            travelTrips = payload && Array.isArray(payload.trips) ? payload.trips : [];
            root.querySelectorAll('[data-travel-trips]').forEach(function (select) {
                populateSelect(select, travelTrips, 'id', function (item) { return String(item.title || item.code || item.id); });
            });
        }).catch(function () {});
        request(travelApiBase + '/resources', 'GET').then(function (payload) {
            travelResources = payload && Array.isArray(payload.resources) ? payload.resources : [];
            root.querySelectorAll('[data-travel-resources]').forEach(function (select) {
                populateSelect(select, travelResources, 'id', function (item) {
                    return String(item.code || item.name || item.id) + ' — ظرفیت ' + String(item.capacity_units || 0);
                });
            });
        }).catch(function () {});
        request(travelApiBase + '/customers', 'GET').then(function (payload) {
            travelCustomers = payload && Array.isArray(payload.customers) ? payload.customers : [];
            if (!travelCustomers.length) {
                root.querySelectorAll('[data-travel-booking]').forEach(function (button) { button.disabled = true; button.title = 'مشتری فعال در CRM موجود نیست.'; });
            }
        }).catch(function () {
            root.querySelectorAll('[data-travel-booking]').forEach(function (button) { button.disabled = true; });
        });
    }

    root.addEventListener('change', function (event) {
        var resourceSelect = event.target.closest('[data-travel-resources]');
        if (resourceSelect) {
            var selected = resourceSelect.options[resourceSelect.selectedIndex];
            var capacity = resourceSelect.form ? resourceSelect.form.querySelector('[data-travel-capacity]') : null;
            if (capacity) capacity.value = selected && selected.dataset.capacity ? selected.dataset.capacity : '';
        }
    });

    function setFormError(form, error) {
        var target = form.querySelector('[data-education-form-error]');
        if (!target) return;
        target.textContent = error && error.payload && error.payload.error
            ? String(error.payload.error)
            : (error && error.message ? String(error.message) : 'عملیات انجام نشد.');
    }

    var dashboardFormDefinitions = new Map();
    function renderEducationForms(forms) {
        var container = root.querySelector('[data-dashboard-forms]');
        if (!container || !Array.isArray(forms)) return;
        container.replaceChildren();
        var isEducation = !!root.getAttribute('data-education-forms-api');
        var pageId = root.getAttribute('data-dashboard-page') || 'overview';
        var visibleEducationForms = pageId === 'operations'
            ? ['course-create','course-status','class-create','class-transition','class-resource-link','student-link-customer','class-enroll','attendance-mark','enrollment-transfer']
            : ['student-create'];
        forms = forms.filter(function (definition) {
            return !isEducation || visibleEducationForms.indexOf(definition.id) !== -1;
        });
        forms.forEach(function (definition) {
            dashboardFormDefinitions.set(definition.id, definition);
            if (String(definition.id || '').indexOf('update') !== -1) return;
            var details = element('details', '');
            details.className = 'dashboard-engine__workflow-create';
            var summary = element('summary', definition.title || definition.id || 'فرم جدید');
            details.appendChild(summary);
            var form = element('form', '');
            form.setAttribute('data-dashboard-form', definition.id);
            (Array.isArray(definition.fields) ? definition.fields : []).forEach(function (field) {
                var label = element('label', field.label || field.name);
                var input;
                if (field.type === 'select') {
                    input = element('select', '');
                    var placeholder = element('option', 'انتخاب کنید');
                    placeholder.value = '';
                    input.appendChild(placeholder);
                    (Array.isArray(field.options) ? field.options : []).forEach(function (optionData) {
                        var option = element('option', optionData.label || optionData.value);
                        option.value = String(optionData.value);
                        input.appendChild(option);
                    });
                    placeholder.disabled = true;
                    placeholder.setAttribute('disabled', 'disabled');
                    placeholder.selected = true;
                    input.selectedIndex = 0;
                } else if (field.type === 'textarea') {
                    input = element('textarea', '');
                } else {
                    input = element('input', '');
                    input.type = ['text', 'tel', 'email', 'number', 'date'].indexOf(field.type) >= 0 ? field.type : 'text';
                }
                input.name = field.name;
                if (field.required) input.required = true;
                if (field.min_length) input.minLength = Number(field.min_length);
                if (field.max_length) input.maxLength = Number(field.max_length);
                if (field.min != null) input.min = String(field.min);
                if (input.type === 'number') input.step = 'any';
                if (field.max != null) input.max = String(field.max);
                label.appendChild(input);
                form.appendChild(label);
            });
            var error = element('p', '');
            error.className = 'dashboard-engine__workflow-form-error';
            error.setAttribute('data-education-form-error', '');
            error.setAttribute('role', 'alert');
            form.appendChild(error);
            var submit = element('button', 'ثبت');
            submit.type = 'submit';
            form.appendChild(submit);
            details.appendChild(form);
            container.appendChild(details);
        });
        root.querySelectorAll('[data-workflow-edit]').forEach(function (button) {
            button.hidden = !dashboardFormDefinitions.has('industry-record-update');
        });
    }

    if (educationFormsBase) {
        request(educationFormsBase, 'GET').then(function (payload) {
            renderEducationForms(payload && payload.forms ? payload.forms : []);
        }).catch(function () {});
    }

    if (educationActionsBase) {
        request(educationActionsBase, 'GET').then(function (payload) {
            var available = new Set((payload && Array.isArray(payload.actions) ? payload.actions : []).map(function (action) { return action.id; }));
            root.querySelectorAll('[data-education-action]').forEach(function (button) {
                if (!available.has(button.getAttribute('data-education-action'))) button.hidden = true;
            });
            root.querySelectorAll('[data-workflow-action-engine]').forEach(function (button) {
                if (!available.has(button.getAttribute('data-workflow-action-engine'))) button.hidden = true;
            });
        }).catch(function () {
            root.querySelectorAll('[data-education-action]').forEach(function (button) { button.hidden = true; });
        });
    }

    function openStudentUpdate(button) {
        var form = element('form', '');
        form.setAttribute('data-education-action-form', 'student.update');
        var fields = [
            { name: 'student_id', type: 'hidden', value: button.getAttribute('data-student-id') || '' },
            { name: 'full_name', type: 'text', label: 'نام کامل', required: true, value: button.getAttribute('data-student-name') || '' },
            { name: 'student_code', type: 'text', label: 'کد هنرجو', value: button.getAttribute('data-student-code') || '' },
            { name: 'phone', type: 'tel', label: 'شماره تماس', value: button.getAttribute('data-student-phone') || '' },
            { name: 'email', type: 'email', label: 'ایمیل', value: button.getAttribute('data-student-email') || '' }
        ];
        fields.forEach(function (field) {
            var input = element('input', '');
            input.type = field.type;
            input.name = field.name;
            input.value = field.value;
            if (field.required) input.required = true;
            if (field.type === 'hidden') {
                form.appendChild(input);
                return;
            }
            var label = element('label', field.label);
            label.appendChild(input);
            form.appendChild(label);
        });
        var error = element('p', '');
        error.className = 'dashboard-engine__workflow-form-error';
        error.setAttribute('data-education-form-error', '');
        error.setAttribute('role', 'alert');
        form.appendChild(error);
        var submit = element('button', 'ذخیره تغییرات');
        submit.type = 'submit';
        form.appendChild(submit);
        detailContent.replaceChildren(element('h4', 'ویرایش هنرجو'), form);
        if (dialog && !dialog.open) dialog.showModal();
    }

    function openIndustryUpdate(button) {
        var definition = dashboardFormDefinitions.get('industry-record-update');
        if (!definition) {
            showError('فرم ویرایش برای این نوع رکورد در دسترس نیست.');
            return;
        }
        var record = {};
        try {
            record = JSON.parse(button.getAttribute('data-workflow-record') || '{}');
        } catch (_) {
            showError('اطلاعات رکورد برای ویرایش معتبر نیست.');
            return;
        }
        var form = element('form', '');
        form.setAttribute('data-dashboard-form', 'industry-record-update');
        form.setAttribute('data-dashboard-record-id', String(record.id || button.getAttribute('data-workflow-edit') || '0'));
        (Array.isArray(definition.fields) ? definition.fields : []).forEach(function (field) {
            var label = element('label', field.label || field.name);
            var input = element('input', '');
            input.type = ['number', 'date', 'email', 'tel'].indexOf(field.type) >= 0 ? field.type : 'text';
            input.name = field.name;
            input.value = record[field.name] == null ? '' : String(record[field.name]);
            if (field.required) input.required = true;
            if (field.min_length) input.minLength = Number(field.min_length);
            if (field.max_length) input.maxLength = Number(field.max_length);
            if (field.min != null) input.min = String(field.min);
            if (input.type === 'number') input.step = 'any';
            label.appendChild(input);
            form.appendChild(label);
        });
        var error = element('p', '');
        error.className = 'dashboard-engine__workflow-form-error';
        error.setAttribute('data-education-form-error', '');
        error.setAttribute('role', 'alert');
        form.appendChild(error);
        var submit = element('button', 'ذخیره تغییرات');
        submit.type = 'submit';
        form.appendChild(submit);
        detailContent.replaceChildren(element('h4', 'ویرایش رکورد'), form);
        if (dialog && !dialog.open) dialog.showModal();
    }

    function archiveStudent(button) {
        if (!global.confirm('هنرجو بایگانی شود؟ سوابق آموزشی او حفظ می‌شود.')) return;
        var studentId = Number(button.getAttribute('data-student-id') || 0);
        if (!studentId || !educationActionsBase) return;
        var input = { student_id: studentId };
        button.disabled = true;
        request(educationActionsBase + '/student.archive/confirm', 'POST', { input: input })
            .then(function (confirmation) {
                return request(educationActionsBase + '/student.archive/execute', 'POST', {
                    input: input,
                    confirmation_token: confirmation.confirmation_token,
                    idempotency_key: idempotencyKey()
                });
            }).then(function () {
                global.location.reload();
            }).catch(function (error) {
                button.disabled = false;
                showError(error);
            });
    }

    root.addEventListener('submit', function (event) {
        var tripForm = event.target.closest('[data-travel-trip-form]');
        if (tripForm && travelApiBase) {
            event.preventDefault();
            var tripPayload = {};
            new FormData(tripForm).forEach(function (value, key) { if (value !== '') tripPayload[key] = value; });
            var tripSubmit = tripForm.querySelector('button[type="submit"]');
            if (tripSubmit) tripSubmit.disabled = true;
            request(travelApiBase + '/trips', 'POST', tripPayload).then(function () {
                global.location.reload();
            }).catch(function (error) {
                var target = tripForm.querySelector('[data-travel-form-error]');
                if (target) target.textContent = error && error.payload && error.payload.error ? error.payload.error : (error.message || 'ثبت سفر ناموفق بود.');
                if (tripSubmit) tripSubmit.disabled = false;
            });
            return;
        }

        var departureForm = event.target.closest('[data-travel-departure-form]');
        if (departureForm && travelApiBase) {
            event.preventDefault();
            var departurePayload = {};
            new FormData(departureForm).forEach(function (value, key) {
                if (value === '') return;
                if (key === 'departure_at' || key === 'arrival_at') value = String(value).replace('T', ' ') + ':00';
                departurePayload[key] = value;
            });
            var tripId = departurePayload.trip_id;
            var departureSubmit = departureForm.querySelector('button[type="submit"]');
            if (!tripId) {
                var departureError = departureForm.querySelector('[data-travel-form-error]');
                if (departureError) departureError.textContent = 'ابتدا سفر را انتخاب کنید.';
                return;
            }
            if (departureSubmit) departureSubmit.disabled = true;
            request(travelApiBase + '/trips/' + encodeURIComponent(tripId) + '/departures', 'POST', departurePayload)
                .then(function () { global.location.reload(); })
                .catch(function (error) {
                    var target = departureForm.querySelector('[data-travel-form-error]');
                    if (target) target.textContent = error && error.payload && error.payload.error ? error.payload.error : (error.message || 'ثبت حرکت ناموفق بود.');
                    if (departureSubmit) departureSubmit.disabled = false;
                });
            return;
        }

        var rescheduleForm = event.target.closest('[data-travel-reschedule-form]');
        if (rescheduleForm && travelApiBase) {
            event.preventDefault();
            var rescheduleId = rescheduleForm.getAttribute('data-travel-reschedule-form');
            var reschedulePayload = {};
            new FormData(rescheduleForm).forEach(function (value, key) {
                if (value !== '') reschedulePayload[key] = String(value).replace('T', ' ') + ':00';
            });
            var rescheduleSubmit = rescheduleForm.querySelector('button[type="submit"]');
            if (rescheduleSubmit) rescheduleSubmit.disabled = true;
            request(travelApiBase + '/departures/' + encodeURIComponent(rescheduleId) + '/reschedule', 'POST', reschedulePayload)
                .then(function () { global.location.reload(); })
                .catch(function (error) {
                    var target = rescheduleForm.querySelector('[data-travel-form-error]');
                    if (target) target.textContent = error && error.payload && error.payload.error ? error.payload.error : (error.message || 'تغییر زمان انجام نشد.');
                    if (rescheduleSubmit) rescheduleSubmit.disabled = false;
                });
            return;
        }

        var travelBookingForm = event.target.closest('[data-travel-booking-form]');
        if (travelBookingForm && travelApiBase) {
            event.preventDefault();
            var bookingPayload = {};
            new FormData(travelBookingForm).forEach(function (value, key) { if (value !== '') bookingPayload[key] = value; });
            bookingPayload.customer_id = Number(bookingPayload.customer_id || 0);
            bookingPayload.passenger_count = Number(bookingPayload.passenger_count || 1);
            bookingPayload.idempotency_key = idempotencyKey();
            var departureId = travelBookingForm.getAttribute('data-travel-booking-form');
            var bookingSubmit = travelBookingForm.querySelector('button[type="submit"]');
            if (bookingSubmit) bookingSubmit.disabled = true;
            request(travelApiBase + '/departures/' + encodeURIComponent(departureId) + '/bookings', 'POST', bookingPayload)
                .then(function () { global.location.reload(); })
                .catch(function (error) {
                    var target = travelBookingForm.querySelector('[data-travel-form-error]');
                    if (target) target.textContent = error && error.payload && error.payload.error ? error.payload.error : (error.message || 'ثبت رزرو ناموفق بود.');
                    if (bookingSubmit) bookingSubmit.disabled = false;
                });
            return;
        }

        var educationForm = event.target.closest('[data-dashboard-form]');
        if (educationForm && educationFormsBase) {
            event.preventDefault();
            var formId = educationForm.getAttribute('data-dashboard-form');
            var recordId = Number(educationForm.getAttribute('data-dashboard-record-id') || 0);
            var payload = {};
            new FormData(educationForm).forEach(function (value, key) { if (value !== '') payload[key] = value; });
            var submit = educationForm.querySelector('button[type="submit"]');
            var confirmationMessage = '';
            if (formId === 'course-status' && payload.status === 'archived') confirmationMessage = 'این دوره بایگانی می‌شود. ادامه می‌دهید؟';
            if (formId === 'class-transition' && payload.status === 'canceled') confirmationMessage = 'کلاس لغو می‌شود و رزرو منابع آن تحت قوانین دامنه آزاد خواهد شد. ادامه می‌دهید؟';
            if (formId === 'enrollment-transfer') confirmationMessage = 'ثبت‌نام به کلاس مقصد منتقل می‌شود و ثبت‌نام قبلی لغو خواهد شد. ادامه می‌دهید؟';
            if (confirmationMessage && !global.confirm(confirmationMessage)) return;
            if (submit) submit.disabled = true;
            var updateForm = formId === 'industry-record-update' && recordId > 0;
            var formRequest = updateForm
                ? request(educationFormsBase + '/' + encodeURIComponent(formId) + '/records/' + encodeURIComponent(recordId), 'PUT', payload)
                : request(educationFormsBase + '/' + encodeURIComponent(formId) + '/records', 'POST', payload);
            formRequest.then(function () { global.location.reload(); })
                .catch(function (error) {
                    setFormError(educationForm, error);
                    if (submit) submit.disabled = false;
                });
            return;
        }

        var actionForm = event.target.closest('[data-education-action-form]');
        if (actionForm && educationActionsBase) {
            event.preventDefault();
            var actionId = actionForm.getAttribute('data-education-action-form');
            var input = {};
            new FormData(actionForm).forEach(function (value, key) {
                if (value === '') return;
                input[key] = key === 'student_id' ? Number(value) : value;
            });
            var submitButton = actionForm.querySelector('button[type="submit"]');
            if (submitButton) submitButton.disabled = true;
            request(educationActionsBase + '/' + encodeURIComponent(actionId) + '/execute', 'POST', {
                input: input,
                idempotency_key: idempotencyKey()
            }).then(function () {
                global.location.reload();
            }).catch(function (error) {
                setFormError(actionForm, error);
                if (submitButton) submitButton.disabled = false;
            });
        }
    });

    root.addEventListener('click', function (event) {
        var rescheduleButton = event.target.closest('[data-travel-reschedule]');
        if (rescheduleButton && travelApiBase) {
            var departureId = rescheduleButton.getAttribute('data-travel-reschedule');
            var form = element('form', '');
            form.setAttribute('data-travel-reschedule-form', departureId);
            [
                {name:'departure_at',label:'زمان حرکت',value:rescheduleButton.getAttribute('data-departure-at')},
                {name:'arrival_at',label:'زمان رسیدن',value:rescheduleButton.getAttribute('data-arrival-at')}
            ].forEach(function (field) {
                var label = element('label', field.label);
                var input = element('input', '');
                input.type = 'datetime-local';
                input.name = field.name;
                input.required = true;
                input.value = String(field.value || '').replace(' ', 'T').slice(0, 16);
                label.appendChild(input);
                form.appendChild(label);
            });
            var error = element('p', '');
            error.className = 'dashboard-engine__workflow-form-error';
            error.setAttribute('data-travel-form-error', '');
            error.setAttribute('role', 'alert');
            form.appendChild(error);
            var submit = element('button', 'ثبت زمان جدید');
            submit.type = 'submit';
            form.appendChild(submit);
            detailContent.replaceChildren(element('h4', 'تغییر زمان حرکت'), form);
            if (dialog && !dialog.open) dialog.showModal();
            return;
        }

        var cancelPassengerButton = event.target.closest('[data-travel-booking-cancel]');
        if (cancelPassengerButton && travelApiBase) {
            var passengerBookingId = cancelPassengerButton.getAttribute('data-travel-booking-cancel');
            if (!passengerBookingId || passengerBookingId === '0' || !global.confirm('رزرو این مسافر لغو شود؟')) return;
            cancelPassengerButton.disabled = true;
            request(travelApiBase + '/bookings/' + encodeURIComponent(passengerBookingId) + '/cancel', 'POST', { reason: 'لغو از داشبورد' })
                .then(function () { global.location.reload(); })
                .catch(function (error) {
                    cancelPassengerButton.disabled = false;
                    showError(error);
                });
            return;
        }

        var travelBookingButton = event.target.closest('[data-travel-booking]');
        if (travelBookingButton && travelApiBase) {
            var departureId = travelBookingButton.getAttribute('data-travel-booking');
            if (!departureId || departureId === '0') return;
            var form = element('form', '');
            form.setAttribute('data-travel-booking-form', departureId);
            var customerLabel = element('label', 'مشتری CRM');
            var customerSelect = element('select', '');
            customerSelect.name = 'customer_id';
            customerSelect.required = true;
            var customerPlaceholder = element('option', 'انتخاب مشتری');
            customerPlaceholder.value = '';
            customerSelect.appendChild(customerPlaceholder);
            travelCustomers.forEach(function (customer) {
                var option = element('option', String(customer.display_name || customer.id) + (customer.phone ? ' — ' + customer.phone : ''));
                option.value = String(customer.id);
                option.dataset.customerName = String(customer.display_name || '');
                option.dataset.customerPhone = String(customer.phone || '');
                customerSelect.appendChild(option);
            });
            customerLabel.appendChild(customerSelect);
            form.appendChild(customerLabel);
            [
                {name:'lead_name',label:'نام مسافر',type:'text',required:true},
                {name:'contact_phone',label:'شماره تماس',type:'tel'},
                {name:'passenger_count',label:'تعداد مسافر',type:'number',required:true,value:'1'},
                {name:'code',label:'کد رزرو',type:'text',required:true}
            ].forEach(function (field) {
                var label = element('label', field.label);
                var input = element('input', '');
                input.type = field.type;
                input.name = field.name;
                if (field.required) input.required = true;
                if (field.value) input.value = field.value;
                if (field.name === 'passenger_count') { input.min = '1'; input.max = '10000'; input.step = '1'; }
                if (field.name === 'code') { input.minLength = 2; input.maxLength = 60; }
                label.appendChild(input);
                form.appendChild(label);
            });
            customerSelect.addEventListener('change', function () {
                var option = customerSelect.options[customerSelect.selectedIndex];
                var nameInput = form.elements.namedItem('lead_name');
                var phoneInput = form.elements.namedItem('contact_phone');
                if (nameInput && option) nameInput.value = option.dataset.customerName || '';
                if (phoneInput && option) phoneInput.value = option.dataset.customerPhone || '';
            });
            var error = element('p', '');
            error.className = 'dashboard-engine__workflow-form-error';
            error.setAttribute('data-travel-form-error', '');
            error.setAttribute('role', 'alert');
            form.appendChild(error);
            var submit = element('button', 'ثبت رزرو مسافر');
            submit.type = 'submit';
            form.appendChild(submit);
            detailContent.replaceChildren(element('h4', 'ثبت رزرو برای حرکت'), form);
            if (dialog && !dialog.open) dialog.showModal();
            return;
        }

        var workflowEditButton = event.target.closest('[data-workflow-edit]');
        if (workflowEditButton) {
            openIndustryUpdate(workflowEditButton);
            return;
        }

        var educationButton = event.target.closest('[data-education-action]');
        if (!educationButton || !educationActionsBase) return;
        var actionId = educationButton.getAttribute('data-education-action');
        if (actionId === 'student.update') openStudentUpdate(educationButton);
        if (actionId === 'student.archive') archiveStudent(educationButton);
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
        var formId = form.getAttribute('data-workflow-form-id') || 'industry-record-create';
        var directEndpoint = form.getAttribute('data-workflow-direct-endpoint') === '1';
        var createPath = (!directEndpoint && sharedFormsBase) ? sharedFormsBase + '/' + encodeURIComponent(formId) + '/records' : apiBase;
        request(createPath, 'POST', payload).then(function () {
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

    root.addEventListener('submit', function (event) {
        var editForm = event.target.closest('[data-workflow-edit-form]');
        if (!editForm || !sharedFormsBase) return;
        event.preventDefault();
        var recordId = editForm.getAttribute('data-record-id');
        var values = {};
        new FormData(editForm).forEach(function (value, key) { if (value !== '') values[key] = value; });
        var submit = editForm.querySelector('button[type="submit"]');
        if (submit) submit.disabled = true;
        request(sharedFormsBase + '/industry-record-update/records/' + encodeURIComponent(recordId), 'PUT', values)
            .then(function () { global.location.reload(); })
            .catch(function (error) {
                var target = editForm.querySelector('[data-workflow-edit-error]');
                if (target) target.textContent = error && error.message ? error.message : 'ویرایش انجام نشد.';
                if (submit) submit.disabled = false;
            });
    });

    root.addEventListener('click', function (event) {
        var editButton = event.target.closest('[data-workflow-edit]');
        if (editButton && sharedFormsBase) {
            var editId = editButton.getAttribute('data-workflow-edit');
            if (!editId || editId === '0') return;
            editButton.disabled = true;
            detailContent.replaceChildren(element('p', 'در حال دریافت فرم و اطلاعات رکورد…'));
            if (dialog && !dialog.open) dialog.showModal();
            Promise.all([request(apiBase + '/' + encodeURIComponent(editId), 'GET'), request(sharedFormsBase, 'GET')])
                .then(function (results) {
                    var record = results[0] && results[0].record ? results[0].record : {};
                    var forms = results[1] && Array.isArray(results[1].forms) ? results[1].forms : [];
                    var definition = forms.find(function (item) { return item.id === 'industry-record-update'; });
                    if (!definition) throw new Error('فرم ویرایش برای این جریان عملیاتی فعال نیست.');
                    var form = element('form', '');
                    form.setAttribute('data-workflow-edit-form', '1');
                    form.setAttribute('data-record-id', editId);
                    (definition.fields || []).forEach(function (field) {
                        var label = element('label', field.label || field.name);
                        var input = element('input', '');
                        input.name = field.name;
                        input.type = field.type === 'number' ? 'number' : (field.type === 'date' ? 'date' : 'text');
                        if (field.max_length) input.maxLength = Number(field.max_length);
                        if (field.min !== undefined) input.min = String(field.min);
                        if (record[field.name] !== undefined && record[field.name] !== null) input.value = String(record[field.name]);
                        label.appendChild(input);
                        form.appendChild(label);
                    });
                    var error = element('p', '');
                    error.setAttribute('data-workflow-edit-error', '1');
                    error.setAttribute('role', 'alert');
                    form.appendChild(error);
                    var submit = element('button', 'ذخیره تغییرات');
                    submit.type = 'submit';
                    form.appendChild(submit);
                    detailContent.replaceChildren(form);
                }).catch(showError).finally(function () { editButton.disabled = false; });
            return;
        }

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
                var detailPayload = results[0] || {};
                var record = detailPayload.record || detailPayload.departure || {};
                var passengers = Array.isArray(detailPayload.passengers) ? detailPayload.passengers : [];
                var history = results[1] && results[1].history && Array.isArray(results[1].history.events)
                    ? results[1].history.events : [];
                var fragment = document.createDocumentFragment();
                var fields = element('dl', '');
                Object.keys(record).forEach(function (key) {
                    if (key === 'payload_json' || key === 'tenant_id' || key === 'product_id' || key === 'branch_id') return;
                    fields.appendChild(element('dt', key.replace(/_/g, ' ')));
                    fields.appendChild(element('dd', record[key]));
                });
                if (detailPayload.allocated_capacity != null) {
                    fields.appendChild(element('dt', 'ظرفیت تخصیص‌یافته'));
                    fields.appendChild(element('dd', detailPayload.allocated_capacity));
                    fields.appendChild(element('dt', 'ظرفیت باقی‌مانده'));
                    fields.appendChild(element('dd', detailPayload.remaining_capacity));
                }
                fragment.appendChild(fields);
                if (passengers.length) {
                    fragment.appendChild(element('h4', 'مسافران'));
                    var passengerList = element('ol', '');
                    passengers.forEach(function (passenger) {
                        var item = element('li', '');
                        item.appendChild(element('span',
                            String(passenger.lead_name || '') + ' | ' +
                            String(passenger.passenger_count || 0) + ' نفر | ' +
                            String(passenger.status || '')
                        ));
                        if (detailButton.getAttribute('data-travel-manage') === '1' && passenger.status === 'confirmed') {
                            var cancel = element('button', 'لغو رزرو');
                            cancel.type = 'button';
                            cancel.setAttribute('data-travel-booking-cancel', String(passenger.id));
                            item.appendChild(cancel);
                        }
                        passengerList.appendChild(item);
                    });
                    fragment.appendChild(passengerList);
                }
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
        var transitionPromise;
        if (useSharedActionEngine && sharedActionsBase) {
            transitionPromise = request(sharedActionsBase + '/industry.workflow.transition/execute', 'POST', {
                input: { record_id: Number(recordId), status: nextStatus },
                idempotency_key: idempotencyKey()
            });
        } else {
            transitionPromise = request(apiBase + '/' + encodeURIComponent(recordId) + '/transition', 'POST', { status: nextStatus });
        }
        transitionPromise.then(function () { global.location.reload(); })
            .catch(function (error) {
                transitionButton.disabled = false;
                showError(error && error.message);
            });
    });
}(window));
