import { gameImage } from '../utils/game'

/* Vignette d'un jeu (la boîte), pour reconnaître le bon jeu parmi des homonymes. Décorative : le nom est toujours écrit à côté.
   Sans image, un carré vide garde l'alignement. */
export default function GameThumb({ game, className = 'size-16' }) {
  const src = game ? gameImage(game) : null
  return src
    ? <img src={src} alt="" loading="lazy" className={`${className} shrink-0 rounded-lg border-2 border-ink bg-cream object-cover`} />
    : <span aria-hidden="true" className={`${className} shrink-0 rounded-lg border-2 border-dashed border-ink/30 bg-cream`} />
}
