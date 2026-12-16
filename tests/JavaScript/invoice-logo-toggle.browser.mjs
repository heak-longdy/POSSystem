// Run against a headless Chromium/Brave CDP endpoint at BROWSER_DEBUG_URL (default :9242).
// Verifies real DOM, Alpine state, localStorage persistence, computed CSS visibility (screen & print), and MDI cross-tab sync.
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import http from 'node:http';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
let origin;

const server = http.createServer((req, res) => {
    const url = new URL(req.url, origin);
    if (
        url.pathname.startsWith('/admin/order/detail/') ||
        url.pathname.startsWith('/admin/remaining-amount/detail/') ||
        url.pathname === '/admin/order-bulk-print' ||
        url.pathname.startsWith('/admin/order-bulk-print/preview')
    ) {
        const source = execFileSync('php', [path.join(root, 'tests/Fixtures/invoice-logo-toggle.php'), url.href], {
            cwd: root,
            encoding: 'utf8',
        }).replaceAll('http://localhost', origin);

        res.setHeader('Content-Type', 'text/html; charset=utf-8');
        if (req.headers['x-mdi-partial']) {
            return res.end(`<!doctype html><title>Partial</title><div id="content">${source}</div>`);
        }
        return res.end(`<!doctype html><html><head><meta charset="utf-8">
            <link rel="stylesheet" href="/admin-public/css/app.css">
            <link rel="stylesheet" href="/admin-public/css/select2.min.css">
            <script src="/admin-public/js/app.js"></script>
            <script src="/admin-public/js/select2.min.js"></script>
            <script src="/admin-public/js/jqueryUi.js"></script>
            </head><body>
            <div x-data="workspaceMdi()"><div id="workspace-viewport">
            <div id="tab-pane-initial" class="workspace-tab-pane active">${source}</div>
            </div></div>
            <script>
                window.workspaceAccess = { scope: 'invoice-logo-test', dashboard: false };
                window.printCalls = 0;
                window.print = () => { window.printCalls++; window.dispatchEvent(new Event('afterprint')); };
                Alpine.start();
            </script></body></html>`);
    }

    if (url.pathname === '/file_manager/pos.png') {
        const imgPath = path.join(root, 'public/admin-public/logo/pos.png');
        res.setHeader('Content-Type', 'image/png');
        return res.end(fs.readFileSync(imgPath));
    }

    const file = path.resolve(root, 'public', '.' + url.pathname);
    if (file.startsWith(path.join(root, 'public') + path.sep) && fs.existsSync(file) && fs.statSync(file).isFile()) {
        res.setHeader('Content-Type', file.endsWith('.css') ? 'text/css' : file.endsWith('.js') ? 'text/javascript' : 'application/octet-stream');
        return res.end(fs.readFileSync(file));
    }

    res.statusCode = 404;
    res.end();
});

await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
origin = `http://127.0.0.1:${server.address().port}`;

const targets = await fetch(`${process.env.BROWSER_DEBUG_URL || 'http://127.0.0.1:9242'}/json/list`).then(r => r.json());
const ws = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));

let sequence = 0;
const pending = new Map();
const errors = [];

ws.addEventListener('message', event => {
    const message = JSON.parse(event.data);
    if (message.id) {
        const promise = pending.get(message.id);
        pending.delete(message.id);
        message.error ? promise.reject(message.error) : promise.resolve(message.result);
    }
    if (message.method === 'Runtime.exceptionThrown') {
        errors.push(message.params.exceptionDetails);
    }
});

const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    pending.set(id, { resolve, reject });
    ws.send(JSON.stringify({ id, method, params }));
});

const evaluate = async expression => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails));
    return result.result.value;
};

const waitFor = async expression => {
    for (let i = 0; i < 150; i++) {
        if (await evaluate(`Boolean(${expression})`)) return;
        await new Promise(resolve => setTimeout(resolve, 30));
    }
    assert.fail(`Timed out: ${expression}\n${JSON.stringify(errors)}`);
};

const scope = '.workspace-tab-pane.active ';

