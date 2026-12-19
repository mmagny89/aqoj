// F31-S06, S07, S09 : « Note du jeu » dans le formulaire de partie (API simulée), 390 px comme au bureau.
import { expect, test, type Page } from '@playwright/test';

const fiche = (id: number, myRating: number | null) => ({
  id, name: id === 7 ? 'Azul' : 'Catan', nameOriginal: id === 7 ? 'Azul' : 'Catan', minPlayers: 2, maxPlayers: 4, playingTime: 45, complexity: 1.8,
  yearPublished: 2017, description: 'Un jeu.', descriptionFr: null, descriptionFrPending: false, imageUrl: null, owned: false,
  audienceFamilies: [], universes: [], actionVerbs: [], expansions: [], baseGames: [], siblingExpansions: [], categories: [], mechanics: [],
  myRating, myRatingSource: myRating == null ? null : 'member', bggUserRating: null,
});

// Jeu 7 non noté, jeu 8 noté 6 ; les corps envoyés à POST /api/sessions sont gardés.
async function preparer(page: Page) {
  const envois: Record<string, unknown>[] = [];
  const notes: Record<number, number | null> = { 7: null, 8: 6 };
  await page.addInitScript(() => localStorage.setItem('aqoj_token', 'x.y.z'));
  await page.route('**/api/**', (route) => {
    const chemin = new URL(route.request().url()).pathname;
    const methode = route.request().method();
    if (chemin === '/api/auth/me') return route.fulfill({ json: { id: 1, email: 'e2e@example.test' } });
    if (chemin === '/api/sessions' && methode === 'POST') {
      const corps = route.request().postDataJSON();
      envois.push(corps);
      if (corps.gameRating != null && notes[corps.gameId] == null) notes[corps.gameId] = corps.gameRating;
      return route.fulfill({ status: 201, json: { id: 1, game: { id: corps.gameId, name: 'Azul' }, playersCount: corps.playersCount, rating: null, playedAt: '2026-12-18T20:00:00+01:00' } });
    }
    const m = chemin.match(/^\/api\/games\/(\d+)$/);
    if (m) return route.fulfill({ json: fiche(Number(m[1]), notes[Number(m[1])]) });
    if (chemin === '/api/games/search') return route.fulfill({ json: [{ id: 7, name: 'Azul', yearPublished: 2017 }, { id: 8, name: 'Catan', yearPublished: 1995 }] });
    if (chemin === '/api/games/7/similar') return route.fulfill({ json: { results: [], hasMore: false } });
    if (chemin === '/api/sessions/summary') return route.fulfill({ json: { plays: 0, games: 0, liked: 0 } });
    return route.fulfill({ json: [] });
  });
  return envois;
}

const groupe = (page: Page) => page.getByRole('radiogroup', { name: 'Note du jeu sur 10' });

test('F31-S06 : fiche d’un jeu non noté, le champ est proposé et la note part avec la partie', async ({ page }) => {
  const envois = await preparer(page);
  await page.goto('/games/7');
  await page.getByRole('button', { name: 'Noter une partie' }).click();
  await expect(groupe(page)).toBeVisible();
  await groupe(page).getByRole('radio', { name: '8 sur 10', exact: true }).click();
  await expect(page.getByText('Note du jeu : 8 sur 10')).toBeVisible();
  await page.getByRole('button', { name: 'Enregistrer la partie' }).click();
  await expect(page.getByText('Partie enregistrée')).toBeVisible();
  expect(envois).toHaveLength(1);
  expect(envois[0].gameRating).toBe(8);
  // La fiche relue porte la nouvelle note.
  await expect(page.getByRole('button', { name: 'Ma note : 8 sur 10. Modifier' })).toBeVisible();
});

test('F31-S07 : « Mes parties », le champ suit le jeu choisi', async ({ page }) => {
  await preparer(page);
  await page.goto('/parties');
  await page.getByRole('button', { name: 'Ajouter une partie' }).click();
  await page.getByLabel('Jeu joué').fill('azu');
  await page.getByRole('button', { name: /^Azul\s*2017$/ }).click();
  await expect(groupe(page)).toBeVisible();

  await page.getByRole('button', { name: 'Changer de jeu' }).click();
  await page.getByLabel('Jeu joué').fill('cat');
  await page.getByRole('button', { name: /^Catan\s*1995$/ }).click();
  await expect(page.getByText(/Vous l’avez noté 6 sur 10/)).toBeVisible();
  await expect(groupe(page)).toHaveCount(0);
});

test('F31-S09 : clavier, cibles de 44 px, aucun débordement', async ({ page }) => {
  await preparer(page);
  await page.goto('/games/7');
  await page.getByRole('button', { name: 'Noter une partie' }).click();
  await expect(groupe(page)).toBeVisible();
  const boites = await groupe(page).getByRole('radio').evaluateAll((els) => els.map((e) => e.getBoundingClientRect()));
  expect(boites).toHaveLength(10);
  for (const b of boites) {
    expect(Math.round(b.width)).toBeGreaterThanOrEqual(44);
    expect(Math.round(b.height)).toBeGreaterThanOrEqual(44);
  }
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  await groupe(page).getByRole('radio', { name: '1 sur 10', exact: true }).focus();
  await page.keyboard.press('ArrowRight');
  await expect(page.getByText('Note du jeu : 1 sur 10')).toBeVisible();
  await page.keyboard.press('End');
  await expect(page.getByText('Note du jeu : 10 sur 10')).toBeVisible();
});
