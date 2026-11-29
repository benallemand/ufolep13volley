// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * E2E — Formulaire de contact (issue #526).
 *
 * Le message part du site vers contact@, avec l'adresse du visiteur en
 * Reply-To. L'envoi réel dépend de l'environnement : on vérifie la ligne de la
 * table `emails` (helper contact_setup.php).
 */
test.describe('Issue #526 — formulaire de contact', () => {
    test.beforeEach(async ({ request }) => {
        await request.get('/e2e/helpers/contact_setup.php?action=teardown');
    });

    test.afterEach(async ({ request }) => {
        await request.get('/e2e/helpers/contact_setup.php?action=teardown');
    });

    test('le menu mène au formulaire, et le message part vers la commission', async ({ page, request }) => {
        await page.goto('/pages/home.html#/home');
        // le menu pointe vers le formulaire, plus vers mailto:
        await expect(page.getByTestId('nav-contact').first()).toHaveAttribute('href', /#\/contact$/);
        await page.goto('/pages/home.html#/contact');
        await expect(page.getByTestId('contact-page')).toBeVisible();
        await expect(page.locator('a[href^="mailto:contact@"]')).toHaveCount(0);

        const form = page.getByTestId('contact-page');
        await form.locator('input[name="name"]').fill('Philippe E2E');
        await form.locator('input[name="email"]').fill('philippe@e2e526.test');
        await form.locator('input[name="subject"]').fill('Validation de la fiche équipe');
        await form.locator('textarea[name="message"]').fill("Bonjour,\nles fiches de nos joueuses ne sont pas validées.");
        // un humain met plus de quelques secondes à remplir le formulaire
        await page.waitForTimeout(3500);
        await page.screenshot({ path: 'test-results/issue-526/formulaire.png', fullPage: true });

        const [response] = await Promise.all([
            page.waitForResponse((r) => r.url().includes('/emails/send_contact_message')),
            page.getByTestId('contact-submit').click(),
        ]);
        expect(response.status(), await response.text()).toBe(200);
        await expect(page.getByTestId('contact-success')).toContainText('philippe@e2e526.test');
        await page.screenshot({ path: 'test-results/issue-526/envoye.png', fullPage: true });

        const { email } = await (await request.get('/e2e/helpers/contact_setup.php?action=last')).json();
        expect(email).not.toBeNull();
        expect(email.to_email).toBe('contact@ufolep13volley.org');
        expect(email.reply_to).toBe('philippe@e2e526.test');
        expect(email.subject).toBe('[contact] Validation de la fiche équipe');
        expect(email.body).toContain('Philippe E2E');
        expect(['DONE', 'ERROR']).toContain(email.sending_status);
    });

    test('un envoi trop rapide est refusé avec un message clair', async ({ page, request }) => {
        await page.goto('/pages/home.html#/contact');
        const form = page.getByTestId('contact-page');
        await form.locator('input[name="name"]').fill('Robot E2E');
        await form.locator('input[name="email"]').fill('robot@e2e526.test');
        await form.locator('input[name="subject"]').fill('Spam');
        await form.locator('textarea[name="message"]').fill('Un message envoyé bien trop vite.');
        await page.getByTestId('contact-submit').click();

        await expect(page.getByTestId('contact-error')).toContainText('trop vite');
        const { email } = await (await request.get('/e2e/helpers/contact_setup.php?action=last')).json();
        expect(email).toBeNull();
    });
});
