import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const origin = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:8789');
assert.equal(origin.protocol, 'http:');
assert.ok(['localhost', '127.0.0.1'].includes(origin.hostname));

const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium',
    args: ['--no-sandbox'],
});

try {
    for (const hostname of ['localhost', '127.0.0.1']) {
        origin.hostname = hostname;
        const page = await browser.newPage({ viewport: { width: 1360, height: 960 } });
        await page.route('**/*', (route) => {
            const request = route.request();
            const childResource = request.frame().parentFrame() && request.resourceType() !== 'document';
            // The managed browser denies these requests from opaque loopback iframes.
            return !childResource && new URL(request.url()).origin === origin.origin ? route.continue() : route.abort();
        });
        const styleErrors = [];
        page.on('console', (message) => {
            if (message.type() === 'error' && message.text().includes('violates the following Content Security Policy')) {
                styleErrors.push(message.text());
            }
        });

        await page.goto(new URL('/tamrin-farsi-aval/', origin).href);
        assert.equal(new URL(page.url()).pathname, '/games/tamrin-farsi-aval');
        await page.locator('.site-header').waitFor();
        await page.locator('.game-toolbar').getByRole('link', { name: 'بازگشت به بانک تمرینات' }).waitFor();
        assert.equal(await page.locator('.page-hero').count(), 0);
        const game = page.frameLocator('[data-game-frame]');
        const lesson = game.locator('.lesson-title').first();
        await lesson.waitFor({ state: 'attached' });
        const expectedSheets = ['style.css', 'listen-and-tap-game.css', 'majidi-shell.css'];
        const heading = game.locator('#practice-title');
        const styles = await heading.evaluate(async (title) => {
            await document.fonts.ready;
            return {
                sheets: [...document.querySelectorAll('[data-exercise-style]')].map((style) => style.dataset.exerciseStyle),
                font: [...document.fonts].find((face) => face.family === 'Vazirmatn')?.status,
                headingSize: parseFloat(getComputedStyle(title).fontSize),
            };
        });
        assert.deepEqual(styles.sheets, expectedSheets);
        assert.equal(styles.font, 'loaded');
        assert.ok(styles.headingSize > 32);
        if (!(await lesson.isVisible())) await game.locator('#menu-toggle').click();
        await lesson.click();
        await game.locator('[data-lesson="dars-1"][data-activity="memory"]').click();
        assert.ok((await game.locator('.memory-card').count()) > 0);
        if (!(await lesson.isVisible())) await game.locator('#menu-toggle').click();
        if (!(await game.locator('[data-lesson="dars-1"][data-activity="flashcards"]').isVisible())) await lesson.click();
        await game.locator('[data-lesson="dars-1"][data-activity="flashcards"]').click();
        const image = game.locator('.flashcard-back img').first();
        const loadedImage = await image.evaluate(async (element) => {
            if (!element.src) {
                await new Promise((resolve, reject) => {
                    const deadline = setTimeout(() => reject(new Error('Flashcard image did not load')), 10000);
                    element.addEventListener('load', () => { clearTimeout(deadline); resolve(); }, { once: true });
                });
            }
            await element.decode();
            return element.naturalWidth;
        });
        assert.ok(loadedImage > 0);
        const audio = page.waitForResponse((response) =>
            response.ok() && new URL(response.url()).pathname.startsWith('/game-files/tamrin-farsi-aval/assets/audio/'));
        await game.locator('.flashcard').first().click();
        assert.equal((await audio).headers()['content-type'], 'audio/mpeg');

        await page.goto(new URL('/bank-tamrin-hamkaran/', origin).href);
        assert.equal(new URL(page.url()).pathname, '/games/bank-tamrin-hamkaran');
        await page.locator('.game-toolbar').getByText('بانک تمرینات همکاران', { exact: true }).waitFor();
        await game.locator('[data-learning-exercise="grade-1-01"]').click();
        await page.waitForURL('**/*?exercise=grade-1-01');
        await game.locator('#options-container .option').first().click();
        assert.match(await game.locator('#feedback').innerText(), /انتخاب شد/);
        assert.equal(styleErrors.length, 0, styleErrors.join('\n'));
        await page.close();
        console.log('PASS: Persian styles and memory game, bank link and counting interaction on ' + hostname);
    }
} finally {
    await browser.close();
}
