// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * Issue #542 — inscription : créneau de réception obligatoire et complet,
 * ajout d'un gymnase par le club (recensement Data ES ou saisie), et barre de
 * navigation (Connexion en avant, « Inscrire une équipe » pour les seuls
 * responsables de club connectés).
 *
 * Le recensement des équipements sportifs est une API publique externe : ses
 * réponses sont simulées (équipement fictif), le parcours ne dépend pas du réseau.
 */

let setupData;

const DATA_ES_RECORD = {
    equip_numero: 'E999I999990001',
    equip_nom: 'GYMNASE',
    inst_nom: 'COMPLEXE SPORTIF E2E NOUVEAU',
    inst_adresse: '2 AV DES ESSAIS',
    inst_cp: '99542',
    new_name: 'E2E Regville',
    equip_coordonnees: { lat: 1.5, lon: 2.5 },
};

async function loginAsClubLeader(page) {
    await page.goto('/pages/home.html#/login');
    await page.fill('input[name="login"]', setupData.login);
    await page.fill('input[name="password"]', setupData.password);
    await Promise.all([
        page.waitForURL(/\/pages\/home\.html(?!#\/login)/),
        page.click('form button[type="submit"]'),
    ]);
    await page.waitForLoadState('networkidle');
}

async function fillNewTeam(page) {
    await page.goto('/pages/my_page.html#/club_registrations');
    await page.selectOption('#id_competition', String(setupData.id_competition));
    await page.check('input[type="radio"][value="new"]');
    await page.fill('#new_team_name', 'E2E Reg Team 542');
    // responsable pressenti choisi parmi les joueurs du club
    const search = page.getByTestId('leader-search');
    await search.locator('input').fill('regleader');
    await search.getByText('Marie REGLEADER').click();
    await expect(page.locator('input[placeholder="Nom"]')).toHaveValue('REGLEADER');
    await expect(page.locator('input[placeholder="Prénom"]')).toHaveValue('Marie');
    await expect(page.locator('input[placeholder="Email"]')).toHaveValue('e2e_reg_marie@ufolep.test');
    await expect(page.locator('input[placeholder="Téléphone"]')).toHaveValue('0611111111');
}

test.describe.configure({ mode: 'serial' });

test.describe('Issue #542 — créneaux et gymnases à l\'inscription', () => {
    test.beforeAll(async ({ request }) => {
        const res = await request.get('/e2e/helpers/registrations_setup.php');
        expect(res.status()).toBe(200);
        setupData = await res.json();
    });

    test.afterAll(async ({ request }) => {
        await request.get('/e2e/helpers/registrations_teardown.php');
    });

    test('visiteur : Connexion en avant, pas de bouton d\'inscription', async ({ page }) => {
        await page.goto('/pages/home.html');
        await expect(page.getByTestId('navbar-login')).toBeAttached();
        await expect(page.getByTestId('navbar-login')).toHaveClass(/btn-primary/);
        await expect(page.getByTestId('navbar-register')).toHaveCount(0);
    });

    test('responsable de club : le bouton d\'inscription apparaît', async ({ page }) => {
        await loginAsClubLeader(page);
        await expect(page.getByTestId('navbar-register')).toBeAttached();
        await expect(page.getByTestId('navbar-login')).toHaveCount(0);
    });

    test('un créneau incomplet bloque la demande', async ({ page }) => {
        await loginAsClubLeader(page);
        await fillNewTeam(page);
        const slot = page.getByTestId('timeslot-1').locator('select');
        await slot.nth(0).selectOption(String(setupData.id_gym));
        await page.click('form button[type="submit"]');
        // jour et heure obligatoires : le navigateur refuse l'envoi
        await expect(page.getByTestId('timeslot-1').locator('select:invalid')).toHaveCount(2);
        await expect(page.locator('.card', { hasText: 'E2E Reg Team 542' })).toHaveCount(0);

        // un créneau secondaire commencé devient obligatoire lui aussi
        await page.getByTestId('timeslot-2').locator('select').nth(1).selectOption('Mardi');
        await expect(page.getByTestId('timeslot-2').locator('select:invalid')).toHaveCount(2);
        await page.screenshot({ path: 'test-results/issue-542/01_creneau_incomplet.png', fullPage: true });
    });

    test('le club ajoute son gymnase depuis le recensement, puis dépose sa demande', async ({ page }) => {
        await page.route('**/equipements.sports.gouv.fr/**', (route) =>
            route.fulfill({ json: { total_count: 1, results: [DATA_ES_RECORD] } }));
        await loginAsClubLeader(page);
        await fillNewTeam(page);

        await page.getByTestId('add-gymnasium-1').click();
        const modal = page.getByTestId('gymnasium-create');
        await expect(modal).toBeVisible();

        // un gymnase déjà connu est proposé avant tout
        await modal.getByTestId('gymnasium-search').fill('E2E Reg');
        await expect(modal.getByTestId('gymnasium-known')).toContainText('E2E Reg Gym');

        // choix d'un équipement du recensement : l'adresse est remplie
        await modal.getByTestId('gymnasium-data-es').getByText('COMPLEXE SPORTIF E2E NOUVEAU').click();
        await expect(modal.getByTestId('gymnasium-nom')).toHaveValue('Complexe Sportif E2e Nouveau');
        await expect(modal.getByTestId('gymnasium-adresse')).toHaveValue('2 Av Des Essais');
        await expect(modal.getByTestId('gymnasium-code-postal')).toHaveValue('99542');
        await expect(modal.getByTestId('gymnasium-ville')).toHaveValue('E2E Regville');
        await page.screenshot({ path: 'test-results/issue-542/02_gymnase_recensement.png', fullPage: true });

        await modal.getByTestId('gymnasium-submit').click();
        await expect(modal).toHaveCount(0, { timeout: 10000 });
        const slot = page.getByTestId('timeslot-1').locator('select');
        await expect(slot.nth(0).locator('option:checked')).toHaveText(/Complexe Sportif E2e Nouveau/);

        // le même gymnase ne peut pas être ajouté une seconde fois
        await page.getByTestId('add-gymnasium-2').click();
        await modal.getByTestId('gymnasium-nom').fill('Gymnase E2E Nouveau');
        await modal.getByTestId('gymnasium-adresse').fill('2 avenue des Essais');
        await modal.getByTestId('gymnasium-code-postal').fill('99542');
        await modal.getByTestId('gymnasium-ville').fill('E2E Regville');
        await modal.getByTestId('gymnasium-submit').click();
        await expect(page.locator('.toastify', { hasText: 'Ce gymnase existe déjà' })).toBeVisible({ timeout: 10000 });
        await expect(modal).toBeVisible();
        await modal.locator('button', { hasText: 'annuler' }).click();

        await slot.nth(1).selectOption('Jeudi');
        await slot.nth(2).selectOption('21:00');
        await page.click('form button[type="submit"]');
        const card = page.locator('.card', { hasText: 'E2E Reg Team 542' });
        await expect(card.locator('.badge', { hasText: 'en attente' })).toBeVisible({ timeout: 10000 });
        await page.screenshot({ path: 'test-results/issue-542/03_demande_deposee.png', fullPage: true });
    });
});
