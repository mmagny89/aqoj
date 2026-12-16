// F24-S12 : invités au clavier, « Recommencer », aucun débordement à 390 px comme au bureau.
// L'API est simulée : le parcours ne dépend ni d'un compte ni des données de la base de développement.
import { expect, test, type Page } from '@playwright/test';

const reperes = Array.from({ length: 12 }, (_, i) => ({ id: i + 1, name: `Jeu repère au nom assez long ${i + 1}`, image: null, families: [], owned: false, liked: false }));
const jeu = {
  id: 100, name: 'Un jeu proposé au titre particulièrement long', minPlayers: 2, maxPlayers: 8, playingTime: 45,
  complexity: 2, audienceFamilies: ['cooperatif'], mechanics: [], bestPlayers: [3],
};

async function simuler(page: Page) {
  await page.addInitScript(() => localStorage.setItem('aqoj_token', 'x.y.z'));
  await page.route('**/api/**', (route) => {
    const chemin = new URL(route.request().url()).pathname;
    const corps = chemin === '/api/auth/me' ? { id: 1, email: 'e2e@example.test' }
      : chemin === '/api/reference-games' ? reperes
        : chemin === '/api/games/group-recommendation' ? { players: 3, items: [{ game: jeu, fit: 'Idéal à 3', everyone: true, feedback: null }] }
          : {};
    return route.fulfill({ json: corps });
  });
}

const debordement = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

test('F24-S12 groupe : invités au clavier, résultat, Recommencer', async ({ page }) => {
  await simuler(page);
  await page.goto('/groupe');

  const choisir = page.getByRole('button', { name: 'Aimé — Jeu repère au nom assez long 1', exact: true });
  await choisir.press('Enter');
  await expect(choisir).toHaveAttribute('aria-pressed', 'true');

  await page.getByRole('button', { name: 'Ajouter un invité' }).press('Enter');
  await expect(page.getByRole('button', { name: /^Invité 2/ })).toBeFocused();
  await page.getByRole('button', { name: 'Retirer l’invité 2' }).press('Enter');
  await expect(page.getByRole('button', { name: /^Invité 1/ })).toBeFocused();
  await page.getByRole('button', { name: 'Ajouter un invité' }).press('Enter');
  await page.getByRole('button', { name: 'Aimé — Jeu repère au nom assez long 2', exact: true }).press('Space');

  await page.getByRole('button', { name: 'Trouver des jeux' }).press('Enter');
  await expect(page.getByText('Plaît à tout le monde')).toBeVisible();
  expect(await debordement(page), 'défilement horizontal').toBeLessThanOrEqual(0);

  await page.getByRole('button', { name: 'Recommencer' }).press('Enter');
  await expect(page.getByRole('list', { name: 'Jeux proposés' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: /^Invité 2/ })).toHaveCount(0);
});
