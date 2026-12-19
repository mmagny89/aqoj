// F30-S01, S02, S07, S08 : « Ma note » (fenêtre ouverte depuis la fiche d'un jeu) (API simulée), 390 px comme au bureau.
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

type Etat = { rating: number | null; source: 'member' | 'import' | null; imported: number | null };

const fiche = (e: Etat) => ({
  id: 7, name: 'Azul', nameOriginal: 'Azul', minPlayers: 2, maxPlayers: 4, playingTime: 45, complexity: 1.8, yearPublished: 2017,
  description: 'Un jeu de tuiles.', descriptionFr: null, descriptionFrPending: false, imageUrl: null, owned: false,
  audienceFamilies: [], universes: [], actionVerbs: [], expansions: [], baseGames: [], siblingExpansions: [], categories: [], mechanics: [],
  myRating: e.rating, myRatingSource: e.source, bggUserRating: e.imported,
});

// Le « serveur » : la note saisie prime, sinon l'importée (règle de F29).
async function preparer(page: Page, depart: Etat, { echec = 0 } = {}) {
  const etat = { membre: depart.source === 'member' ? depart.rating : null, imported: depart.imported, appels: [] as string[] };
  const effective = (): Etat => etat.membre != null
    ? { rating: etat.membre, source: 'member', imported: etat.imported }
    : { rating: etat.imported, source: etat.imported != null ? 'import' : null, imported: etat.imported };
  await page.addInitScript(() => localStorage.setItem('aqoj_token', 'x.y.z'));
  await page.route('**/api/**', (route) => {
    const chemin = new URL(route.request().url()).pathname;
    const methode = route.request().method();
    if (chemin === '/api/auth/me') return route.fulfill({ json: { id: 1, email: 'e2e@example.test' } });
    if (chemin === '/api/games/7/rating') {
      etat.appels.push(methode);
      if (echec) return route.fulfill({ status: echec, json: { error: 'Trop de notes enregistrées en peu de temps.' } });
      if (methode === 'PUT') etat.membre = route.request().postDataJSON().rating;
      else etat.membre = null;
      const e = effective();
      return route.fulfill({ json: { rating: e.rating, source: e.source } });
    }
    if (chemin === '/api/games/7') return route.fulfill({ json: fiche(effective()) });
    if (chemin === '/api/games/7/similar') return route.fulfill({ json: { results: [], hasMore: false } });
    return route.fulfill({ json: [] });
  });
  return etat;
}

const etoile = (page: Page, n: number) => page.getByRole('radio', { name: `${n} sur 10`, exact: true });
// « Ma note » s'ouvre dans une fenêtre depuis le bouton de la fiche (« Noter ce jeu » ou « Ma note : … Modifier »).
const ouvrir = async (page: Page) => {
  await page.getByRole('button', { name: /^(Noter ce jeu|Ma note : .* Modifier)$/ }).click();
  await expect(page.getByRole('dialog', { name: 'Ma note' })).toBeVisible();
};
const annonce = (page: Page) => page.getByRole('status').filter({ hasText: /Ma note|Pas encore noté/ });

test('F30-S01, S02 : on pose, on change, on retrouve après rechargement', async ({ page }) => {
  await preparer(page, { rating: null, source: null, imported: null });
  await page.goto('/games/7');
  await ouvrir(page);
  await expect(annonce(page)).toHaveText('Pas encore noté');

  await etoile(page, 7).click();
  await expect(annonce(page)).toHaveText('Ma note : 7 sur 10');
  await page.reload();
  await ouvrir(page);
  await expect(annonce(page)).toHaveText('Ma note : 7 sur 10');

  await etoile(page, 4).click();
  await expect(annonce(page)).toHaveText('Ma note : 4 sur 10');
  await etoile(page, 4).click();
  await expect(annonce(page)).toHaveText('Ma note : 3,5 sur 10');
});

test('F30-S08 : supprimer la note saisie rend la note importée, sinon « Pas encore noté »', async ({ page }) => {
  await preparer(page, { rating: 4, source: 'member', imported: 7.5 });
  await page.goto('/games/7');
  await ouvrir(page);
  await expect(annonce(page)).toHaveText('Ma note : 4 sur 10');
  await page.getByRole('button', { name: 'Supprimer ma note' }).click();
  await expect(annonce(page)).toHaveText('Ma note : 7,5 sur 10');
  await expect(page.getByText(/Note importée/)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Supprimer ma note' })).toHaveCount(0);
});

test('F30-S08 : sans import, la suppression ramène à « Pas encore noté »', async ({ page }) => {
  await preparer(page, { rating: 6, source: 'member', imported: null });
  await page.goto('/games/7');
  await ouvrir(page);
  await page.getByRole('button', { name: 'Supprimer ma note' }).click();
  await expect(annonce(page)).toHaveText('Pas encore noté');
});

test('F30-S04 : un refus rend l’ancienne valeur et le dit', async ({ page }) => {
  await preparer(page, { rating: 7, source: 'member', imported: null }, { echec: 429 });
  await page.goto('/games/7');
  await ouvrir(page);
  await etoile(page, 3).click();
  await expect(page.getByRole('alert').filter({ hasText: 'Trop de notes' })).toBeVisible();
  await expect(annonce(page)).toHaveText('Ma note : 7 sur 10');
});

test('F30-S07 : clavier, cibles de 44 px, aucun débordement, aucune violation axe', async ({ page }) => {
  await preparer(page, { rating: null, source: null, imported: null });
  await page.goto('/games/7');
  await ouvrir(page);
  await expect(annonce(page)).toHaveText('Pas encore noté');

  const boites = await page.getByRole('radio').evaluateAll((els) => els.map((e) => e.getBoundingClientRect()));
  expect(boites).toHaveLength(10);
  for (const b of boites) {
    expect(Math.round(b.width)).toBeGreaterThanOrEqual(44);
    expect(Math.round(b.height)).toBeGreaterThanOrEqual(44);
  }
  // Deux rangées de cinq.
  expect(new Set(boites.slice(0, 5).map((b) => Math.round(b.top))).size).toBe(1);
  expect(boites[5].top).toBeGreaterThan(boites[0].top);
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

  await etoile(page, 1).focus();
  await page.keyboard.press('ArrowRight');
  await expect(annonce(page)).toHaveText('Ma note : 1 sur 10');
  await page.keyboard.press('ArrowRight');
  await expect(annonce(page)).toHaveText('Ma note : 1,5 sur 10');
  await page.keyboard.press('End');
  await expect(annonce(page)).toHaveText('Ma note : 10 sur 10');
  await page.keyboard.press('Home');
  await expect(annonce(page)).toHaveText('Ma note : 1 sur 10');

  // Axe relit tant que les transitions de couleur (focus, survol) ne sont pas finies : un fondu en cours fausse le contraste.
  await expect(async () => {
    const res = await new AxeBuilder({ page }).include('[role="dialog"]').analyze();
    expect(res.violations).toEqual([]);
  }).toPass({ timeout: 5000 });
});