const click = async selector => {
    const point = await evaluate(`(async () => {
        await Alpine.nextTick();
        const el = document.querySelector(${JSON.stringify(scope + selector)});
        if (!el) throw Error('Missing element: ' + ${JSON.stringify(selector)});
        el.scrollIntoView({ block: 'center', behavior: 'instant' });
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        const rect = el.getBoundingClientRect();
        const x = rect.x + rect.width / 2;
        const y = rect.y + rect.height / 2;
        if (!el.contains(document.elementFromPoint(x, y))) {
            throw Error('Click intercepted: ' + ${JSON.stringify(selector)});
        }
        return { x, y };
    })()`);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', button: 'left', clickCount: 1, ...point });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', button: 'left', clickCount: 1, ...point });
    await evaluate('Alpine.nextTick()');
};

const navigate = async (route, readyExpr) => {
    await send('Page.navigate', { url: origin + route });
    await waitFor(`window.Alpine && ${readyExpr}`);
};

const logoMetrics = async (selector = '.inv-shop-logo-img') => {
    return evaluate(`Array.from(document.querySelectorAll(${JSON.stringify(scope + selector)})).map(img => ({
        display: getComputedStyle(img).display,
        width: img.getBoundingClientRect().width,
        complete: img.complete,
        naturalWidth: img.naturalWidth
    }))`);
};

