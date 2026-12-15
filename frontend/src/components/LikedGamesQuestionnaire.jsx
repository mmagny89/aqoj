import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { clearGameFeedback, getReferenceGames, setGameFeedback } from '../api'
import OwnedToggle from './OwnedToggle'

const READY_AT = 3

/* « Je l'ai aimé » : verdict `played_liked` (source `user`), indépendant de la possession. La bascule est optimiste
   et revient en arrière avec un message si l'API échoue (dont le plafond d'écritures). */
function LikedToggle({ game, liked, onChange }) {
  const [state, setState] = useState(liked)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')

  const toggle = async () => {
    if (pending) return
    const next = !state
    setPending(true)
    setError('')
    setState(next)
    try {
      if (next) await setGameFeedback(game.id, 'played_liked')
      else await clearGameFeedback(game.id)
      onChange(next)
    } catch (err) {
      setState(!next)
      setError(err.message || 'La modification n’a pas pu être enregistrée.')
    } finally {
      setPending(false)
    }
  }

  return (
    <div>
      <button
        type="button"
        onClick={toggle}
        aria-pressed={state}
        aria-disabled={pending || undefined}
        aria-label={`Je l’ai aimé — ${game.name}`}
        className={`btn min-h-11 text-sm font-bold ${state ? 'bg-brand-green text-paper' : 'bg-paper'}`}
      >
        Je l’ai aimé
      </button>
      {error && <p role="alert" className="mt-1 text-xs font-bold text-brand-red">{error}</p>}
    </div>
  )
}

/* Questionnaire « Lesquels as-tu aimés ? » (F20) : la grille des jeux repères (F19), en tête de « Construire ma
   ludothèque ». Liste vide ou en erreur : rien n'est affiché, la page F09 reste telle quelle. */
export default function LikedGamesQuestionnaire() {
  const [games, setGames] = useState([])
  const [likedIds, setLikedIds] = useState(() => new Set())

  useEffect(() => {
    let cancelled = false
    getReferenceGames()
      .then(list => {
        if (cancelled || !Array.isArray(list)) return
        setGames(list)
        setLikedIds(new Set(list.filter(g => g.liked).map(g => g.id)))
      })
      .catch(() => { /* sans repères, la page reste celle de F09 */ })
    return () => { cancelled = true }
  }, [])

  if (games.length === 0) return null

  const setLiked = (game, next) => setLikedIds(prev => {
    const copy = new Set(prev)
    if (next) copy.add(game.id)
    else copy.delete(game.id)
    return copy
  })
  const count = likedIds.size

  return (
    <section aria-labelledby="titre-reperes" className="panel flex flex-col gap-4 p-5">
      <div>
        <h2 id="titre-reperes" className="text-2xl">Lesquels avez-vous aimés ?</h2>
        <p className="mt-1 text-stone-700">Parmi ces jeux connus, dites ceux que vous avez aimés : vos suggestions s’en inspireront.</p>
      </div>
      <p role="status" className="badge bg-cream !text-base tabular-nums self-start">
        {count} jeu{count > 1 ? 'x' : ''} aimé{count > 1 ? 's' : ''}
      </p>
      {count >= READY_AT && (
        <p role="status" className="font-bold">
          Vos recommandations sont prêtes.{' '}
          <Link to="/" className="text-brand-blue underline underline-offset-4">Voir mes recommandations</Link>
        </p>
      )}
      <ul aria-label="Jeux repères" className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4 2xl:grid-cols-6">
        {games.map(game => (
          <li key={game.id} className="flex flex-col gap-2">
            {game.image && <img src={game.image} alt="" loading="lazy" className="aspect-square w-full rounded-xl border-[3px] border-ink bg-cream object-cover" />}
            <strong className="break-words">{game.name}</strong>
            <OwnedToggle gameId={game.id} owned={game.owned} gameName={game.name} />
            <LikedToggle game={game} liked={likedIds.has(game.id)} onChange={(next) => setLiked(game, next)} />
          </li>
        ))}
      </ul>
    </section>
  )
}
