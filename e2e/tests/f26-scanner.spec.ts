// F26-S01, S02, S05, S11 : lecture par la caméra (vrai décodeur WebAssembly) et par la saisie, caméra coupée,
// aucune violation CSP ni requête vers un tiers, 390 px comme au bureau. L'API est simulée.
// La CSP ne vaut que sur le build servi par Caddy (BASE_URL=https://localhost, E2E_HOST=php) : Vite n'en pose aucune.
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

const CODE = '3760267990656';

async function preparer(page: Page, liens: Record<string, number> = {}) {
  const etat = { propositions: [] as { code: string; gameId: number }[], violations: [] as string[], requetes: [] as string[] };
  await page.exposeFunction('signalerViolation', (texte: string) => etat.violations.push(texte));
  await page.addInitScript(() => {
    localStorage.setItem('aqoj_token', 'x.y.z');
    document.addEventListener('securitypolicyviolation', (e) => {
      (window as any).signalerViolation(`${e.violatedDirective} ${e.blockedURI}`);
    });
    // Les flux ouverts par la page, pour vérifier qu'ils sont coupés.
    const pistes: MediaStreamTrack[] = [];
    (window as any).pistes = pistes;
    const ouvrir = navigator.mediaDevices?.getUserMedia.bind(navigator.mediaDevices);
    if (ouvrir) {
      navigator.mediaDevices.getUserMedia = async (contraintes) => {
        const flux = await ((window as any).fluxFactice?.() ?? ouvrir(contraintes));
        pistes.push(...flux.getTracks());
        return flux;
      };
    }
  });
  page.on('request', (r) => etat.requetes.push(r.url()));
  await page.route('**/api/**', (route) => {
    const chemin = new URL(route.request().url()).pathname;
    if (chemin === '/api/auth/me') return route.fulfill({ json: { id: 1, email: 'e2e@example.test' } });
    const code = chemin.match(/^\/api\/barcodes\/(\d+)$/)?.[1];
    if (code) {
      return liens[code]
        ? route.fulfill({ json: { barcode: code, game: { id: liens[code], name: 'Azul' } } })
        : route.fulfill({ status: 404, json: { error: 'Boîte inconnue.', barcode: code } });
    }
    const propose = chemin.match(/^\/api\/barcodes\/(\d+)\/proposals$/)?.[1];
    if (propose) {
      etat.propositions.push({ code: propose, gameId: route.request().postDataJSON().gameId });
      return route.fulfill({ status: 204 });
    }
    if (chemin === '/api/games/search') return route.fulfill({ json: [{ id: 7, name: 'Un jeu au titre particulièrement long, avec son extension', yearPublished: 2017 }] });
    if (chemin.endsWith('/similar')) return route.fulfill({ json: [] });
    return route.fulfill({ status: 404, json: { error: 'Introuvable.' } });
  });
  return etat;
}

// Une « caméra » qui montre un EAN-13 dessiné : la page le lit avec sa vraie bibliothèque.
const filmer = (page: Page, code: string) => page.addInitScript((chiffres) => {
  const L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
  const R = L.map((m) => [...m].map((b) => (b === '1' ? '0' : '1')).join(''));
  const G = R.map((m) => [...m].reverse().join(''));
  const parite = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'][+chiffres[0]];
  const gauche = [...chiffres.slice(1, 7)].map((c, i) => (parite[i] === 'L' ? L : G)[+c]).join('');
  const droite = [...chiffres.slice(7)].map((c) => R[+c]).join('');
  const barres = `101${gauche}01010${droite}101`;
  (window as any).fluxFactice = () => {
    const toile = document.createElement('canvas');
    toile.width = 640;
    toile.height = 360;
    const dessin = toile.getContext('2d')!;
    const peindre = () => {
      dessin.fillStyle = '#fff';
      dessin.fillRect(0, 0, 640, 360);
      dessin.fillStyle = '#000';
      [...barres].forEach((b, i) => { if (b === '1') dessin.fillRect(130 + i * 4, 80, 4, 200); });
    };
    peindre();
    setInterval(peindre, 100);
    return toile.captureStream(10);
  };
}, code);

