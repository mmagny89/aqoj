import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { clearGameFeedback, getReferenceGames, setGameFeedback } from '../api'
import IconButton from './IconButton'
import OwnedToggle from './OwnedToggle'
import { ThumbUpIcon } from './icons'
import { CARD_ACTION, CARD_ACTION_SLOT } from './cardAction'
import { useMyGames } from '../context/MyGamesContext'
import ReferenceGrid from './ReferenceGrid'

const READY_AT = 3

/* « Je l'ai aimé » (pouce, comme « J'ai joué, et j'aime » des cartes) : verdict `played_liked` (source `user`), indépendant de la possession. La bascule est optimiste
   et revient en arrière avec un message si l'API échoue. */
function LikedToggle({ game, liked, onChange }) {
  const [state, setState] = useState(liked)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const myGames = useMyGames()

  const toggle = async () => {
    if (pending) return
    const next = !state
    setPending(true)
    setError('')
    setState(next)
    try {
      if (next) await setGameFeedback(game.id, 'played_liked')
      else await clearGameFeedback(game.id)
      myGames?.setVerdict(game.id, next ? 'played_liked' : null)
      onChange(next)
    } catch (err) {
      setState(!next)
      setError(err.message || 'La modification n’a pas pu être enregistrée.')
    } finally {
      setPending(false)
    }
  }

  return (
    <>
      <IconButton
        label={`Je l’ai aimé — ${game.name}`}
        help="Mes suggestions s’en inspirent."
        Icon={ThumbUpIcon}
        onClick={toggle}
        aria-pressed={state}
        aria-disabled={pending || undefined}
        className={`${CARD_ACTION} ${state ? '!bg-brand-yellow !text-ink' : ''}`}
        wrapperClassName={CARD_ACTION_SLOT}
      />
      {error && <p role="alert" className="order-last basis-full text-xs font-bold text-brand-red">{error}</p>}
    </>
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
      <ReferenceGrid games={games}>
        {game => (
          <div className="relative z-10 -mx-2 flex flex-wrap items-center">
            <OwnedToggle gameId={game.id} owned={game.owned} gameName={game.name} inline />
            <LikedToggle game={game} liked={likedIds.has(game.id)} onChange={(next) => setLiked(game, next)} />
          </div>
        )}
      </ReferenceGrid>
    </section>
  )
}
