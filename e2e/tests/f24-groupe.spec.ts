// F24-S12 : « On joue à plusieurs ? » (fenêtre de /recommander), invités au clavier, annulation du groupe, aucun débordement à 390 px comme au bureau.
// L'API est simulée : le parcours ne dépend ni d'un compte ni des données de la base de développement.
import { expect, test, type Page } from '@playwright/test';

const reperes = Array.from({ length: 12 }, (_, i) => ({ id: i + 1, name: `Jeu repère au nom assez long ${i + 1}`, image: null, families: [], owned: false, liked: false }));
const jeu = {
  id: 100, name: 'Un jeu proposé au titre particulièrement long', minPlayers: 2, maxPlayers: 8, playingTime: 45,
  complexity: 2, audienceFamilies: ['cooperatif'], mechanics: [], bestPlayers: [3],
};

async function simuler(page: Page) {
  await page.addInitScript(() => localStorage.setItem('aqoj_token', 'x.y.z'));
  const liste = { items: [{ game: jeu, why: 'Pour vous', everyone: false }], total: 1, totals: { base: 1, expansion: 0 }, page: 1 };
  await page.route('**/api/**', (route) => {
    const chemin = new URL(route.request().url()).pathname;
    const corps = chemin === '/api/auth/me' ? { id: 1, email: 'e2e@example.test' }
      : chemin === '/api/reference-games' ? reperes
        : chemin === '/api/group/members' ? { items: [] }
          : chemin === '/api/games/recommendation' ? liste
            : chemin === '/api/games/group-recommendation'
              ? { players: 3, items: [{ game: jeu, fit: 'Idéal à 3', everyone: true, feedback: null }], expansions: [], totals: { base: 1, expansion: 0 } }
              : {};
    return route.fulfill({ json: corps });
  });
}

const debordement = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

test('F24-S12 groupe : invités au clavier, résultat, annulation du groupe', async ({ page }) => {
  await simuler(page);
  // /groupe mène à /recommander avec la fenêtre « On joue à plusieurs ? » ouverte.
  await page.goto('/groupe');
  const fenetre = page.getByRole('dialog', { name: 'On joue à plusieurs ?' });
  await expect(fenetre).toBeVisible();

  await fenetre.getByRole('button', { name: /^Par des jeux/ }).press('Enter');
  const choisir = fenetre.getByRole('button', { name: 'Aimé — Jeu repère au nom assez long 1', exact: true });
  await choisir.press('Enter');
  await expect(choisir).toHaveAttribute('aria-pressed', 'true');
  await fenetre.getByRole('button', { name: 'Terminer' }).press('Enter');

  await fenetre.getByRole('button', { name: 'Ajouter un invité' }).press('Enter');
  await expect(fenetre.getByRole('button', { name: /^Invité 2/ })).toBeVisible();
  await fenetre.getByRole('button', { name: 'Retirer l’invité 2' }).press('Enter');
  await expect(fenetre.getByRole('button', { name: /^Invité 2/ })).toHaveCount(0);

  await fenetre.getByRole('button', { name: 'Valider' }).press('Enter');
  await expect(fenetre).toHaveCount(0);
  await page.getByRole('tab', { name: /À l’association/ }).click();
  await expect(page.getByText('Plaît à tout le monde')).toBeVisible();
  expect(await debordement(page), 'défilement horizontal').toBeLessThanOrEqual(0);

  await page.getByRole('button', { name: 'Annuler le groupe' }).press('Enter');
  await expect(page.getByRole('button', { name: 'Annuler le groupe' })).toHaveCount(0);
  await expect(page.getByText('Plaît à tout le monde')).toHaveCount(0);
});
