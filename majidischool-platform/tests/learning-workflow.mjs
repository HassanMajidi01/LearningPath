import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtemp, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const origin = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:8789');
assert(['127.0.0.1', 'localhost'].includes(origin.hostname), 'Use a disposable local site');
const email = process.env.SEED_ADMIN_EMAIL;
const password = process.env.SEED_ADMIN_PASSWORD;
assert(email && password, 'Set the credentials for the local seed admin');
const unique = Date.now().toString(36);
const slug = (name) => name + '-' + unique;
const go = (page, path) => page.goto(new URL(path, origin).href);
const image = {
    name: 'cover.png',
    mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jDigAAAAASUVORK5CYII=', 'base64'),
};
const html = {
    name: 'game.html',
    mimeType: 'text/html',
    buffer: Buffer.from(`<!doctype html><html><head><meta name="majidi-learning" content="1"></head>
<body><button id="finish">Finish fixture</button><output id="isolation"></output><script>
parent.postMessage({majidiLearning:1,type:'ready'},'*');
let inaccessible = false;
try { document.cookie; } catch { inaccessible = true; }
document.querySelector('#isolation').textContent = inaccessible ? 'isolated' : 'cookie access';
document.querySelector('#finish').onclick = () => parent.postMessage({
majidiLearning:1,type:'complete',correct:2,incorrect:1,score:9,progress:100,result:'finished'},'*');
</script></body></html>`),
};
const dir = await mkdtemp(join(tmpdir(), 'learning-e2e-'));
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium',
    args: ['--no-sandbox', '--disable-background-timer-throttling', '--disable-renderer-backgrounding'],
});
const checks = [];
async function pass(label, fn) {
    await fn();
    checks.push(label);
    console.log('PASS', label);
}
async function submit(page, selector, path) {
    await Promise.all([page.waitForURL((url) => url.pathname === path), page.locator(selector).click()]);
}
async function fill(page, fields) {
    for (const [name, value] of Object.entries(fields)) await page.locator(`form :is(input, textarea)[name="${name}"]`).fill(value);
}
async function learner(name) {
    const context = await browser.newContext();
    const page = await context.newPage();
    await go(page, '/register');
    await fill(page, { name, email: `${slug(name)}@example.test`, password: 'Only-for-local-testing-37!' });
    await submit(page, 'form[action$="/register"] button[type=submit]', '/dashboard');
    return { context, page };
}
async function step(page, action, type = 'start') {
    const response = page.waitForResponse((r) => r.url().endsWith('/learning') && r.request().method() === 'POST' && r.request().postDataJSON()?.type === type);
    await action();
    const result = await response;
    assert.equal(result.status(), 200, await result.text());
    return { state: await result.json(), path: new URL(result.url()).pathname, body: result.request().postDataJSON() };
}
async function event(page, path, payload) {
    const csrf = await page.locator('[data-learning-player]').getAttribute('data-csrf');
    return page.request.post(new URL(path, origin).href, {
        headers: { 'X-CSRF-Token': csrf },
        data: payload,
    });
}

