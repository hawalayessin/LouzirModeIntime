/*
 * Installation and push notifications, from the shop to the admin screen. Writes devices and messages: run it
 * only against a disposable database prepared with wardrobe-fixture.php (for the administrator).
 * PUSH_TEST_REAL=1 opens a visible browser and uses the real push service of that browser.
 */
const { chromium, expect } = require('@playwright/test');
const assert = require('node:assert/strict');
const fs = require('node:fs'), os = require('node:os'), path = require('node:path');

const base = process.env.PUSH_TEST_URL || 'http://127.0.0.1:8017';
const real = process.env.PUSH_TEST_REAL === '1';
const shots = path.resolve('storage/framework/testing');
assert.equal(process.env.PUSH_TEST_ALLOW_WRITES, '1', 'Use a disposable database.');
assert.match(base, /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/, 'Local server only.');

/* Stand-in for the push service of the browser, with a valid key pair. */
const fakePush = () => {
    if (!window.PushManager) return;
    const b64 = bytes => btoa(String.fromCharCode(...new Uint8Array(bytes))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    const read = () => JSON.parse(localStorage.getItem('fake-push') || 'null');
    const wrap = data => data && ({ ...data, options: {}, toJSON: () => data, unsubscribe: async () => { localStorage.removeItem('fake-push'); return true; } });
    PushManager.prototype.getSubscription = async () => wrap(read());
    PushManager.prototype.subscribe = async () => {
        const pair = await crypto.subtle.generateKey({ name: 'ECDH', namedCurve: 'P-256' }, true, ['deriveBits']);
        localStorage.setItem('fake-push', JSON.stringify({ endpoint: 'https://fcm.googleapis.com/fcm/send/browser-' + Math.random().toString(36).slice(2), expirationTime: null, keys: { p256dh: b64(await crypto.subtle.exportKey('raw', pair.publicKey)), auth: b64(crypto.getRandomValues(new Uint8Array(16))) } }));
        return wrap(read());
    };
};

(async () => {
    const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'louzir-push-'));
    const options = { channel: process.env.PLAYWRIGHT_CHANNEL || 'msedge', headless: !real, viewport: { width: 1440, height: 900 }, permissions: ['notifications'] };
    const context = await chromium.launchPersistentContext(profile, options);
    let checks = 0;
    const check = (value, message) => { assert.ok(value, message); checks++; };
    const equal = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };
    const errors = [];
    context.on('page', page => page.on('pageerror', error => errors.push(error.message)));
    if (!real) await context.addInitScript(fakePush);

    try {
        const page = await context.newPage();
        const go = async (target, url = '/') => {
            await target.goto(base + url, { waitUntil: 'load', timeout: 120000 });
            await target.locator('.cookie-reject').click({ timeout: 2500 }).catch(() => {});
        };
        await go(page, '/?locale=fr');
        await page.evaluate(() => navigator.serviceWorker.ready);
        const client = await context.newCDPSession(page);
        const manifest = await client.send('Page.getAppManifest');
        equal(manifest.errors, [], 'The manifest is valid');
        check(JSON.parse(manifest.data).icons.length === 3, 'The manifest lists the icons');
        equal((await client.send('Page.getInstallabilityErrors')).installabilityErrors.map(error => error.errorId).filter(id => id !== 'in-incognito'), [], 'The browser can install the shop');
        await expect(page.locator('.louzir-app-card')).toBeHidden();

        // Installation: offered from the footer.
        await page.evaluate(() => {
            const event = new Event('beforeinstallprompt');
            event.prompt = () => { window.prompted = true; };
            event.userChoice = Promise.resolve({ outcome: 'dismissed' });
            window.dispatchEvent(event);
        });
        await page.locator('[data-app-install]').click();
        await expect(page.locator('#louzir-app-title')).toHaveText('Louzir sur votre téléphone');
        await page.screenshot({ path: shots + '/app-install.png' });
        await page.locator('.louzir-app-card [data-accept]').click();
        equal(await page.evaluate(() => window.prompted), true, 'The button opens the browser prompt');
        await expect(page.locator('.louzir-app-card')).toBeHidden();

        // Notifications.
        await page.locator('[data-app-push]').click();
        await expect(page.locator('#louzir-app-title')).toHaveText('Être prévenue des nouveautés ?');
        await page.screenshot({ path: shots + '/app-push.png' });
        await page.locator('.louzir-app-card [data-accept]').click();
        await expect(page.locator('#louzir-app-title')).toHaveText('C’est activé', { timeout: 30000 });
        await page.locator('.louzir-app-card [data-accept]').click();
        await expect(page.locator('[data-app-push]')).toHaveText('Désactiver les notifications');
        checks += 4;

        // Admin screen.
        const admin = await context.newPage();
        const confirm = () => admin.locator('button.primary-button:visible').last().click();
        await admin.goto(base + '/admin/login', { waitUntil: 'load', timeout: 120000 });
        await admin.locator('[name=email]').fill('wardrobe@example.com');
        await admin.locator('[name=password]').fill('wardrobe-test-123');
        await admin.locator('button.primary-button, button[type=submit]').first().click();
        await admin.waitForURL('**/admin/dashboard', { timeout: 60000 });
        await admin.goto(base + '/admin/marketing/communications/push', { waitUntil: 'load' });
        await expect(admin.locator('.pn-figures div').first()).toContainText('1');
        await admin.locator('[data-send]').click();
        await confirm();
        await expect(admin.locator('.hh-alert')).toContainText('obligatoire');
        await admin.locator('[data-field=title]').fill('La nouvelle collection est là');
        await admin.locator('[data-field=body]').fill('Découvrez les pyjamas satin, en boutique et en ligne.');
        await admin.locator('[data-field=url]').fill('https://example.com/');
        await admin.locator('[data-send]').click();
        await confirm();
        await expect(admin.locator('[data-field=url]')).toHaveAttribute('aria-invalid', 'true');
        await admin.locator('[data-field=url]').fill('/contact-us');
        await admin.locator('[data-field=image]').setInputFiles(path.resolve('storage/framework/testing/wardrobe-desktop-fr.png'));
        await admin.waitForTimeout(600);
        await admin.screenshot({ path: shots + '/push-admin.png', fullPage: true });
        await admin.getByRole('button', { name: 'Retirer' }).click();
        if (real) {
            await admin.locator('[data-test]').click();
            await expect(admin.getByText('Test envoyé à ce navigateur.')).toBeVisible({ timeout: 30000 });
            const shown = await page.evaluate(async () => {
                const registration = await navigator.serviceWorker.ready;
                for (let i = 0; i < 60; i++) {
                    const list = await registration.getNotifications();
                    if (list.length) return list.map(item => ({ title: item.title, body: item.body }));
                    await new Promise(resolve => setTimeout(resolve, 500));
                }
                return [];
            });
            equal(shown, [{ title: 'La nouvelle collection est là', body: 'Découvrez les pyjamas satin, en boutique et en ligne.' }], 'The real notification arrives');
        } else {
            await admin.locator('[data-send]').click();
            await confirm();
            await expect(admin.locator('[data-message]')).toHaveCount(1, { timeout: 30000 });
            await expect(admin.locator('[data-message]')).toContainText('La nouvelle collection est là');
            await admin.setViewportSize({ width: 390, height: 844 });
            check(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'The admin screen fits a phone');
            await admin.screenshot({ path: shots + '/push-admin-mobile.png', fullPage: true });

            // Message received by the service worker, without the network.
            const worker = context.serviceWorkers().find(item => item.url().endsWith('/sw.js'));
            const titles = await worker.evaluate(async ({ origin }) => {
                const shown = [];
                self.registration.showNotification = async title => { shown.push(title); };
                for (const data of [JSON.stringify({ title: 'Bonjour', body: 'Texte', url: origin + '/contact-us' }), 'broken']) self.dispatchEvent(new PushEvent('push', { data }));
                await new Promise(resolve => setTimeout(resolve, 200));
                return shown;
            }, { origin: base });
            equal(titles, ['Bonjour', 'Louzir'], 'A message is always shown, even unreadable');
        }

        // Lost connection: a page of our own, never an old shop page.
        await context.setOffline(true);
        const offline = await context.newPage();
        await offline.goto(base + '/contact-us').catch(() => {});
        await expect(offline.locator('body')).toContainText('Pas de connexion');
        await offline.screenshot({ path: shots + '/app-offline.png' });
        await context.setOffline(false);
        await offline.close();
        const cached = await page.evaluate(async () => {
            const all = [];
            for (const name of await caches.keys()) for (const item of await (await caches.open(name)).keys()) all.push(new URL(item.url).pathname);
            return all.sort();
        });
        equal(cached, ['/assets/app/icon-192.png', '/offline.html'], 'No shop page is cached');

        // Stopping.
        await page.bringToFront();
        await page.locator('[data-app-push]').click();
        await expect(page.locator('#louzir-app-title')).toHaveText('Arrêter les notifications ?');
        await page.locator('.louzir-app-card [data-accept]').click();
        await expect(page.locator('[data-app-push]')).toHaveText('Activer les notifications', { timeout: 20000 });
        await admin.reload({ waitUntil: 'load' });
        await expect(admin.locator('.pn-figures div').first()).toContainText('0');
        checks += 4;
        equal(errors, [], 'No JavaScript errors');

        // Phones, in three languages, with the suggestion of the second page. iPhone: steps instead of a button.
        const iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';
        for (const [locale, agent] of [['ar', ''], ['en', ''], ['fr', iphone]]) {
            const browser = await chromium.launch({ channel: options.channel });
            const phone = await (await browser.newContext({ viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true, ...(agent && { userAgent: agent }) })).newPage();
            const offer = () => phone.evaluate(() => window.dispatchEvent(new Event('beforeinstallprompt')));
            await go(phone, '/?locale=' + locale);
            await phone.goto(base + '/contact-us?locale=' + locale, { waitUntil: 'load' });
            if (!agent) await offer();
            await expect(phone.locator('.louzir-app-card')).toBeVisible({ timeout: 15000 });
            const title = await phone.locator('#louzir-app-title').textContent();
            const box = await phone.locator('.louzir-app-card').boundingBox();
            check(box.x >= 0 && box.x + box.width <= 360 && box.y >= 0 && box.y + box.height <= 740, 'The card fits: ' + locale);
            equal(await phone.locator('[data-steps]').isVisible(), Boolean(agent), 'Steps only on iPhone');
            await phone.screenshot({ path: `${shots}/app-phone-${agent ? 'iphone' : locale}.png` });
            await phone.locator('.louzir-app-card [data-close]').click();
            await phone.reload({ waitUntil: 'load' });
            if (!agent) await offer();
            await phone.waitForTimeout(7500);
            check(!(await phone.locator('.louzir-app-card').isVisible()) || await phone.locator('#louzir-app-title').textContent() !== title, 'A refusal is remembered: ' + locale);
            await browser.close();
        }
    } finally {
        await context.close();
        fs.rmSync(profile, { recursive: true, force: true });
    }
    console.log('Push: ' + checks + ' browser checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