try {
    await send('Runtime.enable');
    await send('Page.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

    // 1. Order Detail (with logo)
    await navigate('/admin/order/detail/1', `document.querySelector('${scope}.print-logo-toggle-btn')`);
    await evaluate('localStorage.clear()');
    await navigate('/admin/order/detail/1', `document.querySelector('${scope}.print-logo-toggle-btn') && Array.from(document.querySelectorAll('${scope}.inv-shop-logo-img')).every(i => i.complete && i.naturalWidth > 0)`);

    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn').getAttribute('aria-checked')`), 'true');
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-state').textContent.trim()`), 'Show');

    await send('Emulation.setEmulatedMedia', { media: 'print' });
    let printLogos = await logoMetrics('.print-template-1.print-lang-en .inv-shop-logo-img');
    assert.equal(printLogos.length, 1);
    assert.notEqual(printLogos[0].display, 'none', 'Logo must be visible in print by default');
    assert.ok(printLogos[0].width > 0, 'Logo must occupy width in print when shown');
    await send('Emulation.setEmulatedMedia', { media: '' });

    // Toggle to Hide
    await click('.print-logo-toggle-btn');
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn').getAttribute('aria-checked')`), 'false');
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-state').textContent.trim()`), 'Hide');
    assert.equal(await evaluate(`localStorage.getItem('pos_invoice_print_show_logo')`), '0');

    await send('Emulation.setEmulatedMedia', { media: 'print' });
    printLogos = await logoMetrics('.print-template-1.print-lang-en .inv-shop-logo-img');
    assert.equal(printLogos[0].display, 'none', 'Logo must be hidden in print when toggled off');
    assert.equal(printLogos[0].width, 0);
    await send('Emulation.setEmulatedMedia', { media: '' });

    // Reload Order Detail -> persisted Hide state remains
    await navigate('/admin/order/detail/1', `document.querySelector('${scope}.print-logo-toggle-btn')`);
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn').getAttribute('aria-checked')`), 'false');

    // 2. Order Detail (without logo) -> toggle must not appear
    await navigate('/admin/order/detail/2', `document.querySelector('${scope}#bookingDetailApp')`);
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn')`), null);

    // 3. Remaining Amount Detail (with logo) -> remembers persisted Hide, then toggles back to Show
    await navigate('/admin/remaining-amount/detail/1', `document.querySelector('${scope}.print-logo-toggle-btn') && Array.from(document.querySelectorAll('${scope}.inv-shop-logo-img')).every(i => i.complete && i.naturalWidth > 0)`);
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn').getAttribute('aria-checked')`), 'false');
    await send('Emulation.setEmulatedMedia', { media: 'print' });
    printLogos = await logoMetrics('.print-template-1.print-lang-en .inv-shop-logo-img');
    assert.equal(printLogos[0].display, 'none');
    await send('Emulation.setEmulatedMedia', { media: '' });

    await click('.print-logo-toggle-btn');
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn').getAttribute('aria-checked')`), 'true');
    assert.equal(await evaluate(`localStorage.getItem('pos_invoice_print_show_logo')`), '1');
    await send('Emulation.setEmulatedMedia', { media: 'print' });
    printLogos = await logoMetrics('.print-template-1.print-lang-en .inv-shop-logo-img');
    assert.notEqual(printLogos[0].display, 'none');
    assert.ok(printLogos[0].width > 0);
    await send('Emulation.setEmulatedMedia', { media: '' });

    // Remaining Amount Detail (without logo) -> toggle must not appear
    await navigate('/admin/remaining-amount/detail/2', `document.querySelector('${scope}#bookingDetailApp')`);
    assert.equal(await evaluate(`document.querySelector('${scope}.print-logo-toggle-btn')`), null);

    // 4. Bulk Print Index -> toggle appears only when selected orders include a shop logo & passes show_logo
    await navigate('/admin/order-bulk-print', `document.querySelector('${scope}input[data-order-id="105"]')`);
    await evaluate('sessionStorage.clear()');
    await evaluate(`window.capturedPreviewUrls = []; const origOpen = MDI.openUrlInTab.bind(MDI); MDI.openUrlInTab = (u, ...a) => { if (u.includes('/preview/')) window.capturedPreviewUrls.push(u); else origOpen(u, ...a); };`);

    // Select plain order 104 only -> logo toggle stays hidden
    await click('label.evil-shrimp-checkbox:has(input[data-order-id="104"])');
    assert.equal(await evaluate(`getComputedStyle(document.querySelector('${scope}.bulk-logo-toggle-wrap')).display`), 'none');

    // Select logo order 105 -> logo toggle appears
    await click('label.evil-shrimp-checkbox:has(input[data-order-id="105"])');
    assert.notEqual(await evaluate(`getComputedStyle(document.querySelector('${scope}.bulk-logo-toggle-wrap')).display`), 'none');
    assert.equal(await evaluate(`document.querySelector('${scope}.bulk-logo-toggle-btn').getAttribute('aria-checked')`), 'true');

    // Toggle to Hide and click Print Selected Invoices
    await click('.bulk-logo-toggle-btn');
    assert.equal(await evaluate(`document.querySelector('${scope}.bulk-logo-toggle-btn').getAttribute('aria-checked')`), 'false');
    await click('.btn-print-invoice');
    const capturedUrl = await evaluate('window.capturedPreviewUrls.at(-1)');
    const parsedUrl = new URL(capturedUrl, origin);
    assert.equal(parsedUrl.searchParams.get('document_type'), 'invoice');
    assert.equal(parsedUrl.searchParams.get('show_logo'), '0');

    // Unselect order 105 -> logo toggle hides again
    await click('label.evil-shrimp-checkbox:has(input[data-order-id="105"])');
    assert.equal(await evaluate(`getComputedStyle(document.querySelector('${scope}.bulk-logo-toggle-wrap')).display`), 'none');

    // 5. Bulk Print Preview -> show_logo=0 hides on screen & print, live toggle shows/hides immediately
    await navigate('/admin/order-bulk-print/preview/invoice?show_logo=0', `document.querySelector('${scope}.preview-logo-toggle-btn') && Alpine.$data(document.querySelector('${scope}#bulkPrintPreviewApp')).isReady`);
    assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-toggle-btn').getAttribute('aria-checked')`), 'false');
    assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-state').textContent.trim()`), 'Hide');

    let screenLogos = await logoMetrics();
    assert.equal(screenLogos.length, 2);
    assert.ok(screenLogos.every(l => l.display === 'none' && l.width === 0), 'Screen preview must hide logos when show_logo=0');

    await send('Emulation.setEmulatedMedia', { media: 'print' });
    printLogos = await logoMetrics();
    assert.ok(printLogos.every(l => l.display === 'none' && l.width === 0), 'Print media must hide logos when show_logo=0');
    await send('Emulation.setEmulatedMedia', { media: '' });

    // Toggle to Show live in Preview
    await click('.preview-logo-toggle-btn');
    assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-toggle-btn').getAttribute('aria-checked')`), 'true');
    assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-state').textContent.trim()`), 'Show');
    assert.equal(await evaluate(`localStorage.getItem('pos_invoice_print_show_logo')`), '1');
    assert.equal(new URL(await evaluate('location.href')).searchParams.get('show_logo'), '1');

    screenLogos = await logoMetrics();
    assert.ok(screenLogos.every(l => l.display !== 'none' && l.width > 0), 'Screen preview must show logos after toggling on: ' + JSON.stringify(screenLogos));

    await send('Emulation.setEmulatedMedia', { media: 'print' });
    printLogos = await logoMetrics();
    assert.ok(printLogos.every(l => l.display !== 'none' && l.width > 0), 'Print media must show logos after toggling on');
    const pdfShown = await send('Page.printToPDF', { printBackground: true, preferCSSPageSize: true });
    assert.ok(Buffer.from(pdfShown.data, 'base64').length > 0, 'PDF generation must succeed with logo shown');
    await send('Emulation.setEmulatedMedia', { media: '' });

    // Khmer localization renders properly on toggle
    await navigate('/admin/order-bulk-print/preview/invoice?locale=km&show_logo=1', `document.querySelector('${scope}.preview-logo-toggle-btn') && Alpine.$data(document.querySelector('${scope}#bulkPrintPreviewApp')).isReady`);
    assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-state').textContent.trim()`), 'បង្ហាញ');
    await click('.preview-logo-toggle-btn');
    assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-state').textContent.trim()`), 'លាក់');

    // Mobile responsive check on preview with toggle visible
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: false });
    assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, 'Mobile preview must not overflow horizontally');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

    // Preview for delivery_slip, consolidated, or invoice without logos -> no logo toggle
    for (const query of ['?type=delivery_slip', '?type=consolidated', '?type=invoice&no_logo=1']) {
        await navigate('/admin/order-bulk-print/preview/invoice' + query, `document.querySelector('${scope}#bulkPrintPreviewApp') && Alpine.$data(document.querySelector('${scope}#bulkPrintPreviewApp')).isReady`);
        assert.equal(await evaluate(`document.querySelector('${scope}.preview-logo-toggle-wrap')`), null, `Logo toggle must not render for ${query}`);
    }

    // 6. Cross-tab MDI sync between Bulk Print Index and Preview
    await evaluate(`localStorage.setItem('pos_invoice_print_show_logo', '1')`);
    await navigate('/admin/order-bulk-print', `document.querySelector('${scope}input[data-order-id="105"]')`);
    await evaluate('sessionStorage.clear()');
    await click('label.evil-shrimp-checkbox:has(input[data-order-id="105"])');
    await evaluate(`window.indexAppEl = document.querySelector('${scope}.bulk-print-wrapper'); MDI.openUrlInTab(${JSON.stringify('/admin/order-bulk-print/preview/invoice?show_logo=1')}, 'Preview Logo Sync')`);
    await waitFor(`document.querySelector('${scope}#bulkPrintPreviewApp') && Alpine.$data(document.querySelector('${scope}#bulkPrintPreviewApp')).isReady`);
    assert.equal(await evaluate('Alpine.$data(window.indexAppEl).showInvoiceLogo'), true);
    await click('.preview-logo-toggle-btn');
    assert.equal(await evaluate(`Alpine.$data(document.querySelector('${scope}#bulkPrintPreviewApp')).showInvoiceLogo`), false);
    assert.equal(await evaluate('Alpine.$data(window.indexAppEl).showInvoiceLogo'), false, 'Open MDI index tab must sync with preview logo toggle');

    assert.deepEqual(errors, [], 'No JavaScript runtime errors');
    console.log('PASS: Order Detail, Remaining Amount Detail, Bulk Print Index, Bulk Print Preview, localStorage persistence, print media CSS, mobile layout, and MDI sync verified.');
} finally {
    ws.close();
    server.close();
}
