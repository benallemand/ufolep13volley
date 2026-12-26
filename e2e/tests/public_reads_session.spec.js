// @ts-check
const http = require('http');
const { test, expect } = require('@playwright/test');

/**
 * E2E — une lecture publique ne pose jamais de cookie de session.
 *
 * La home lance ses appels en parallèle. Chacun renvoyait un `PHPSESSID`, le
 * sien ou celui reçu : une réponse arrivée après la connexion écrasait le
 * cookie du compte, et l'utilisateur se retrouvait déconnecté (nightly du 21
 * au 26/12/2026, écrans d'administration renvoyés vers la connexion).
 */

/**
 * Relais vers le site, qui retient la réponse d'un appel jusqu'à `release()`.
 * `page.route` ne convient pas : ses réponses rejouées ne posent pas les cookies.
 */
async function delayingProxy(baseURL, heldPath) {
    const target = new URL(baseURL);
    let release, arrived;
    const released = new Promise((resolve) => { release = resolve; });
    const held = new Promise((resolve) => { arrived = resolve; });
    const server = http.createServer((req, res) => {
        req.pipe(http.request({
            host: target.hostname, port: target.port || 80, method: req.method, path: req.url,
            headers: { ...req.headers, host: target.host },
        }, async (upstream) => {
            if (String(req.url).includes(heldPath)) {
                arrived();
                await released;
            }
            res.writeHead(upstream.statusCode || 500, upstream.headers);
            upstream.pipe(res);
        }));
    });
    await new Promise((resolve) => { server.listen(0, '127.0.0.1', () => resolve(null)); });
    const { port } = /** @type {import('net').AddressInfo} */ (server.address());
    return { url: `http://127.0.0.1:${port}`, held, release, close: () => { server.closeAllConnections(); server.close(); } };
}

const PUBLIC_READS = [
    '/session_user.php',
    '/rest/action.php/news/getLastNews',
    '/rest/action.php/rank/getDivisions',
    '/rest/action.php/matchmgr/getMatchesOfTheDay',
    '/rest/action.php/matchmgr/getLastResultsSummary',
    '/rest/action.php/matchmgr/getWeekMatches',
    '/rest/action.php/calendarevents/getCalendarEvents',
    '/rest/action.php/register/getPublicRegistrations',
];

test.describe('Lectures publiques et session', () => {
    for (const [label, headers] of [
        ['sans cookie', {}],
        ['avec un cookie de session expirée', { Cookie: 'PHPSESSID=e2eexpiree00000000000000000' }],
    ]) {
        test(`aucun cookie de session posé, ${label}`, async ({ playwright, baseURL }) => {
            const context = await playwright.request.newContext({ baseURL, extraHTTPHeaders: headers });
            for (const url of PUBLIC_READS) {
                const response = await context.get(url);
                expect(response.status(), url).toBe(200);
                const cookies = response.headersArray()
                    .filter((h) => h.name.toLowerCase() === 'set-cookie' && h.value.startsWith('PHPSESSID='));
                expect(cookies, url).toEqual([]);
            }
            await context.dispose();
        });
    }

    test('une réponse tardive de la home n\'écrase pas la session ouverte entre-temps', async ({ page, request, baseURL }) => {
        const proxy = await delayingProxy(String(baseURL), '/matchmgr/getWeekMatches');
        try {
            // visiteur dont le navigateur porte déjà un identifiant de session
            await page.context().addCookies([{ name: 'PHPSESSID', value: 'e2eancienne0000000000000000', url: proxy.url }]);
            const late = page.waitForResponse('**/matchmgr/getWeekMatches');
            await page.goto(proxy.url + '/pages/home.html', { waitUntil: 'commit' });
            await proxy.held;

            // connexion pendant que l'appel est en cours, puis la réponse arrive
            const { session_id } = await (await request.get('/e2e/helpers/admin_session.php')).json();
            await page.context().addCookies([{ name: 'PHPSESSID', value: session_id, url: proxy.url }]);
            proxy.release();
            await (await late).finished();

            const cookies = await page.context().cookies(proxy.url);
            expect(cookies.find((c) => c.name === 'PHPSESSID')?.value).toBe(session_id);
        } finally {
            proxy.release();
            proxy.close();
        }
    });
});
