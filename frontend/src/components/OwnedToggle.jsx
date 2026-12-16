import { useState } from 'react'
import { addToLibrary, removeFromLibrary } from '../api'

const IMPORTED_NOTICE = 'Ce jeu reviendra si vous réimportez votre collection BGG (ou votre export MyLudo).'
const UNKNOWN_ORIGIN_NOTICE = 'S’il venait de BGG ou de MyLudo, il reviendra si vous réimportez votre collection.'

/* « Je l'ai » / « Je ne l'ai plus » : l'état change aussitôt, puis revient en arrière avec un message si l'API échoue.
   `origin` n'est connue que si ce jeu vient d'être saisi à la main ici (`manual`) ; sinon le retrait prévient d'un réimport possible. */
export default function OwnedToggle({ gameId, owned, onChange, origin, gameName }) {
  const [state, setState] = useState(Boolean(owned))
  // La page peut changer la possession d'ailleurs (scan en série, F28) : le bouton suit.
  const [given, setGiven] = useState(owned)
  if (owned !== given) {
    setGiven(owned)
    setState(Boolean(owned))
  }
  const [known, setKnown] = useState(origin ?? null)
  const [pending, setPending] = useState(false)
  const [message, setMessage] = useState({ kind: '', text: '' })

  const toggle = async () => {
    if (pending) return
    const next = !state
    setPending(true)
    setMessage({ kind: '', text: '' })
    setState(next)
    try {
      if (next) {
        await addToLibrary(gameId)
        setKnown('manual')
      } else {
        await removeFromLibrary(gameId)
        const notice = known === 'manual' ? '' : known ? IMPORTED_NOTICE : UNKNOWN_ORIGIN_NOTICE
        setKnown(null)
        if (notice) setMessage({ kind: 'info', text: notice })
      }
      onChange?.(next)
    } catch (err) {
      setState(!next)
      setMessage({ kind: 'error', text: err.message || 'La modification n’a pas pu être enregistrée.' })
    } finally {
      setPending(false)
    }
  }

  return (
    <div className="relative z-10">
      <button
        type="button"
        onClick={toggle}
        aria-pressed={state}
        aria-label={gameName ? `Je l’ai — ${gameName}` : undefined}
        aria-disabled={pending || undefined}
        className={`btn min-h-11 text-sm font-bold ${state ? 'bg-brand-green text-paper' : 'bg-paper'}`}
      >
        {state ? 'Je ne l’ai plus' : 'Je l’ai'}
      </button>
      <p role={message.kind === 'error' ? 'alert' : 'status'} className={`mt-1 text-xs ${message.kind === 'error' ? 'font-bold text-brand-red' : 'text-stone-600'}`}>
        {message.text}
      </p>
    </div>
  )
}
