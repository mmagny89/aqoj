// Caméra simulée pour les parcours de scan (F26, F28).
import { type Page } from '@playwright/test';

// Garde les flux ouverts par la page, pour vérifier qu'ils sont coupés ; `fluxFactice` remplace la caméra.
export const suivreFlux = (page: Page) => page.addInitScript(() => {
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

export const coupees = (page: Page) => page.evaluate(() => (window as any).pistes.map((p: MediaStreamTrack) => p.readyState));

// Change la boîte devant l'objectif sans toucher à la caméra ('' : rien à lire).
export const montrer = (page: Page, code: string) => page.evaluate((c) => { (window as any).codeFilme = c; }, code);

// Une « caméra » qui montre un EAN-13 dessiné : la page le lit avec sa vraie bibliothèque.
export const filmer = (page: Page, code: string) => page.addInitScript((chiffres) => {
  const L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
  const R = L.map((m) => [...m].map((b) => (b === '1' ? '0' : '1')).join(''));
  const G = R.map((m) => [...m].reverse().join(''));
  const barresDe = (chiffres: string) => {
    const parite = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'][+chiffres[0]];
    const gauche = [...chiffres.slice(1, 7)].map((c, i) => (parite[i] === 'L' ? L : G)[+c]).join('');
    const droite = [...chiffres.slice(7)].map((c) => R[+c]).join('');
    return `101${gauche}01010${droite}101`;
  };
  (window as any).codeFilme = chiffres;
  (window as any).fluxFactice = () => {
    const toile = document.createElement('canvas');
    toile.width = 640;
    toile.height = 360;
    const dessin = toile.getContext('2d')!;
    const peindre = () => {
      dessin.fillStyle = '#fff';
      dessin.fillRect(0, 0, 640, 360);
      dessin.fillStyle = '#000';
      const code = (window as any).codeFilme;
      if (code) [...barresDe(code)].forEach((b, i) => { if (b === '1') dessin.fillRect(130 + i * 4, 80, 4, 200); });
    };
    peindre();
    setInterval(peindre, 100);
    return toile.captureStream(10);
  };
}, code);
