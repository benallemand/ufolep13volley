// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Carte de match (pages/components/card/Match.js), commune à la
 * validation admin, aux listes du responsable et aux phases finales : équipes,
 * date, suivi en cinq étapes, et les actions propres à chaque écran.
 *
 * Helper : e2e/helpers/match_flow_setup.php (#490) — un match joué hier,
 * sans présents.
 */
const HELPER = '/e2e/helpers/match_flow_setup.php';
const shot = (page, name) => page.screenshot({ path: `test-results/match-card/${name}.png`, fullPage: true });

test.describe('Carte de match', () => {
    let setup = null;

    test.beforeEach(async ({ page }) => {
        await page.goto(HELPER);
        setup = JSON.parse(await page.locator('body').innerText());
        if (setup.error) throw new Error(`Setup failed: ${setup.error}`);
    });

    test.afterEach(async ({ page }) => {
        await page.request.get(`${HELPER}?action=teardown`);
        setup = null;
    });

    const session = async (page, query) => {
        const r = await page.request.get(`${HELPER}?${query}`);
        expect(r.ok(), await r.text()).toBe(true);
    };

    const checkCard = async (card) => {
        const { teams } = setup;
        await expect(card.getByTestId('match-card-team-dom')).toContainText(teams.dom);
        await expect(card.getByTestId('match-card-team-ext')).toContainText(teams.ext);
        // match d'hier, sans présents : présents manquants, la suite pas encore due
        const tracker = card.getByTestId('match-card-tracker');
        await expect(tracker.locator('[data-step="presents"] [data-state]')).toHaveAttribute('data-state', 'missing');
        await expect(tracker.locator('[data-step="fiches"] [data-state="pending"]')).toHaveCount(2);
        await expect(tracker.locator('[data-step="sondage"] [data-state]')).toHaveCount(2);
        await expect(card.locator('a[title="Page du match"]'))
            .toHaveAttribute('href', new RegExp(`match\\.html\\?id_match=${setup.id_match}$`));
    };

    test('validation admin', async ({ page }) => {
        await session(page, 'action=admin');
        await page.goto('/admin/matches.html');
        await page.getByPlaceholder('Rechercher un match...').fill(setup.code_match);
        const card = page.locator(`[data-testid="match-card"][data-code-match="${setup.code_match}"]`);
        await expect(card).toBeVisible({ timeout: 20000 });
        await checkCard(card);
        await shot(page, 'admin');
    });

    test('match joué : score, sets et suivi', async ({ page }) => {
        await session(page, 'action=played');
        await session(page, 'action=admin');
        await page.goto('/admin/matches.html');
        await page.getByPlaceholder('Rechercher un match...').fill(setup.code_match);
        const card = page.locator(`[data-testid="match-card"][data-code-match="${setup.code_match}"]`);
        await expect(card).toBeVisible({ timeout: 20000 });
        await expect(card.getByTestId('match-card-team-dom')).toContainText('3');
        await expect(card.getByTestId('match-card-team-ext')).toContainText('0');
        await expect(card.getByTestId('match-card-sets')).toHaveText(/25-20\s*25-18\s*25-22/);
        const tracker = card.getByTestId('match-card-tracker');
        await expect(tracker.locator('[data-step="fiches"] [data-state="done"]')).toHaveCount(2);
        await expect(tracker.locator('[data-step="score"] [data-state]')).toHaveAttribute('data-state', 'done');
        await expect(tracker.locator('[data-step="feuilles"] [data-state="missing"]')).toHaveCount(2);
        await expect(tracker.locator('[data-step="sondage"] [data-state="pending"]')).toHaveCount(2);
        await card.screenshot({ path: 'test-results/match-card/joue.png' });
    });

    test('matchs de l\'équipe, avec les actions de report', async ({ page }) => {
        await session(page, 'action=as&side=dom');
        await page.goto('/pages/my_page.html#/team_matchs');
        const card = page.locator(`[data-testid="match-card"][data-code-match="${setup.code_match}"]`);
        await expect(card).toBeVisible({ timeout: 20000 });
        await checkCard(card);
        await shot(page, 'responsable');
    });
});