const coupees = (page: Page) => page.evaluate(() => (window as any).pistes.map((p: MediaStreamTrack) => p.readyState));

async function propre(page: Page, etat: Awaited<ReturnType<typeof preparer>>) {
  const origine = new URL(page.url()).origin;
  expect(etat.violations, 'violations CSP').toEqual([]);
  expect(etat.requetes.filter((u) => u.startsWith('http') && new URL(u).origin !== origine), 'requêtes tierces').toEqual([]);
}

test('F26-S01 scanner : la caméra lit un code connu, ouvre la fiche et se coupe', async ({ page }) => {
  const etat = await preparer(page, { [CODE]: 7 });
  await filmer(page, CODE);
  await page.goto('/scanner');

  const activer = page.getByRole('button', { name: 'Activer la caméra' });
  await expect(activer).toBeEnabled();
  await activer.press('Enter');

  await expect(page).toHaveURL(/\/games\/7$/, { timeout: 15_000 });
  expect(await coupees(page)).toEqual(['ended']);
  expect(etat.requetes.filter((u) => u.endsWith('.wasm'))).toHaveLength(1);
  await propre(page, etat);
});

test('F26-S02 et S11 scanner : saisie, boîte inconnue, proposition, caméra coupée au départ', async ({ page }) => {
  const etat = await preparer(page);
  await page.goto('/');
  await page.getByRole('link', { name: 'Scanner une boîte' }).click();

  // Vraie demande de caméra (périphérique factice) : la Permissions-Policy doit la laisser passer.
  await page.getByRole('button', { name: 'Activer la caméra' }).click();
  await expect(page.getByRole('button', { name: 'Couper la caméra' })).toBeVisible();
  await page.getByRole('textbox', { name: /Saisir les chiffres/ }).fill(CODE);
  await page.getByRole('textbox', { name: /Saisir les chiffres/ }).press('Enter');
  await expect(page.getByRole('heading', { name: 'Boîte inconnue' })).toBeFocused();
  await expect(page.getByText(`Boîte inconnue : code ${CODE}.`)).toBeVisible();
  expect(await coupees(page)).toEqual(['ended']);

  await page.getByRole('button', { name: 'Activer la caméra' }).click();
  await expect(page.getByRole('button', { name: 'Couper la caméra' })).toBeVisible();
  await page.getByRole('searchbox', { name: 'Quel est ce jeu ?' }).fill('long');
  const choix = page.getByRole('button', { name: /Un jeu au titre/ });
  await expect(choix).toBeVisible();

  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'défilement horizontal').toBeLessThanOrEqual(0);
  const cibles = page.getByRole('main').locator('button, a, input').or(page.getByRole('link', { name: 'Scanner une boîte' }));
  for (const cible of await cibles.all()) {
    expect((await cible.boundingBox())?.height, await cible.evaluate((e) => e.outerHTML.slice(0, 80))).toBeGreaterThanOrEqual(44);
  }
  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).include('main').analyze();
  expect(axe.violations.map((v) => v.id)).toEqual([]);

  await choix.press('Enter');
  await expect(page).toHaveURL(/\/games\/7$/);
  expect(etat.propositions).toEqual([{ code: CODE, gameId: 7 }]);
  expect(await coupees(page)).toEqual(['ended', 'ended']);
  await propre(page, etat);
});

test('F26-S05 scanner : caméra refusée, la saisie reste utilisable', async ({ page }) => {
  await preparer(page, { [CODE]: 7 });
  await page.addInitScript(() => {
    (window as any).fluxFactice = () => Promise.reject(new DOMException('refus', 'NotAllowedError'));
  });
  await page.goto('/scanner');
  await page.getByRole('button', { name: 'Activer la caméra' }).click();
  await expect(page.getByRole('alert')).toContainText('est refusé');
  await page.getByRole('textbox', { name: /Saisir les chiffres/ }).fill(CODE);
  await page.getByRole('button', { name: 'Chercher ce code' }).click();
  await expect(page).toHaveURL(/\/games\/7$/);
});
