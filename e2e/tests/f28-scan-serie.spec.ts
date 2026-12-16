// F28-S01 à S06 : scan en série depuis « Construire ma ludothèque » (vrai décodeur, caméra simulée, API simulée),
// 390 px comme au bureau.
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { coupees, filmer, montrer, suivreFlux } from '../support/camera';

const AZUL = '3760267990656';
const POSSEDE = '3770000010510';
const INCONNU = '4006381333931';
const jeux: Record<string, { id: number; name: string; yearPublished: number; imageUrl: null; isExpansion: boolean; owned: boolean }> = {
  [AZUL]: { id: 7, name: 'Azul', yearPublished: 2017, imageUrl: null, isExpansion: false, owned: false },
  [POSSEDE]: { id: 8, name: 'Un jeu au titre particulièrement long, avec son extension', yearPublished: 2000, imageUrl: null, isExpansion: false, owned: true },
};

async function preparer(page: Page, { ajout = 201 } = {}) {
  const etat = { ajouts: [] as number[], propositions: [] as number[], lectures: [] as string[] };
  await page.addInitScript(() => localStorage.setItem('aqoj_token', 'x.y.z'));
  await suivreFlux(page);
  await page.route('**/api/**', (route) => {
    const chemin = new URL(route.request().url()).pathname;
    if (chemin === '/api/auth/me') return route.fulfill({ json: { id: 1, email: 'e2e@example.test' } });
    if (chemin === '/api/library/suggestions') return route.fulfill({ json: { items: [], page: 1, hasMore: false, ownedCount: 1 } });
    const code = chemin.match(/^\/api\/barcodes\/(\d+)$/)?.[1];
    if (code) {
      etat.lectures.push(code);
      return jeux[code]
        ? route.fulfill({ json: { barcode: code, game: jeux[code] } })
        : route.fulfill({ status: 404, json: { error: 'Boîte inconnue.', barcode: code } });
    }
    if (/^\/api\/barcodes\/\d+\/proposals$/.test(chemin)) {
      etat.propositions.push(route.request().postDataJSON().gameId);
      return route.fulfill({ status: 204 });
    }
    const id = chemin.match(/^\/api\/library\/(\d+)$/)?.[1];
    if (id && route.request().method() === 'PUT') {
      etat.ajouts.push(Number(id));
      return route.fulfill(ajout < 300 ? { status: ajout, json: { owned: true } } : { status: ajout, json: { error: 'Trop de modifications.' } });
    }
    if (chemin === '/api/games/search') return route.fulfill({ json: [{ id: 9, name: 'Carcassonne', owned: false }] });
    if (chemin === '/api/reference-games') return route.fulfill({ json: [] });
    return route.fulfill({ status: 404, json: { error: 'Introuvable.' } });
  });
  return etat;
}

const boites = (page: Page) => page.getByRole('list', { name: 'Boîtes scannées' });

async function ouvrirCamera(page: Page) {
  await page.goto('/ludotheque/construire');
  await page.getByRole('button', { name: 'Scanner mes boîtes' }).click();
  await page.getByRole('button', { name: 'Activer la caméra' }).click();
  await expect(page.getByRole('button', { name: 'Couper la caméra' })).toBeVisible();
}

test('F28-S01, S02, S03, S05 : trois boîtes à la suite, caméra ouverte une seule fois', async ({ page }) => {
  const etat = await preparer(page);
  await filmer(page, AZUL);
  await ouvrirCamera(page);

  const annonce = page.getByRole('main').getByRole('status').filter({ hasText: /:/ });
  await expect(annonce).toHaveText('Azul : touchez « Je l’ai » pour l’ajouter.', { timeout: 15_000 });
  expect(etat.ajouts).toEqual([]);
  await boites(page).getByRole('button', { name: 'Je l’ai' }).click();
  await expect(page.getByText('2 jeux dans ma ludothèque')).toHaveCount(2);
  // La boîte reste devant l'objectif au-delà du délai : ni nouvelle lecture ni seconde entrée.
  await page.waitForFunction((debut) => Date.now() - debut > 3500, await page.evaluate(() => Date.now()));
  expect(etat.lectures).toEqual([AZUL]);
  await expect(boites(page).getByRole('listitem')).toHaveCount(1);

  await montrer(page, POSSEDE);
  await expect(annonce).toHaveText(/déjà dans votre ludothèque\.$/);
  await expect(boites(page).getByRole('listitem')).toHaveCount(2);

  await montrer(page, INCONNU);
  await page.getByRole('searchbox', { name: `Quel est ce jeu ? (code ${INCONNU})` }).fill('carc');
  await page.getByRole('button', { name: /Carcassonne/ }).click();
  await boites(page).getByRole('listitem').filter({ hasText: 'Carcassonne' }).getByRole('button', { name: 'Je l’ai' }).click();
  await expect(page.getByText('3 jeux dans ma ludothèque')).toHaveCount(2);
  expect(etat.propositions).toEqual([9]);
  expect(etat.ajouts).toEqual([7, 9]);
  expect(await coupees(page)).toEqual(['live']);
  await expect(page).toHaveURL(/\/ludotheque\/construire$/);

  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'défilement horizontal').toBeLessThanOrEqual(0);
  for (const cible of await page.getByRole('main').locator('button, input').all()) {
    // Arrondi au pixel : une mise en page fractionnaire rend 43,99997 pour une cible de 44 px.
    expect(Math.round((await cible.boundingBox())?.height ?? 0), await cible.evaluate((e) => e.outerHTML.slice(0, 80))).toBeGreaterThanOrEqual(44);
  }
  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).include('main').analyze();
  expect(axe.violations.map((v) => v.id)).toEqual([]);
  await page.screenshot({ path: `test-results/f28-${test.info().project.name}.png`, fullPage: true });

  await page.getByRole('button', { name: 'Fermer le scanner' }).click();
  expect(await coupees(page)).toEqual(['ended']);
});

test('F28-S04 et S06 : saisie des chiffres seule, ajout refusé', async ({ page }) => {
  const etat = await preparer(page, { ajout: 429 });
  await page.goto('/ludotheque/construire');
  await page.getByRole('button', { name: 'Scanner mes boîtes' }).click();
  await page.getByRole('textbox', { name: /Saisir les chiffres/ }).fill(AZUL);
  await page.getByRole('textbox', { name: /Saisir les chiffres/ }).press('Enter');

  const ajouter = boites(page).getByRole('button', { name: 'Je l’ai' });
  await ajouter.click();
  await expect(page.getByRole('alert')).toContainText('Trop de modifications');
  await expect(ajouter).toHaveAttribute('aria-pressed', 'false');
  await expect(page.getByText('1 jeu dans ma ludothèque')).toHaveCount(2);
  expect(etat.ajouts).toEqual([7]);
});
