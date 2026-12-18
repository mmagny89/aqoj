import { useRef, useState } from 'react'
import { deleteGameRating, putGameRating } from '../api'
import StarRating, { formatRating } from './StarRating'

const FAILURE = 'La note n’a pas pu être enregistrée. Votre note précédente est conservée.'

/* Bloc « Ma note » de la fiche (F30), pour un membre connecté. `rating` et `source` (`member` | `import` | null) viennent de la
   fiche (`myRating`, `myRatingSource`). Choisir une valeur l'enregistre aussitôt ; en cas d'échec l'ancienne valeur revient,
   avec un message. Une note seulement importée se remplace, elle ne se supprime pas ici. */
export default function GameRating({ gameId, rating = null, source = null }) {
  const [state, setState] = useState({ rating, source })
  const [message, setMessage] = useState('')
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

  return (
    <section aria-labelledby={`ma-note-${gameId}`} className="rounded-xl border-[3px] border-ink bg-paper p-3">
      <h2 id={`ma-note-${gameId}`} className="text-base font-bold">Ma note</h2>
      <p role="status" className="my-1 font-display text-xl leading-tight">
        {state.rating == null ? 'Pas encore noté' : `Ma note : ${formatRating(state.rating)} sur 10`}
      </p>
      {state.source === 'import' && <p className="text-xs text-stone-600">Note importée de votre ludothèque (MyLudo ou BGG) ; choisir une étoile la remplace.</p>}
      <div className="mt-1">
        <StarRating value={state.rating} onChange={choose} label="Ma note sur 10" />
      </div>
      {state.source === 'member' && (
        <button
          type="button"
          onClick={() => run(null, () => deleteGameRating(gameId))}
          className="mt-2 inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4"
        >
          Supprimer ma note
        </button>
      )}
      <p role="alert" className="mt-1 text-sm font-bold text-brand-red empty:hidden">{message}</p>
    </section>
  )
}
