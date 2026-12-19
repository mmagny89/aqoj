import { useRef, useState } from 'react'
import { deleteGameRating, putGameRating } from '../api'
import { useMyGames } from '../context/MyGamesContext'
import ActionDialog from './ActionDialog'
import { PencilIcon } from './icons'
import StarRating, { formatRating } from './StarRating'

const FAILURE = 'La note n’a pas pu être enregistrée. Votre note précédente est conservée.'

/* « Ma note » de la fiche (F30) : un pavé à côté de la note BGG (la note, ou « Noter ») qui ouvre une fenêtre avec les étoiles, pour un membre connecté. `rating` et `source` (`member` | `import` | null) viennent de la
   fiche (`myRating`, `myRatingSource`). Choisir une valeur l'enregistre aussitôt ; en cas d'échec l'ancienne valeur revient,
   avec un message. Une note seulement importée se remplace, elle ne se supprime pas ici. */
export default function GameRating({ gameId, rating = null, source = null }) {
  const [state, setState] = useState({ rating, source })
  const myGames = useMyGames()
  const [message, setMessage] = useState('')
  const [open, setOpen] = useState(false)
  const [preview, setPreview] = useState(null)
  // Dernier état confirmé par le serveur (retour arrière en cas d'échec), file des écritures (elles partent dans l'ordre des
  // gestes : un clavier qui enchaîne les flèches ne doit pas perdre un geste ni inverser deux requêtes) et rang du dernier geste.
  const confirmed = useRef({ rating, source })
  const queue = useRef(Promise.resolve())
  const last = useRef(0)

  const run = (optimistic, call) => {
    const rank = ++last.current
    setMessage('')
    if (optimistic) setState(optimistic)
    queue.current = queue.current.then(async () => {
      try {
        const res = await call()
        confirmed.current = { rating: res?.rating ?? null, source: res?.source ?? null }
        myGames?.refresh()
        if (rank === last.current) setState(confirmed.current)
      } catch (err) {
        // Le serveur dit lui-même pourquoi il refuse (plafond atteint, 429) ; une panne réseau n'a que le message commun.
        setMessage(err?.status ? err.message || FAILURE : FAILURE)
        if (rank === last.current) setState(confirmed.current)
      }
    })
  }

  const choose = (value) => {
    if (value === state.rating && state.source === 'member') return
    run({ rating: value, source: 'member' }, () => putGameRating(gameId, value))
  }

  const noted = state.rating != null
  const shown = preview ?? state.rating

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        aria-label={noted ? `Ma note : ${formatRating(state.rating)} sur 10. Modifier` : 'Noter ce jeu'}
        className="cursor-pointer rounded-xl border-[3px] border-ink bg-brand-yellow px-3 py-1.5 text-left flex flex-col justify-start"
      >
        <span className="block text-xs font-bold uppercase" aria-hidden="true">ma note</span>
        <span className="block font-display text-2xl leading-tight" aria-hidden="true">
          {noted ? formatRating(state.rating) : '–'}
        </span>
        <span className="mt-0.5 flex items-center gap-1 text-xs font-bold text-ink underline underline-offset-2" aria-hidden="true">
          <PencilIcon width={12} height={12} />{noted ? 'Modifier' : 'Donner ma note'}
        </span>
      </button>
      <ActionDialog open={open} title="Ma note" onClose={() => { setOpen(false); setPreview(null) }}>
        <p role="status" className="m-0 font-display text-xl leading-tight">
          {state.rating == null ? 'Pas encore noté' : `Ma note : ${formatRating(state.rating)} sur 10`}
        </p>
        {state.source === 'import' && <p className="m-0 text-xs text-stone-600">Note importée de votre ludothèque (MyLudo ou BGG) ; choisir une étoile la remplace.</p>}
        <StarRating value={state.rating} onChange={choose} onHover={setPreview} label="Ma note sur 10" />
        <p aria-hidden="true" className="m-0 min-h-6 text-sm text-stone-700">
          {preview != null && preview !== state.rating ? `Un clic donne ${formatRating(shown)} sur 10` : ''}
        </p>
        {state.source === 'member' && (
          <button
            type="button"
            onClick={() => run(null, () => deleteGameRating(gameId))}
            className="inline-flex min-h-11 items-center self-start font-bold text-brand-blue underline underline-offset-4"
          >
            Supprimer ma note
          </button>
        )}
        <p role="alert" className="m-0 text-sm font-bold text-brand-red empty:hidden">{message}</p>
      </ActionDialog>
    </>
  )
}
