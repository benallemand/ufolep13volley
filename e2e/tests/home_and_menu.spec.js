// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Nouvelle page d'accueil et menu selon le profil.
 *
 *  - visiteur : « En ce moment », accès rapides, matchs en onglets, frise
 *    resserrée sur trois mois ; à droite du menu, seulement « Connexion » ;
 *  - responsable de club : un bouton de compte remplace Connexion, et
 *    regroupe « Inscrire une équipe », l'espace et la déconnexion.
 *
 * Le compte de club vient du helper des inscriptions (#542).
 */
let setupData;

test.describe('Accueil et menu', () => {
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(async ({ request }) => {
        const response = await request.get('/e2e/helpers/registrations_setup.php');
        setupData = await response.json();
        expect(setupData.login, JSON.stringify(setupData)).toBeTruthy();
    });

    test.afterAll(async ({ request }) => {
        await request.get('/e2e/helpers/registrations_teardown.php');
    });

    test('visiteur : accueil et Connexion seule à droite', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/pages/home.html#/home');

        const shortcuts = page.getByTestId('home-shortcuts');
        await expect(shortcuts.getByRole('link')).toHaveCount(6);
        await expect(shortcuts.getByRole('link', { name: /Contact/ })).toHaveAttribute('href', /#\/contact$/);

        const matches = page.getByTestId('home-matches');
        await expect(matches.getByTestId('home-matches-tab-last')).toBeVisible();
        await matches.getByTestId('home-matches-tab-week').click();
        await expect(matches.getByRole('link', { name: /Tous les matchs de la semaine/ })).toBeVisible();

        // frise resserrée, puis saison entière à la demande
        const toggle = page.getByTestId('timeline-toggle');
        await expect(toggle).toHaveText('Toute la saison');
        await toggle.click();
        await expect(toggle).toHaveText('Les trois prochains mois');

        await expect(page.getByTestId('navbar-login')).toBeVisible();
        await expect(page.getByTestId('account-menu')).toHaveCount(0);

        // rubriques communes : Infos en trois groupes, sans débordement horizontal
        await page.getByTestId('nav-infos').locator('[role="button"]').click();
        await expect(page.getByTestId('nav-contact')).toBeVisible();
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(0);

        await page.screenshot({ path: 'test-results/home-and-menu/visiteur.png', fullPage: true });
    });

    test('responsable de club : un bouton de compte regroupe ses actions', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/pages/home.html#/login');
        await page.fill('input[name="login"]', setupData.login);
        await page.fill('input[name="password"]', setupData.password);
        await Promise.all([
            page.waitForURL(/\/pages\/home\.html(?!#\/login)/),
            page.click('form button[type="submit"]'),
        ]);

        await expect(page.getByTestId('navbar-login')).toHaveCount(0);
        const account = page.getByTestId('account-menu');
        await expect(account).toBeVisible();
        await account.getByTestId('account-menu-button').click();
        await expect(account.getByTestId('navbar-register')).toBeVisible();
        await expect(account.getByRole('link', { name: /Inscriptions du club/ })).toHaveAttribute('href', /my_page\.html#\/club_registrations$/);
        await expect(account.getByTestId('navbar-logout')).toBeVisible();
        await expect(account.getByTestId('navbar-admin')).toHaveCount(0);

        await page.screenshot({ path: 'test-results/home-and-menu/compte-club.png' });

        // même bouton dans l'espace personnel
        await page.goto('/pages/my_page.html#/club_registrations');
        await expect(page.getByTestId('account-menu')).toBeVisible({ timeout: 20000 });
    });
});
