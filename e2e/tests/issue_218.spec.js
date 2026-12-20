// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Menu Coupes (issue #218, revu avec la refonte du menu)
 *
 * Les quatre sous-menus repliables de #218 sont devenus un panneau à une
 * colonne par coupe : Tirage, Qualifiés, Phases finales, puis les poules en
 * grille de numéros compacts. Les deux coupes sont toujours listées, même
 * avant la création des poules.
 */

async function openCoupes(page) {
    await page.goto('/');
    const coupes = page.getByTestId('nav-coupes');
    await coupes.locator('[role="button"]').click();
    return coupes.locator('.dropdown-content');
}

test.describe('Issue #218 — Menu Coupes', () => {
    test('une colonne par coupe, avec tirage, qualifiés et phases finales', async ({ page }) => {
        const panel = await openCoupes(page);

        const isoardi = panel.locator('[data-cup="c"]');
        const kh = panel.locator('[data-cup="kh"]');
        await expect(isoardi).toBeVisible();
        await expect(kh).toBeVisible();

        await expect(isoardi.getByRole('link', { name: 'Tirage' })).toHaveAttribute('href', /#\/cup-draw\/m$/);
        await expect(kh.getByRole('link', { name: 'Tirage' })).toHaveAttribute('href', /#\/cup-draw-kh$/);
        await expect(isoardi.getByRole('link', { name: 'Qualifiés' })).toHaveAttribute('href', /#\/rank_for_cup\/c$/);
        await expect(kh.getByRole('link', { name: 'Phases finales' })).toHaveAttribute('href', /#\/finals\/kf$/);

        await page.screenshot({ path: 'test-results/issue-218/menu_coupes.png', fullPage: false });
    });

    /**
     * Les poules ne s'affichent que si les coupes ont des divisions. C'est le
     * cas de la base de développement, pas du jeu fictif de la CI, qui ne
     * peuple que les trois championnats (issue #316) : on saute alors.
     */
    test('les poules sont des numéros compacts en grille', async ({ page, request }) => {
        const res = await request.get('/rest/action.php/rank/getDivisions');
        const divisions = res.ok() ? await res.json().catch(() => []) : [];
        const cupDivisions = (Array.isArray(divisions) ? divisions : [])
            .filter((d) => ['c', 'kh'].includes(d.code_competition));
        test.skip(
            cupDivisions.length === 0,
            "Aucune poule dans les coupes : le jeu de données ne peuple que les "
            + 'championnats (voir #316).'
        );

        const panel = await openCoupes(page);
        const grid = panel.getByTestId('nav-cup-pools').first();
        await expect(grid).toBeVisible();

        const buttons = grid.locator('.btn-xs');
        expect(await buttons.count()).toBeGreaterThan(0);
        // un numéro seul, pas « Coupe Isoardi — poule 1 »
        const firstBtnText = await buttons.first().textContent();
        expect(firstBtnText?.trim().length).toBeLessThan(5);
    });
});