try {
    await writeFile(join(dir, 'index.html'), '<!doctype html><html><body><p id="zip">loading</p><script src="play.js"></script></body></html>');
    await writeFile(join(dir, 'play.js'), "document.querySelector('#zip').textContent='ZIP asset loaded';");
    await writeFile(join(dir, 'server.php'), '<?php echo "server";');
    execFileSync('zip', ['-q', 'game.zip', 'index.html', 'play.js'], { cwd: dir });
    execFileSync('zip', ['-q', 'bad.zip', 'index.html', 'server.php'], { cwd: dir });

    const admin = await browser.newPage();
    admin.setDefaultTimeout(10000);
    await go(admin, '/login');
    await fill(admin, { email, password });
    await submit(admin, 'form[action$="/login"] button[type=submit]', '/dashboard');
    const author = await learner('Test-learner');
    const other = await learner('Other-learner');

    async function gameForm(name, file, cover) {
        await go(admin, '/admin/games');
        await fill(admin, { title: name + ' ' + unique, slug: slug(name), description: 'Fixture game', designer_name: 'Test Designer', subject: 'Testing' });
        await admin.locator('input[name=game_package]').setInputFiles(file);
        if (cover) {
            await admin.locator('[name=image_upload]').setInputFiles(image);
            await fill(admin, { image_alt: 'Game cover alt' });
        }
    }

    await pass('Rejects ZIP with server-side code', async () => {
        await gameForm('rejected', join(dir, 'bad.zip'));
        const response = admin.waitForResponse((r) => r.url().endsWith('/admin/games') && r.request().method() === 'POST');
        await admin.locator('[value=preview]').click();
        assert.equal((await response).status(), 422);
        await admin.getByRole('alert').filter({ hasText: 'نوع فایل غیرمجاز' }).waitFor();
    });

    for (const [name, file, selector, expected] of [
        ['html', html, '#isolation', 'isolated'],
        ['zip', join(dir, 'game.zip'), '#zip', 'ZIP asset loaded'],
    ]) {
        await pass(`${name.toUpperCase()} upload, private preview, publish, and in-site play`, async () => {
            await gameForm(name, file, true);
            await Promise.all([
                admin.waitForURL((url) => url.searchParams.get('preview') === '1'),
                admin.locator('[value=preview]').click(),
            ]);
            const preview = admin.frameLocator('iframe[data-learning-preview]').locator(selector);
            await preview.filter({ hasText: expected }).waitFor();
            const previewSrc = new URL(await admin.locator('[data-learning-preview]').getAttribute('src'));
            assert.equal((await other.context.request.get(previewSrc.href.replace(/\/p-[^/]+\//, '/play/'))).status(), 404);
            assert.equal((await other.context.request.get(new URL('/games/' + slug(name), origin).href)).status(), 404);
            await admin.locator('[name=image_alt]').filter({ visible: true }).waitFor();
            assert.equal(await admin.locator('[name=image_alt]').inputValue(), 'Game cover alt');
            const saved = await admin.locator('input[name=id]').inputValue();
            await admin.locator('[value=publish]').click();
            await admin.waitForURL((url) => url.searchParams.get('id') === saved && !url.searchParams.has('preview'));
            await go(author.page, '/games');
            await author.page.locator(`article:has(a[href$="/games/${slug(name)}"]) img[alt="Game cover alt"]`).waitFor();
            await go(author.page, '/games/' + slug(name));
            await author.page.locator('img[alt="Game cover alt"]').waitFor();
            const started = await step(author.page, () => author.page.locator('[data-play-game]').click());
            await author.page.frameLocator('[data-game-frame]').locator(selector).filter({ hasText: expected }).waitFor();
            if (name === 'html') {
                await author.page.bringToFront();
                const completed = await step(author.page, () =>
                    author.page.frameLocator('[data-game-frame]').locator('#finish').evaluate((button) => button.click()), 'complete');
                assert.ok(completed.state.completed_at);
                const replay = await event(author.page, completed.path, completed.body);
                assert.equal(replay.status(), 200);
                assert.deepEqual(await replay.json(), completed.state);
                await go(other.page, '/games/' + slug(name));
                const crossAccount = await event(other.page, completed.path, completed.body);
                assert.equal(crossAccount.status(), 404);
            } else {
                const invalid = await event(author.page, started.path, {
                    ...started.body, type: 'complete', sequence: 1, score: 100,
                    attempt: Number(started.state.id), writer: started.state.writer_token,
                });
                assert.equal(invalid.status(), 422);
                await author.page.reload();
                const refreshed = await step(author.page, () => author.page.locator('[data-play-game]').click());
                assert.equal(refreshed.state.id, started.state.id);
                const staleWriter = await event(author.page, started.path, {
                    ...started.body, type: 'heartbeat', attempt: Number(started.state.id), writer: started.state.writer_token,
                });
                assert.equal(staleWriter.status(), 404);
                const tabs = await Promise.all([event(author.page, started.path, started.body), event(author.page, started.path, started.body)]);
                const tabStates = await Promise.all(tabs.map((response) => response.json()));
                assert.deepEqual(tabStates.map((state) => state.id), [started.state.id, started.state.id]);
                const writers = await Promise.all(tabStates.map((state) => event(author.page, started.path, {
                    type: 'heartbeat', exercise: 'game', attempt: Number(state.id), writer: state.writer_token,
                })));
                assert.deepEqual(writers.map((response) => response.status()).sort(), [200, 404]);
                const restarted = await step(author.page, () => author.page.locator('[data-restart-game]').click());
                assert.notEqual(restarted.state.id, started.state.id);
            }
        });
    }

    await pass('Published game remains visible while a replacement draft is previewed', async () => {
        await go(admin, '/admin/games');
        await admin.getByRole('link', { name: 'html ' + unique }).click();
        await fill(admin, { title: 'Alternate unpublished title' });
        await Promise.all([
            admin.waitForURL((url) => url.searchParams.has('preview')),
            admin.locator('[value=preview]').click(),
        ]);
        await admin.frameLocator('[data-learning-preview]').locator('#finish').waitFor();
        await go(other.page, '/games/' + slug('html'));
        assert.equal(await other.page.locator('h1').textContent(), 'html ' + unique);
    });

    await pass('Previously hosted game can be registered and played', async () => {
        await go(admin, '/admin/games');
        await fill(admin, {
            title: 'Hosted game ' + unique,
            slug: slug('hosted'),
            description: 'Previously deployed HTML',
            entry_path: '/game-files/age-of-persia/index.html',
            cover_path: '/game-files/age-of-persia/icons/persia-192.png',
        });
        await admin.locator('[value=publish]').click();
        await admin.waitForURL((url) => url.searchParams.has('id'));
        await go(other.page, '/games/' + slug('hosted'));
        await other.page.locator('img[src$="/icons/persia-192.png"]').waitFor();
        await step(other.page, () => other.page.locator('[data-play-game]').click());
        await other.page.frameLocator('[data-game-frame]').locator('#map [data-cell]').first().waitFor({ state: 'attached' });
    });

    await pass('Uploaded collection applies stable exercise IDs and per-exercise result permissions', async () => {
        const packageHtml = {
            ...html,
            buffer: Buffer.from(`<!doctype html><html><head>
<meta name="majidi-learning" content="1">
<script type="application/json" id="majidi-learning-exercises">
[{"id":"first","title":"First exercise","results":true},{"id":"second","title":"Second exercise","results":false}]
</script>
</head><body>
<button id="first">First exercise</button><button id="second">Second exercise</button>
<script>
for (const id of ['first','second']) document.getElementById(id).onclick = () =>
parent.postMessage({majidiLearning:1,type:'start',exercise:id},'*');
</script></body></html>`),
        };
        await gameForm('collection', packageHtml, false);
        await admin.locator('[value=publish]').click();
        await admin.waitForURL((url) => url.searchParams.has('id'));
        await go(author.page, '/games/' + slug('collection'));
        await author.page.locator('[data-play-game]').click();
        const frame = author.page.frameLocator('[data-game-frame]');
        const first = await step(author.page, () => frame.locator('#first').click());
        const second = await step(author.page, () => frame.locator('#second').click());
        assert.equal(first.body.exercise, 'first');
        assert.equal(second.body.exercise, 'second');
        assert.notEqual(first.state.id, second.state.id);
        const invalid = await event(author.page, first.path, {
            type: 'complete', exercise: 'second', attempt: Number(first.state.id), writer: first.state.writer_token, sequence: 1,
        });
        assert.equal(invalid.status(), 404);
        await go(author.page, '/dashboard/progress');
        for (const title of ['First exercise', 'Second exercise']) {
            await author.page.locator('tbody td').filter({ hasText: title }).waitFor();
        }
    });

    await pass('Article in-form upload, cursor insertion, library cover, and public images', async () => {
        await go(admin, '/admin/posts/edit');
        await fill(admin, { title: 'Article ' + unique, slug: slug('article'), content_html: '<p>Before</p>\n<p>After</p>' });
        await admin.locator('[name=content_html]').evaluate((textarea) => textarea.setSelectionRange(14, 14));
        const inline = admin.locator('[data-inline-media]');
        await inline.locator('[data-media-file]').setInputFiles(image);
        await inline.locator('[data-media-alt]').fill('Inline article alt');
        await inline.locator('[data-insert-media]').click();
        await admin.waitForFunction(() => document.querySelector('[name=content_html]').value.includes('Inline article alt'));
        const body = await admin.locator('[name=content_html]').inputValue();
        assert.match(body, /Before<\/p>\n<img.*alt="Inline article alt"><p>After/);
        const cover = admin.locator('[name=image_media_id]');
        await cover.selectOption({ index: 1 });
        await fill(admin, { image_alt: 'Article cover alt' });
        await admin.locator('[name=status]').selectOption('published');
        await submit(admin, 'form[action$="/admin/posts/save"] button[type=submit]', '/admin/posts');
        await go(author.page, '/blog/' + slug('article'));
        for (const alt of ['Article cover alt', 'Inline article alt']) {
            const img = author.page.locator(`img[alt="${alt}"]`);
            await img.waitFor();
            assert.ok(await img.evaluate((el) => el.complete && el.naturalWidth > 0));
        }
    });

    await pass('Product image survives in shop and product page independently of PDF; can be removed', async () => {
        await go(admin, '/admin/products/edit');
        await fill(admin, { name: 'Product ' + unique, slug: slug('product'), short_description: 'Test product' });
        await admin.locator('[data-media-query]').fill('cover.png');
        await Promise.all([
            admin.waitForResponse((response) => response.url().includes('/admin/media/search?')),
            admin.locator('[data-media-search]').click(),
        ]);
        await admin.locator('[name=image_media_id]').selectOption({ index: 1 });
        await fill(admin, { image_alt: 'Product cover alt' });
        await admin.locator('[name=file]').setInputFiles({ name: 'customer.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') });
        await admin.locator('[name=status]').selectOption('published');
        await submit(admin, 'form[action$="/admin/products/save"] button[type=submit]', '/admin/products');
        const edit = admin.locator(`tr:has-text("Product ${unique}") a[href*="products/edit"]`);
        const editUrl = await edit.getAttribute('href');
        for (const path of ['/shop', '/shop/' + slug('product')]) {
            await go(author.page, path);
            await author.page.locator('img[alt="Product cover alt"]').waitFor();
        }
        await go(admin, editUrl);
        assert.equal(await admin.locator('[name=image_alt]').inputValue(), 'Product cover alt');
        await admin.locator('[name=image_remove]').check();
        await submit(admin, 'form[action$="/admin/products/save"] button[type=submit]', '/admin/products');
        await go(author.page, '/shop/' + slug('product'));
        await author.page.locator('img[src$="/assets/default-product.png"]').waitFor();
    });

    await pass('Bank exercise and Persian first-grade memory emit separate, real attempt data', async () => {
        await go(author.page, '/games/bank-tamrin-hamkaran');
        const bank = author.page.frameLocator('[data-game-frame]');
        const first = bank.locator('a[data-learning-exercise][href^=grade]').first();
        const bankKey = await first.getAttribute('data-learning-exercise');
        const bankStart = await step(author.page, () => first.click());
        assert.equal(bankStart.body.exercise, bankKey);
        await go(author.page, '/games/bank-tamrin-hamkaran');
        const antonyms = bank.getByRole('link', { name: 'شروع تمرین' }).and(bank.locator('a[href$="antonyms.html"]'));
        const antonymStart = await step(author.page, () => antonyms.click());
        assert.notEqual(antonymStart.body.exercise, bankKey);
        const firstWord = bank.locator('#left-column .word-item').first();
        const opposite = await firstWord.getAttribute('data-opposite');
        const match = bank.locator(`#right-column .word-item[data-word="${opposite}"]`);
        const bankResult = await step(author.page, async () => {
            await firstWord.evaluate((word) => word.dispatchEvent(new DragEvent('dragstart', {
                bubbles: true, dataTransfer: new DataTransfer(),
            })));
            await match.evaluate((word) => word.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true })));
        }, 'progress');
        assert.equal(bankResult.body.correct, 1);
        await go(author.page, '/games/tamrin-farsi-aval');
        const farsi = author.page.frameLocator('[data-game-frame]');
        await farsi.locator('.lesson-title').first().click();
        const farsiStart = await step(author.page, () => farsi.locator('[data-lesson="dars-1"][data-activity=memory]').click());
        assert.equal(farsiStart.body.exercise, 'dars-1:memory');
        const word = await farsi.locator('.memory-card').first().getAttribute('data-word');
        const cards = farsi.locator(`.memory-card[data-word="${word}"]`);
        await cards.first().click();
        const result = await step(author.page, () => cards.last().click(), 'progress');
        assert.equal(result.body.correct, 1);
    });

    await pass('Age of Persia launches in the isolated frame and starts an attempt', async () => {
        await go(author.page, '/games/age-of-persia');
        const result = await step(author.page, () => author.page.locator('[data-play-game]').click());
        assert.equal(result.body.exercise, 'game');
        const age = author.page.frameLocator('[data-game-frame]');
        await age.locator('#map [data-cell]').first().waitFor({ state: 'attached' });
        const close = age.locator('dialog[open] #close');
        if (await close.isVisible()) await close.click();
        const turn = await step(author.page, () => age.locator('#end-turn').click(), 'progress');
        assert.match(turn.body.milestone, /^نوبت /);
    });

    await pass('Reports cover incomplete, completed, and unreported scores and reject other users', async () => {
        await go(author.page, '/dashboard/progress');
        const incomplete = author.page.locator('tr').filter({ hasText: 'zip ' + unique });
        assert.equal(await incomplete.locator('td').nth(3).innerText(), '۱');
        await author.page.getByRole('cell', { name: 'تکمیل‌شده', exact: true }).first().waitFor();
        await author.page.getByRole('cell', { name: 'ثبت نشده', exact: true }).first().waitFor();
        await go(other.page, '/dashboard/progress?user=1');
        assert.doesNotMatch(await other.page.locator('main').innerText(), new RegExp('html ' + unique));
        const reject = await go(other.page, '/admin/progress');
        assert.equal(reject.status(), 403);
        await go(admin, '/admin/progress?collection=tamrin-farsi-aval&exercise=dars-1%3Amemory');
        await admin.getByRole('cell', { name: /فلش|حافظه/ }).first().waitFor();
        assert.equal(await admin.locator('tbody td').filter({ hasText: 'html ' + unique }).count(), 0);
    });
    console.log(`${checks.length} workflow checks passed`);
} finally {
    await browser.close();
    await rm(dir, { recursive: true, force: true });
}
