// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * Issue #477 — sur la page publique d'une division, un match soumis à une
 * sanction l'affiche, avec l'équipe et la raison : « sanction possible » tant
 * que la commission n'a pas décidé, « sanction appliquée » ensuite. Une
 * sanction levée disparaît.
 *
 * Setup : `sanctions_setup.php` (match fictif `E2E475`, deux sanctions
 * constatées, une par équipe).
 */
test.describe('Issue #477 — sanctions sur les listes de matchs', () => {
    let setup;

    test.beforeEach(async ({ request }) => {
        setup = await (await request.get('/e2e/helpers/sanctions_setup.php')).json();
        expect(setup.error, `Setup failed: ${setup.error}`).toBeUndefined();
    });

    test.afterEach(async ({ request }) => {
        await request.get('/e2e/helpers/sanctions_setup.php?teardown=1');
    });

    test('le match affiche la sanction possible et sa raison', async ({ page }) => {
        await page.goto(`/pages/home.html#/divisions/m/${setup.division}`);
        const row = page.locator('tr', { hasText: 'E2E475' });
        await expect(row).toBeVisible({ timeout: 15000 });
        // Issue #531 : une seule icône pour le match, la raison en infobulle,
        // jamais la sanction envisagée (la commission décide en fin de saison).
        const sanction = row.getByTestId('match-sanction');
        await expect(sanction).toHaveCount(1);
        await expect(sanction).toHaveAttribute('data-tip', /pourra être sanctionné/);
        await expect(sanction).toHaveAttribute('data-tip', /en fin de saison/);
        await expect(sanction).toHaveAttribute('data-tip', /Feuille de match non signée/);
        await expect(sanction).toHaveAttribute('data-tip', new RegExp(setup.detail.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
        expect(await sanction.getAttribute('data-tip')).not.toMatch(/point|envisagée/);
        await expect(row).not.toContainText('Sanction envisagée');
        // Au toucher, l'infobulle s'ouvre
        await sanction.click();
        await expect(sanction).toHaveClass(/tooltip-open/);
        await row.scrollIntoViewIfNeeded();
        await page.screenshot({ path: 'test-results/issue-477/division.png' });
    });
});
