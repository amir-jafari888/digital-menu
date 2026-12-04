'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
        const requests = [];
        const html = "<!doctype html>\n<html lang=\"fa\" dir=\"rtl\">\n<head><meta charset=\"utf-8\"><meta name=\"csrf-token\" content=\"test-token\"></head>\n<body>\n<section class=\"dashboard-engine\"\n data-dashboard-page=\"operations\"\n data-workflow-api=\"/api/index.php/tenant/products/42/industry-workflow\"\n data-workflow-branch=\"7\"\n data-dashboard-actions-api=\"/api/index.php/tenant/products/42/actions\"\n data-dashboard-forms-api=\"/api/index.php/tenant/products/42/forms\"\n data-education-actions-api=\"/api/index.php/tenant/products/42/actions\"\n data-education-forms-api=\"/api/index.php/tenant/products/42/forms\">\n <div data-dashboard-forms></div>\n <dialog data-workflow-dialog><div data-workflow-detail-content></div></dialog>\n</section>\n</body></html>";

        await page.route('**/*', async (route) => {
            const request = route.request();
            const url = new URL(request.url());

            if (url.origin === 'http://dashboard.test' && url.pathname === '/') {
                await route.fulfill({ status: 200, contentType: 'text/html', body: html });
                return;
            }

            if (url.pathname === '/api/index.php/tenant/products/42/forms' && request.method() === 'GET') {
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        forms: [{
                            id: 'class-create',
                            title: 'ایجاد کلاس',
                            fields: [
                                { name: 'course_id', type: 'select', label: 'دوره', required: true, options: [{ value: '101', label: 'دوره آزمایشی' }] },
                                { name: 'title', type: 'text', label: 'عنوان کلاس', required: true, max_length: 160 },
                                { name: 'starts_at', type: 'text', label: 'شروع', required: true, max_length: 19 },
                                { name: 'ends_at', type: 'text', label: 'پایان', required: true, max_length: 19 },
                                { name: 'capacity', type: 'number', label: 'ظرفیت', required: true, min: 1, max: 500 }
                            ]
                        }]
                    })
                });
                return;
            }

            if (url.pathname === '/api/index.php/tenant/products/42/actions' && request.method() === 'GET') {
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({ actions: [] })
                });
                return;
            }

            if (url.pathname === '/api/index.php/tenant/products/42/forms/class-create/records' && request.method() === 'POST') {
                requests.push({
                    method: request.method(),
                    url: request.url(),
                    body: request.postDataJSON()
                });
                await route.fulfill({
                    status: 422,
                    contentType: 'application/json',
                    body: JSON.stringify({ error: 'دوره انتخاب‌شده معتبر نیست.' })
                });
                return;
            }

            await route.abort();
        });

        await page.goto('http://dashboard.test/');
        await page.addScriptTag({ path: path.resolve(__dirname, '../../assets/js/dashboard-engine.js') });

        const form = page.locator('form[data-dashboard-form="class-create"]');
        await form.waitFor({ state: 'attached' });
        await page.locator('details.dashboard-engine__workflow-create summary').click();

        const course = form.locator('select[name="course_id"]');
        assert.equal(await course.inputValue(), '', 'A required select must start on an empty placeholder.');
        assert.equal(await course.locator('option').first().getAttribute('disabled'), 'disabled', 'The empty placeholder must be disabled.');
        assert.equal(await course.getAttribute('required'), '', 'The select must remain required.');

        await form.locator('input[name="title"]').fill('کلاس آزمایشی');
        await form.locator('input[name="starts_at"]').fill('2027-01-15 09:00:00');
        await form.locator('input[name="ends_at"]').fill('2027-01-15 10:00:00');
        await form.locator('input[name="capacity"]').fill('12');

        // Browser-native required validation must stop a submit without a real selection.
        await form.locator('button[type="submit"]').click();
        assert.equal(requests.length, 0, 'The form must not submit while the required select is empty.');

        await course.selectOption('101');
        assert.equal(await course.inputValue(), '101', 'The selected course option must be retained.');
        assert.equal(await form.evaluate((node) => node.checkValidity()), true, 'All required form fields must be valid before submission.');

        await page.evaluate(() => {
            window.__dashboardSubmitEvents = 0;
            document.querySelector('.dashboard-engine').addEventListener('submit', () => {
                window.__dashboardSubmitEvents += 1;
            }, true);
        });
        const responsePromise = page.waitForResponse(
            (candidate) => candidate.request().method() === 'POST',
            { timeout: 10000 }
        );
        await form.locator('button[type="submit"]').click();
        assert.equal(await page.evaluate(() => window.__dashboardSubmitEvents), 1, 'The browser must dispatch a submit event.');
        const response = await responsePromise;

        assert.equal(response.status(), 422, 'The stubbed Forms Engine error response must be received.');
        assert.ok(response.url().includes('/forms/class-create/records'), 'The request must target the selected Forms Engine definition.');
        await page.waitForFunction(() => {
            const error = document.querySelector('[data-education-form-error]');
            return !!error && error.textContent === 'دوره انتخاب‌شده معتبر نیست.';
        });

        assert.equal(requests.length, 1, 'A valid form submission must reach the Forms Engine API.');
        assert.equal(requests[0].method, 'POST');
        assert.ok(requests[0].url.endsWith('branch_id=7'));
        assert.equal(requests[0].body.branch_id, 7, 'The selected branch must be sent in the request body.');
        assert.equal(requests[0].body.course_id, '101');
        assert.equal(requests[0].body.title, 'کلاس آزمایشی');

        process.stdout.write('Dashboard workflow browser smoke test: OK\\n');
    } finally {
        await browser.close();
    }
})().catch((error) => {
    process.stderr.write(String(error && error.stack ? error.stack : error) + '\\n');
    process.exitCode = 1;
});
