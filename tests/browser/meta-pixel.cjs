/*
 * Places a real order: run only against a disposable database, with the Pixel enabled
 * (ID 123456789012345) and cash on delivery active. Every request to Meta is stubbed.
 */
const { chromium } = require('@playwright/test');
const assert = require('node:assert/strict');

const base = process.env.PIXEL_TEST_URL || 'http://127.0.0.1:8010';
const product = process.env.PIXEL_TEST_PRODUCT || 'test-louzir-demo-001';

assert.equal(process.env.PIXEL_TEST_ALLOW_WRITES, '1', 'Use a disposable database.');
assert.match(base, /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/, 'Local server only.');

const stub = `
    window.fbq.callMethod = function () { window.pixelCalls.push(JSON.parse(JSON.stringify([...arguments]))); };
    window.fbq.queue.splice(0).forEach(args => window.fbq.callMethod(...args));
`;

(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    let checks = 0;
    const check = (value, message) => { assert.ok(value, message); checks++; };
    const equal = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };

    const open = async () => {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        context.setDefaultNavigationTimeout(90000);
        const state = { context, metaRequests: 0, errors: [], added: [] };
        await context.addInitScript(() => { window.pixelCalls = []; });
        await context.route(/facebook\.(com|net)/, route => {
            state.metaRequests++;
            return route.request().url().includes('fbevents.js')
                ? route.fulfill({ contentType: 'text/javascript', body: stub })
                : route.abort();
        });
        state.page = await context.newPage();
        state.page.on('pageerror', error => state.errors.push(error.message));
        state.calls = () => state.page.evaluate(() => window.pixelCalls);
        state.names = async () => (await state.calls()).filter(call => call[0].startsWith('track')).map(call => call[1]);
        state.find = async name => (await state.calls()).filter(call => call[1] === name);
        state.go = path => state.page.goto(base + path, { waitUntil: 'networkidle' });
        state.cookies = async () => Object.fromEntries((await context.cookies()).map(cookie => [cookie.name, cookie.value]));
        return state;
    };

    try {
        /* Nothing reaches Meta without a choice, in any language. */
        for (const locale of ['fr', 'en', 'ar']) {
            const visitor = await open();
            await visitor.go('/?locale=' + locale);
            check(await visitor.page.locator('.js-cookie-consent').isVisible(), 'Banner visible: ' + locale);
            equal(visitor.metaRequests, 0, 'No Meta request before consent: ' + locale);
            await visitor.context.close();
        }

        /* A refusal is remembered and respected. */
        const refused = await open();
        await refused.go('/?locale=fr');
        await refused.page.locator('.cookie-reject').click();
        await refused.go('/' + product);
        equal(refused.metaRequests, 0, 'No Meta request after refusal');
        equal((await refused.cookies()).targeting_advertising, 'false');
        check(! await refused.page.locator('.js-cookie-consent').isVisible(), 'Refusal remembered');
        /* ... and can be changed from the footer. */
        await refused.page.getByRole('button', { name: 'Préférences cookies' }).click();
        await refused.page.locator('.cookie-accept').click();
        await refused.page.waitForFunction(() => window.pixelCalls.length > 0);
        check((await refused.names()).includes('PageView'), 'Consent can be given later');
        await refused.context.close();

        /* Acceptance: events already waiting on the page are sent once. */
        const buyer = await open();
        await buyer.go('/' + product + '?locale=fr');
        await buyer.page.locator('.cookie-accept').click();
        await buyer.page.waitForFunction(() => window.pixelCalls.some(call => call[1] === 'ViewContent'));
        equal(await buyer.names(), ['PageView', 'ViewContent'], 'Product events');
        const [[, , view]] = await buyer.find('ViewContent');
        equal(view.currency, 'TND');
        check(view.value > 0 && view.content_ids.length === 1, 'Product payload');
        check((await buyer.calls()).some(call => call[0] === 'set' && call[1] === 'autoConfig' && call[2] === false), 'No automatic collection');

        await buyer.page.evaluate(async url => {
            const form = document.querySelector('form input[name="product_id"]');
            await window.axios.post(url, { product_id: form.value, quantity: 2, is_buy_now: 0 });
        }, base + '/api/checkout/cart');
        await buyer.page.waitForFunction(() => window.pixelCalls.some(call => call[1] === 'AddToCart'));
        const [[, , added]] = await buyer.find('AddToCart');
        equal((await buyer.find('AddToCart')).length, 1, 'One AddToCart');
        equal(added.contents[0].quantity, 2);
        equal(added.content_ids, view.content_ids, 'Same identifier across events');
        check(Math.abs(added.value - 2 * view.value) < 0.01, 'AddToCart value');

        await buyer.go('/search?query=robe');
        equal((await buyer.find('Search'))[0][2].search_string, 'robe');
        await buyer.go('/customer/login');
        equal((await buyer.calls()).length, 0, 'No Pixel on account pages');

        await buyer.go('/checkout/onepage');
        check((await buyer.names()).includes('InitiateCheckout'), 'InitiateCheckout');

        const { page } = buyer;
        for (const [name, value] of [['billing.first_name', 'Test'], ['billing.last_name', 'Pixel'], ['billing.email', 'pixel@example.test'], ['billing.address.[0]', '10 rue de test'], ['billing.phone', '20123456']]) {
            await page.locator(`[name="${name}"]`).fill(value);
        }
        for (let index = 0; index < 2; index++) {
            await page.getByRole('combobox').nth(index).click();
            await page.getByRole('option').first().click();
        }
        await page.locator('[name="billing.use_for_shipping"]').check({ force: true });
        const step = async (path, action) => {
            const saved = page.waitForResponse(response => response.url().includes(path) && response.request().method() === 'POST');
            await action();
            equal((await saved).status(), 200, path);
        };
        await step('/api/checkout/onepage/addresses', () => page.getByRole('button', { name: 'Continuer', exact: true }).click());
        await step('/shipping-methods', () => page.locator('label[for="flatrate_flatrate"]').last().click());
        await step('/payment-methods', () => page.locator('label[for="cashondelivery"]').last().click());
        await page.getByRole('button', { name: 'Passer la commande', exact: true }).click();
        await page.waitForURL('**/checkout/onepage/success');
        await page.waitForFunction(() => window.pixelCalls.some(call => call[1] === 'Purchase'));
        const [[, , purchase, options]] = await buyer.find('Purchase');
        equal(purchase.currency, 'TND');
        equal(purchase.content_ids, view.content_ids);
        check(purchase.value >= added.value, 'Purchase value');
        check(/^order-/.test(options.eventID), 'Purchase event ID');
        check(! /pixel@example|20123456|rue de test/.test(JSON.stringify(await buyer.calls())), 'No personal data');
        await page.reload({ waitUntil: 'networkidle' });
        equal((await buyer.find('Purchase')).length, 0, 'No duplicate Purchase');

        /* Withdrawal stops everything. */
        await buyer.go('/');
        await page.getByRole('button', { name: 'Préférences cookies' }).click();
        await page.locator('.cookie-reject').click();
        check((await buyer.calls()).some(call => call[0] === 'consent' && call[1] === 'revoke'), 'Consent revoked');
        const before = buyer.metaRequests;
        await buyer.go('/' + product);
        equal(buyer.metaRequests, before, 'No Meta request after withdrawal');
        equal(buyer.errors, [], 'No JavaScript error');
        await buyer.context.close();
    } finally {
        await browser.close();
    }

    console.log('Meta Pixel: ' + checks + ' browser checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
