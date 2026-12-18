/* Grille des jeux repères (F19), partagée par le questionnaire de goûts (F20) et la recommandation de groupe (F24).
   Elle n'écrit rien. Deux usages : `children(game)` pose des actions sous chaque jeu, ou `onToggle` rend toute la
   vignette (illustration et titre) cliquable, `selected(game)` dit si elle est choisie. */
import { useId } from 'react'
import { familyLabel } from '../utils/verbes'

/* Ce que le jeu illustre : sa famille principale (la première), en pastille sous le titre. */
function Families({ game, id }) {
  const family = game.families?.[0]
  if (!family) return null
  return <span id={id} className="flex"><span className="badge bg-paper">{familyLabel(family)}</span></span>
}

export default function ReferenceGrid({ games, label = 'Jeux repères', children, onToggle, selected, disabled, actionLabel = 'Aimé' }) {
  const base = useId()
  return (
    <ul aria-label={label} className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4 2xl:grid-cols-6">
      {games.map(game => {
        const image = game.image && <img src={game.image} alt="" loading="lazy" className="aspect-square w-full rounded-xl border-[3px] border-ink bg-cream object-cover" />
        if (!onToggle) {
          return (
            <li key={game.id} className="flex flex-col gap-2">
              {image}
              <strong className="break-words">{game.name}</strong>
              <Families game={game} />
              {children?.(game)}
            </li>
          )
        }
        const chosen = Boolean(selected?.(game))
        return (
          <li key={game.id} className="flex">
            <button
              type="button"
              aria-pressed={chosen}
              aria-label={`${actionLabel} — ${game.name}`}
              aria-describedby={game.families?.[0] ? `${base}-${game.id}` : undefined}
              disabled={!chosen && Boolean(disabled?.(game))}
              onClick={() => onToggle(game)}
              className="group relative flex w-full cursor-pointer flex-col gap-2 rounded-xl text-left disabled:cursor-not-allowed disabled:opacity-50"
            >
              <span className="relative block">
                {image}
                {chosen && (
                  <span aria-hidden="true" className="absolute inset-0 flex items-start justify-end rounded-xl bg-brand-green/35 p-2 ring-4 ring-inset ring-brand-green">
                    <span className="flex size-9 items-center justify-center rounded-full bg-brand-green text-xl font-bold text-paper">✓</span>
                  </span>
                )}
              </span>
              <strong className="break-words" aria-hidden="true">{game.name}</strong>
              <Families game={game} id={`${base}-${game.id}`} />
            </button>
          </li>
        )
      })}
    </ul>
  )
}
