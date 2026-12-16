// F27-S03, S04, S09 : modération au clavier, confirmation, focus rendu à la liste, aucun débordement à 390 px comme au bureau.
// L'API est simulée : le parcours ne dépend ni d'un compte ni des données de la base de développement.
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

const jeu = { id: 10, name: 'Un jeu au titre particulièrement long, avec son extension', year: 2017 };
const proposition = (id: number, code: string, current: object | null) => ({
  id, code, current, game: jeu, createdAt: '2026-12-16T10:00:00+00:00', author: 'une.adresse.vraiment.tres.longue@example.test',
});

async function simuler(page: Page) {
  let file = [
    proposition(1, '3760267990656', { id: 12, name: 'Ancien jeu', year: 1995 }),
    proposition(2, '3770000010510', null),
  ];
  await page.addInitScript(() => localStorage.setItem('aqoj_token', 'x.y.z'));
  await page.route('**/api/**', (route) => {
    const url = new URL(route.request().url());
    const chemin = url.pathname;
    if (chemin === '/api/auth/me') return route.fulfill({ json: { id: 1, email: 'e2e@example.test', isAdmin: true } });
    if (chemin === '/api/admin/stats') return route.fulfill({ json: { barcodes: { pending: file.length }, mappings: { unmapped_bgg_mechanics: 0 }, themes: { unmapped_bgg_categories: 0 } } });
    if (chemin === '/api/admin/barcodes') return route.fulfill({ json: { items: file, total: file.length, pageSize: 20 } });
    if (chemin === '/api/admin/barcodes/proposals/1/approve') {
      file = file.filter((p) => p.id !== 1);
      return route.fulfill({ json: { ok: true } });
    }
    if (chemin === '/api/admin/barcodes/proposals/2') {
      file = [];
      return route.fulfill({ status: 404, json: { error: 'Cette proposition a déjà été traitée.' } });
    }
    if (chemin === '/api/admin/barcodes/links') {
      return route.fulfill({ json: { items: [{ code: '3760267990656', source: 'admin', game: jeu }], total: 1, pageSize: 20 } });
    }
    return route.fulfill({ json: {} });
  });
}

const debordement = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

test('F27 codes-barres : modération au clavier', async ({ page }) => {
  await simuler(page);
  await page.goto('/admin/codes-barres');

  const valider = page.getByRole('button', { name: /^Valider\s*: 3760267990656/ });
  await expect(valider).toBeVisible();
  await page.getByRole('searchbox', { name: /Rechercher un lien/ }).fill('3760');
  await page.getByRole('button', { name: /^Changer le jeu/ }).press('Enter');
  await expect(page.getByRole('searchbox', { name: 'Nouveau jeu' })).toBeVisible();
  expect(await debordement(page), 'défilement horizontal').toBeLessThanOrEqual(0);
  for (const bouton of await page.getByRole('main').getByRole('button').all()) {
    // Arrondi au pixel : une mise en page fractionnaire rend 43,99997 pour une cible de 44 px.
    expect(Math.round((await bouton.boundingBox())?.height ?? 0), await bouton.innerText()).toBeGreaterThanOrEqual(44);
  }
  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).include('main').analyze();
  expect(axe.violations.map((v) => v.id)).toEqual([]);

  page.once('dialog', (dialog) => {
    expect(dialog.message()).toContain('Ancien jeu');
    void dialog.accept();
  });
  await valider.press('Enter');
  const liste = page.getByRole('group', { name: 'File des propositions' });
  await expect(liste).toBeFocused();
  await expect(valider).toHaveCount(0);

  await page.getByRole('button', { name: /^Refuser/ }).press('Enter');
  await expect(page.getByRole('alert')).toContainText('déjà été traitée');
  await expect(page.getByText('Aucune proposition en attente.')).toBeVisible();
  await expect(liste).toBeFocused();
});
