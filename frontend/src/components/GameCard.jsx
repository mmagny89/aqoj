import { useCallback, useState } from 'react'
import { AwardIcon, CalendarIcon, ClockIcon, ExtensionIcon, PlayersIcon, SparkIcon } from './icons'
import { Link } from 'react-router-dom'
import { familyLabel } from '../utils/verbes'
import { gameImage } from '../utils/game'
import { fitBadge } from '../utils/contexte'
import { WhyLine } from './GameFeedback'
import GameActions from './GameActions'
import { clearGameFeedback, setGameFeedback } from '../api'
import { useMyGames } from '../context/MyGamesContext'

const formatNote = n => Number(n).toLocaleString('fr', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

/* Fond de la pastille d'un jeu sans image : une couleur de la charte, stable pour un même jeu. */
const COVER_COLORS = ['bg-brand-red', 'bg-brand-yellow', 'bg-[#8fbf9a]', 'bg-board-deep']

export function coverColor(game) {
  const seed = Number(game.id) || String(game.name ?? '').length
  return COVER_COLORS[seed % COVER_COLORS.length]
}

export function initials(name = '') {
  const words = name.replace(/[^\p{L}\p{N}\s]/gu, ' ').split(/\s+/).filter(Boolean)
  if (words.length === 0) return '?'
  return words.length === 1 ? words[0].slice(0, 2) : words[0].charAt(0) + words[1].charAt(0)
}

export function weightDots(complexity) {
  const level = Math.max(0, Math.min(5, Math.round(complexity)))
  return '●'.repeat(level) + '○'.repeat(5 - level)
}

/* `context` : filtres de contexte actifs ; la carte dit si le jeu est idéal à ce nombre de joueurs et sur quoi on ne sait rien de lui.
   `owned` (booléen) ajoute le bouton « Je l'ai » / « Je ne l'ai plus » ; `onOwnedChange(next)` prévient la page quand l'API a accepté.
   Sans `owned` ni `onFeedback`, la carte prend la possession et le retour chargés pour le membre (`MyGamesContext`) : toutes
   les listes offrent ainsi les mêmes actions (`GameActions`). `onFeedback` reste celui de la page quand elle doit retirer un jeu écarté. */
export default function GameCard({ game, onAddSession, userRating, owned, similarity, why, verdict, onFeedback, context, onOwnedChange, banner }) {
  const [ownedNow, setOwnedNow] = useState(owned)
  // La page peut changer la possession d'ailleurs (scan en série, F28) : la carte suit.
  const [ownedGiven, setOwnedGiven] = useState(owned)
  if (owned !== ownedGiven) {
    setOwnedGiven(owned)
    setOwnedNow(owned)
  }
  const myGames = useMyGames()
  const ownedKnown = owned !== undefined ? ownedNow : myGames?.isOwned(game.id)

  // Retour enregistré directement quand la page ne gère pas les retours : rien n'est retiré de la liste.
  const sendDirect = useCallback((g, next, previous) => {
    myGames?.setVerdict(g.id, next)
    const call = next ? setGameFeedback(g.id, next) : clearGameFeedback(g.id)
    call.catch(() => myGames?.setVerdict(g.id, previous))
  }, [myGames])
  const feedback = onFeedback ?? (myGames?.loaded ? sendDirect : null)
  const verdictNow = onFeedback ? verdict : myGames?.verdictOf(game.id) ?? null

  const image = gameImage(game)
  const mine = userRating ?? myGames?.ratingOf(game.id) ?? null
  const platform = myGames?.platformOf(game.id) ?? null
  const notes = [
    game.ratingBgg != null && { key: 'bgg', label: 'BGG', title: 'Note BGG', value: formatNote(game.ratingBgg) },
    platform && { key: 'asso', label: 'Asso', title: 'Note de l’asso', value: formatNote(platform.average) },
    mine != null && { key: 'mine', label: 'Moi', title: 'Ma note', value: Number.isInteger(Number(mine)) ? String(Number(mine)) : formatNote(mine) },
  ].filter(Boolean)
  const playerRange =
    game.minPlayers === game.maxPlayers
      ? game.minPlayers
      : `${game.minPlayers}–${game.maxPlayers}`

  /* Familles grand public (trois au plus, ordre de l'API) ; un jeu sans famille n'affiche rien. */
  const families = game.audienceFamilies ?? []
  const fit = context ? fitBadge(game, context) : null

  return (
    <article data-tip-bounds className="token-card group relative h-full">
      {/* ── Image ────────────────────────────────────────────────────── */}
      <div className={`relative aspect-4/3 shrink-0 overflow-hidden border-b-[3px] border-ink ${image ? 'bg-cream' : coverColor(game)}`}>
        {image ? (
          <img
            src={image}
            alt=""
            loading="lazy"
            className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
          />
        ) : (
          <div className="grid h-full w-full place-items-center font-display text-5xl" aria-hidden="true">
            {initials(game.name)}
          </div>
        )}

        {/* Conseillé par l'asso : une médaille en haut à gauche, le nom en texte caché et en infobulle. */}
        {(game.associationRecommendation || myGames?.isRecommended(game.id)) && (
          <span title="Conseillé par l’asso" className="badge absolute left-2.5 top-2.5 bg-brand-yellow !px-1.5">
            <AwardIcon aria-hidden="true" width={18} height={18} />
            <span className="sr-only">Conseillé par l’asso</span>
          </span>
        )}

        {/* En bas à droite, au-dessus de l'année du titre : étiquette de sortie ou d'extension. */}
        {(game.release === 'new' || game.release === 'upcoming' || game.isExpansion) && (
          <span className="absolute bottom-2.5 right-2.5 flex flex-col items-end gap-1">
            {game.release === 'new' && <span className="badge inline-flex items-center gap-1 bg-brand-yellow"><SparkIcon aria-hidden="true" width={14} height={14} />Nouveauté</span>}
            {game.release === 'upcoming' && <span className="badge inline-flex items-center gap-1 bg-brand-yellow"><CalendarIcon aria-hidden="true" width={14} height={14} />À paraître</span>}
            {game.isExpansion && <span className="badge inline-flex items-center gap-1 bg-cream"><ExtensionIcon aria-hidden="true" width={14} height={14} />Extension</span>}
          </span>
        )}

        {/* Note BGG, ou % de ressemblance quand il est fourni */}
        {similarity != null ? (
          <span className="badge absolute right-2.5 top-2.5 bg-brand-yellow">{similarity}%</span>
        ) : (game.ratingBgg != null || platform || mine != null) ? (
          <span className="badge absolute right-2.5 top-2.5 flex items-center gap-x-2 whitespace-nowrap bg-paper !px-2 !py-0.5 text-[0.6875rem]">
            {notes.map((n, i) => (
              <span key={n.key} title={n.title}>
                <span aria-hidden="true" className={n.key === 'mine' ? 'rounded-full bg-brand-yellow px-1.5 py-px' : ''}>
                  {i === 0 && '★ '}{n.label} {n.value}
                </span>
                <span className="sr-only">{n.title} : {n.value} sur 10</span>
              </span>
            ))}
          </span>
        ) : null}

        {/* « Idéal à N », posé sur l'image. Une donnée manquante pour un filtre actif n'affiche rien : le jeu reste listé. */}
        {fit && (
          <span className="absolute bottom-2.5 left-2.5 flex gap-1">
            <span className="badge bg-brand-green text-paper">{fit}</span>
          </span>
        )}
      </div>

      {/* Bandeau facultatif collé sous l'image (ex. « … a envie d'y jouer » de « À emmener »). */}
      {banner && <p className="m-0 border-b-[3px] border-ink bg-brand-yellow px-3.5 py-2 text-sm font-bold leading-snug">{banner}</p>}

      {/* ── Contenu ───────────────────────────────────────────────────── */}
      <div className="flex flex-1 flex-col gap-2 p-3.5">
        <div>
          <div className="flex items-baseline justify-between gap-2">
            <h3 className="min-h-[2.5em] min-w-0 text-base font-bold leading-tight line-clamp-2">
              {/* Lien étiré sur toute la carte : une seule cible, et le bouton d'action reste cliquable au-dessus. */}
              <Link to={`/games/${game.id}`} className="after:absolute after:inset-0 after:content-[''] focus-visible:after:rounded-2xl">
                {game.name}
              </Link>
            </h3>
            {game.yearPublished > 0 && <span className="shrink-0 text-sm text-stone-500">{game.yearPublished}</span>}
          </div>
        </div>

        <div className="flex flex-col gap-0.5 text-sm text-stone-600">
          <p className="m-0 flex flex-wrap justify-between gap-x-3">
            {playerRange && (
              <span className="inline-flex items-center gap-1.5">
                <PlayersIcon aria-hidden="true" width={16} height={16} />{playerRange} joueurs
              </span>
            )}
            {game.playingTime > 0 && (
              <span className="ml-auto inline-flex items-center gap-1.5">
                <ClockIcon aria-hidden="true" width={16} height={16} />{game.playingTime} min
              </span>
            )}
          </p>
          <p className="m-0 min-h-5" title={game.complexity > 0 ? `Complexité ${game.complexity.toFixed(1)} sur 5` : undefined}>
              {game.complexity > 0 && (
                <>
                  <span aria-hidden="true" className="tracking-wider">{weightDots(game.complexity)}</span>
                  <span className="sr-only">Complexité {game.complexity.toFixed(1)} sur 5</span>
                </>
              )}
            </p>
        </div>

        {/* Rangée toujours réservée (deux étiquettes au plus) : « Pourquoi ce jeu ? » et les boutons restent alignés d'une carte à l'autre. */}
        <div className="min-h-8">
        {families.length > 0 && (
          <ul className="m-0 flex list-none flex-wrap gap-1 p-0">
            {families.slice(0, 2).map(f => <li key={f} className="badge bg-cream">{familyLabel(f)}</li>)}
            {families.length > 2 && (
              <li className="badge bg-cream" title={families.slice(2).map(familyLabel).join(' · ')}>
                <span aria-hidden="true">+{families.length - 2}</span>
                <span className="sr-only">{families.slice(2).map(familyLabel).join(', ')}</span>
              </li>
            )}
          </ul>
        )}
        </div>

        <WhyLine why={why} />

        <div className="mt-auto">
        <GameActions
          game={game}
          owned={ownedKnown}
          onOwnedChange={(next) => { setOwnedNow(next); onOwnedChange?.(next) }}
          verdict={verdictNow}
          onFeedback={feedback}
          onAddSession={onAddSession}
        />
        </div>
      </div>
    </article>
  )
}
