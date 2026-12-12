// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * Issue #544 — « Se souvenir de moi » : la session disparue (cookie de session
 * supprimé, comme à la fermeture du navigateur ou au nettoyage du /tmp d'OVH),
 * le cookie de 30 jours reconnecte l'utilisateur ; la déconnexion l'oublie.
 */

let setupData;

async function login(page, remember) {
    await page.goto('/pages/home.html#/login');
    await page.fill('input[name="login"]', setupData.login);
    await page.fill('input[name="password"]', setupData.password);
    if (remember) {
        await page.getByTestId('login-remember').check();
    }
    await Promise.all([
        page.waitForURL(/\/pages\/home\.html(?!#\/login)/),
        page.click('form button[type="submit"]'),
    ]);
    await page.waitForLoadState('networkidle');
}

async function cookie(page, name) {
    return (await page.context().cookies()).find((c) => c.name === name);
}

// fermeture du navigateur / session purgée côté serveur
async function dropSession(page) {
    await page.context().clearCookies({ name: 'PHPSESSID' });
}

async function sessionLogin(page) {
    const res = await page.request.get('/session_user.php');
    return (await res.json()).login || null;
}

test.describe.configure({ mode: 'serial' });

test.describe('Issue #544 — se souvenir de moi', () => {
    test.beforeAll(async ({ request }) => {
        const res = await request.get('/e2e/helpers/registrations_setup.php');
        expect(res.status()).toBe(200);
        setupData = await res.json();
    });

    test.afterAll(async ({ request }) => {
        await request.get('/e2e/helpers/registrations_teardown.php');
    });

    test('sans la case, la session perdue déconnecte', async ({ page }) => {
        await login(page, false);
        expect(await cookie(page, 'ufolep_remember')).toBeUndefined();
        await dropSession(page);
        expect(await sessionLogin(page)).toBeNull();
    });

    test('avec la case, la session perdue est rouverte, puis la déconnexion oublie l\'appareil', async ({ page }) => {
        await login(page, true);
        const remember = await cookie(page, 'ufolep_remember');
        expect(remember, 'cookie de 30 jours posé').toBeDefined();
        expect(remember.httpOnly).toBe(true);
        expect(remember.expires * 1000).toBeGreaterThan(Date.now() + 29 * 86400 * 1000);

        await dropSession(page);
        expect(await sessionLogin(page)).toBe(setupData.login);

        // l'espace du responsable s'ouvre sans repasser par la connexion
        await dropSession(page);
        await page.goto('/pages/my_page.html#/club_registrations');
        await expect(page.locator('text=Inscriptions aux compétitions')).toBeVisible({ timeout: 15000 });
        await page.screenshot({ path: 'test-results/issue-544/01_session_rouverte.png', fullPage: true });

        await page.goto('/rest/action.php/usermanager/logout');
        await page.waitForLoadState('networkidle');
        expect(await cookie(page, 'ufolep_remember')).toBeUndefined();
        await dropSession(page);
        expect(await sessionLogin(page)).toBeNull();
    });
});
