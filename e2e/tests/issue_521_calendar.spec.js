// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Le calendrier de l'espace responsable s'affiche (issue #521).
 *
 * @fullcalendar/vue3 7, mergé automatiquement par Dependabot avec des plugins
 * restés en 6, l'avait cassé sans qu'aucun test ne le voie : les mises à jour
 * ne sont mergées que si la campagne E2E passe, ce test garde la page.
 *
 * Setup : le match de test de #240, en vrai responsable de l'équipe à domicile.
 */
test.describe('Issue #521 — calendrier de l\'espace responsable', () => {
    test.afterEach(async ({ page }) => {
        await page.request.get('/e2e/helpers/match_actions_teardown.php');
    });

    test('le calendrier s\'affiche sans erreur', async ({ page }) => {
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        page.on('console', (message) => {
            if (message.type() === 'error') errors.push(message.text());
        });

        await page.goto('/e2e/helpers/match_actions_setup.php?role=leader');
        const setup = JSON.parse(await page.locator('body').innerText());
        if (setup.error) throw new Error(`Setup failed: ${setup.error}`);

        await page.goto('/pages/my_page.html#/calendar');
        // la grille FullCalendar est rendue (vue mois par défaut)
        await expect(page.locator('.fc').first()).toBeVisible({ timeout: 15000 });
        await expect(page.locator('.fc .fc-toolbar-title, .fc .fc-daygrid, .fc .fc-list').first()).toBeVisible();
        await page.screenshot({ path: 'test-results/issue-521/calendrier.png', fullPage: true });

        const calendarErrors = errors.filter((e) => /fullcalendar|plugin|pauseRendering|resumeRendering/i.test(e));
        expect(calendarErrors, calendarErrors.join('\n')).toEqual([]);
    });
});
