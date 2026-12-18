import { useState } from 'react'
import { addToLibrary, removeFromLibrary } from '../api'
import IconButton from './IconButton'
import { useMyGames } from '../context/MyGamesContext'
import { CARD_ACTION, CARD_ACTION_SLOT } from './cardAction'
import { CheckIcon, PlusIcon } from './icons'

const IMPORTED_NOTICE = 'Ce jeu reviendra si vous réimportez votre collection BGG (ou votre export MyLudo).'
const UNKNOWN_ORIGIN_NOTICE = 'S’il venait de BGG ou de MyLudo, il reviendra si vous réimportez votre collection.'

/* « Je l'ai » (+) / « Je ne l'ai plus » (coche verte) : bouton réduit à son icône, le libellé passe en nom accessible
   et en infobulle. L'état change aussitôt, puis revient en arrière avec un message si l'API échoue.
   `origin` n'est connue que si ce jeu vient d'être saisi à la main ici (`manual`) ; sinon le retrait prévient d'un réimport possible. */
export default function OwnedToggle({ gameId, owned, onChange, origin, gameName, inline = false }) {
  const myGames = useMyGames()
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
      myGames?.setOwned(gameId, next)
      onChange?.(next)
    } catch (err) {
      setState(!next)
      setMessage({ kind: 'error', text: err.message || 'La modification n’a pas pu être enregistrée.' })
    } finally {
      setPending(false)
    }
  }

  return (
    // `inline` : bouton dans une rangée d'actions, le message passe sur sa propre ligne sous la rangée.
    <div className={inline ? 'contents' : 'relative z-10'}>
      <IconButton
        label={`${state ? 'Je ne l’ai plus' : 'Je l’ai'}${gameName ? ` — ${gameName}` : ''}`}
        help={state ? 'Retirer de ma ludothèque' : 'Ajouter à ma ludothèque'}
        Icon={state ? CheckIcon : PlusIcon}
        onClick={toggle}
        aria-pressed={state}
        aria-disabled={pending || undefined}
        className={inline ? `${CARD_ACTION} ${state ? '!bg-brand-green !text-paper' : ''}` : `btn shadow-token-sm ${state ? 'bg-brand-green text-paper' : 'bg-paper'}`}
        wrapperClassName={inline ? CARD_ACTION_SLOT : ''}
      />
      <p role={message.kind === 'error' ? 'alert' : 'status'} className={`${inline ? 'order-last basis-full' : 'mt-1'} text-xs empty:hidden ${message.kind === 'error' ? 'font-bold text-brand-red' : 'text-stone-600'}`}>
        {message.text}
      </p>
    </div>
  )
}
