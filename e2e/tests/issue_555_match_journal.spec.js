// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Journal du match (issue #555) : la commission voit qui a fait quoi et
 * quand sur la page du match ; une équipe ne le voit pas.
 *
 * Helper : e2e/helpers/match_flow_setup.php (#490), `action=admin` pour la
 * commission.
 */
const HELPER = '/e2e/helpers/match_flow_setup.php';
const shot = (page, name) => page.screenshot({ path: `test-results/issue-555/${name}.png`, fullPage: true });

test.describe('Issue #555 — journal du match', () => {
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
    const openPage = async (page) => {
        await page.goto(`/match.html?id_match=${setup.id_match}`);
        await expect(page.getByTestId('match-steps')).toBeVisible({ timeout: 15000 });
        await expect(page.locator('div.fixed .loading-spinner')).toHaveCount(0, { timeout: 20000 });
    };

    test('une action d\'équipe apparaît au journal de la commission', async ({ page }) => {
        test.setTimeout(90000);
        const { teams } = setup;

        // 1. L'équipe à l'extérieur demande un report ; elle ne voit pas de journal
        await session(page, 'action=as&side=ext');
        await openPage(page);
        await expect(page.getByTestId('match-journal-section')).toHaveCount(0);
        const section = page.getByTestId('other-actions');
        await section.locator('summary').click();
        page.on('dialog', dialog => dialog.type() === 'prompt' ? dialog.accept('Gymnase fermé') : dialog.accept());
        const asked = page.waitForResponse(r => r.url().includes('/matchmgr/askForReport') && r.request().method() === 'POST');
        await section.getByRole('button', { name: 'Demander un report' }).click();
        expect((await asked).ok()).toBe(true);
        await expect(page.locator('div.fixed .loading-spinner')).toHaveCount(0, { timeout: 20000 });

        // 2. La commission ouvre le journal : l'action, l'heure, l'équipe
        await session(page, 'action=admin');
        await openPage(page);
        const journal = page.getByTestId('match-journal-section');
        await expect(journal).toBeVisible();
        await journal.locator('summary').click();
        const report = journal.locator('[data-testid="journal-event"][data-type="report"]');
        await expect(report).toHaveCount(1);
        await expect(report).toContainText(`Report demandé par ${teams.ext}`);
        await expect(report).toContainText('Gymnase fermé');
        await expect(report).toContainText(`Équipe ${teams.ext}`);
        await expect(report.locator('span.tabular-nums')).toHaveText(/^\d{2}:\d{2}:\d{2}$/);
        await shot(page, 'journal-commission');
    });
});
