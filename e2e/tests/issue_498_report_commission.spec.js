// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Report : refus par la commission depuis la page du match, et
 * chronologie de la demande (issue #498), sur un écran de smartphone.
 *
 * L'équipe à l'extérieur demande un report (motif) ; la commission, qui ne
 * joue pas le match, le refuse depuis la page du match (motif) ; chacun voit
 * la chronologie : demande, puis refus, avec qui, quand et pourquoi.
 *
 * Helper : e2e/helpers/match_flow_setup.php (#490), `action=admin` pour la
 * commission.
 */
test.use({ viewport: { width: 390, height: 844 } });

const HELPER = '/e2e/helpers/match_flow_setup.php';
const shot = (page, name) => page.screenshot({ path: `test-results/issue-498/${name}.png`, fullPage: true });

test.describe('Issue #498 — report refusé par la commission, chronologie', () => {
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
    /** Les actions de report demandent le motif par prompt(), puis confirment par alert(). */
    const answerDialogs = (page, reason) => {
        page.removeAllListeners('dialog');
        page.on('dialog', dialog => dialog.type() === 'prompt' ? dialog.accept(reason) : dialog.accept());
    };
    const act = async (page, action, click) => {
        const response = page.waitForResponse(r => r.url().includes(`/matchmgr/${action}`) && r.request().method() === 'POST');
        await click();
        const r = await response;
        expect(r.ok(), await r.text()).toBe(true);
        await expect(page.locator('div.fixed .loading-spinner')).toHaveCount(0, { timeout: 20000 });
    };

    test('une équipe demande, la commission refuse, la chronologie suit', async ({ page }) => {
        test.setTimeout(120000);
        const { teams } = setup;
        const section = page.getByTestId('other-actions');
        const history = page.getByTestId('report-history');

        // 1. L'équipe à l'extérieur demande un report
        await session(page, 'action=as&side=ext');
        await openPage(page);
        await section.locator('summary').click();
        await expect(history.getByTestId('report-status')).toHaveText('Aucun report demandé.');
        answerDialogs(page, 'Gymnase fermé pour travaux');
        await act(page, 'askForReport', () => section.getByRole('button', { name: 'Demander un report' }).click());
        // demande en cours : la section s'ouvre d'elle-même
        await expect(history.getByTestId('report-status'))
            .toHaveText(`Report demandé par ${teams.ext}, en attente de la réponse de ${teams.dom}.`);
        const ask = history.locator('li[data-event="ask"]');
        await expect(ask).toContainText(`Report demandé par ${teams.ext}`);
        await expect(ask).toContainText('Gymnase fermé pour travaux');
        await expect(ask).not.toContainText('compte');
        await shot(page, '1-demande-vue-par-l-equipe');

        // 2. La commission, qui ne joue pas le match, refuse depuis la page
        await session(page, 'action=admin');
        await openPage(page);
        await expect(section).toHaveAttribute('open', '');
        const refuse = page.getByTestId('commission-refuse-report');
        await expect(refuse).toBeVisible();
        // pas les boutons des équipes
        await expect(section.getByRole('button', { name: 'Accepter le report' })).toHaveCount(0);
        await expect(ask).toContainText('compte');
        await shot(page, '2-commission-avant-refus');
        answerDialogs(page, 'Délai trop court');
        await act(page, 'refuseReport', () => refuse.click());
        await expect(history.getByTestId('report-status')).toHaveText('Report refusé par la commission.');
        const refused = history.locator('li[data-event="refuse_admin"]');
        await expect(refused).toContainText('Report refusé par la commission');
        await expect(refused).toContainText('Délai trop court');
        await expect(refuse).toHaveCount(0);
        await expect(page.getByTestId('commission-report-actions'))
            .toContainText('Aucune demande de report à refuser pour ce match.');
        await shot(page, '3-commission-apres-refus');

        // 3. L'équipe à domicile voit toute la chronologie, dans l'ordre
        await session(page, 'action=as&side=dom');
        await openPage(page);
        await section.locator('summary').click();
        await expect(history.locator('li')).toHaveCount(2);
        await expect(history.locator('li').nth(0)).toHaveAttribute('data-event', 'ask');
        await expect(history.locator('li').nth(1)).toHaveAttribute('data-event', 'refuse_admin');
        await expect(section.getByRole('button', { name: 'Accepter le report' })).toHaveCount(0);
        // rien ne déborde sur un écran de smartphone
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow).toBeLessThanOrEqual(0);
        await shot(page, '4-chronologie-vue-par-l-autre-equipe');
    });
});
