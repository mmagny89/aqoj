import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link } from 'react-router-dom'
import IconButton from './IconButton'
import OwnedToggle from './OwnedToggle'
import { CARD_ACTION, CARD_ACTION_SLOT } from './cardAction'
import { AddPlayIcon, BookmarkIcon, EyeIcon, MoreIcon, NotInterestedIcon, ThumbDownIcon, ThumbUpIcon } from './icons'

/* Retours rangés dans le menu « ⋯ » ; « J'aimerais jouer » et « J'ai joué, et j'aime » restent visibles sur la carte. */
const MENU_VERDICTS = [
  { verdict: 'played_meh', label: 'Déjà joué, bof', Icon: ThumbDownIcon },
  { verdict: 'not_interested', label: 'Pas intéressé', hint: 'masquer', Icon: NotInterestedIcon },
]

const itemClass = 'flex min-h-11 w-full cursor-pointer items-center gap-2 rounded-lg px-2.5 text-left text-sm font-bold hover:bg-cream aria-pressed:bg-brand-yellow'

/* Menu « Plus d'actions » : bouton `aria-expanded` qui déplie une liste de boutons au-dessus de lui. La liste est posée
   dans `body` en position fixe (une carte coupe ce qui dépasse) et recalée pour rester dans l'écran ; le focus va à la
   première action. Échap le ferme et rend le focus au bouton ; un clic ailleurs, le défilement ou le redimensionnement le ferment. */
function MoreMenu({ gameName, children }) {
  const [open, setOpen] = useState(false)
  const menuId = useId()
  const trigger = useRef(null)
  const menu = useRef(null)

  useLayoutEffect(() => {
    const el = menu.current
    if (!open || !el || !trigger.current) return
    const margin = 8
    const anchor = trigger.current.getBoundingClientRect()
    const width = document.documentElement.clientWidth
    const left = Math.min(Math.max(margin, anchor.right - el.offsetWidth), width - margin - el.offsetWidth)
    el.style.left = `${Math.max(margin, left)}px`
    el.style.bottom = `${window.innerHeight - anchor.top + margin}px`
    el.querySelector('button, a')?.focus()
  }, [open])

  useEffect(() => {
    if (!open) return undefined
    const close = () => setOpen(false)
    const onKey = (e) => {
      if (e.key !== 'Escape') return
      setOpen(false)
      trigger.current?.focus()
    }
    const onPointer = (e) => {
      if (!menu.current?.contains(e.target) && !trigger.current?.contains(e.target)) setOpen(false)
    }
    document.addEventListener('keydown', onKey)
    document.addEventListener('pointerdown', onPointer)
    window.addEventListener('scroll', close, true)
    window.addEventListener('resize', close)
    return () => {
      document.removeEventListener('keydown', onKey)
      document.removeEventListener('pointerdown', onPointer)
      window.removeEventListener('scroll', close, true)
      window.removeEventListener('resize', close)
    }
  }, [open])

  const close = () => setOpen(false)

  return (
    <div className={`relative flex ${CARD_ACTION_SLOT}`}>
      <button
        ref={trigger}
        type="button"
        aria-expanded={open}
        aria-controls={menuId}
        aria-label={`Plus d’actions : ${gameName}`}
        onClick={() => setOpen(o => !o)}
        className={`${CARD_ACTION} aria-expanded:bg-cream aria-expanded:text-ink`}
      >
        <MoreIcon aria-hidden="true" className="h-6 w-6 shrink-0" />
      </button>
      {open && createPortal(
        <ul
          ref={menu}
          id={menuId}
          aria-label={`Actions : ${gameName}`}
          className="fixed z-50 m-0 flex w-max min-w-52 max-w-[calc(100vw-1rem)] list-none flex-col gap-0.5 rounded-xl border-[3px] border-ink bg-paper p-1 shadow-token-sm"
        >
          {children(close)}
        </ul>,
        document.body,
      )}
    </div>
  )
}

/**
 * Barre d'actions commune à toutes les cartes de jeu : trois boutons visibles, « Je l'ai » (si la possession est connue),
 * « J'aimerais jouer » et « J'ai joué, et j'aime » (si les retours sont branchés), puis le menu « ⋯ » : les autres retours, « Enregistrer une
 * partie » et la fiche. `onFeedback(game, verdict, previous)` : verdict `null` = retirer, en rappuyant sur le retour actif.
 */
export default function GameActions({ game, owned, onOwnedChange, verdict = null, onFeedback, onAddSession }) {
  const toggle = (v) => onFeedback(game, verdict === v ? null : v, verdict)
  const liked = verdict === 'played_liked'
  const wanted = verdict === 'want_to_play'

  return (
    <div className="relative z-10 -mx-2 mt-auto flex flex-wrap items-center">
      {owned != null && <OwnedToggle gameId={game.id} owned={owned} onChange={onOwnedChange} inline />}

      {onFeedback && (
        <IconButton
          label={`J’aimerais jouer : ${game.name}`}
          help="Je l’ajoute à mes envies."
          Icon={BookmarkIcon}
          onClick={() => toggle('want_to_play')}
          aria-pressed={wanted}
          className={`${CARD_ACTION} ${wanted ? '!bg-brand-yellow !text-ink' : ''}`}
          wrapperClassName={CARD_ACTION_SLOT}
        />
      )}

      {onFeedback && (
        <IconButton
          label={`J’ai joué, et j’aime : ${game.name}`}
          help="Mes goûts en tiennent compte."
          Icon={ThumbUpIcon}
          onClick={() => toggle('played_liked')}
          aria-pressed={liked}
          className={`${CARD_ACTION} ${liked ? '!bg-brand-yellow !text-ink' : ''}`}
          wrapperClassName={CARD_ACTION_SLOT}
        />
      )}

      <MoreMenu gameName={game.name}>
        {close => (
          <>
            {onFeedback && MENU_VERDICTS.map(o => (
              <li key={o.verdict}>
                <button
                  type="button"
                  aria-label={`${o.label} : ${game.name}`}
                  aria-pressed={verdict === o.verdict}
                  onClick={() => { close(); toggle(o.verdict) }}
                  className={itemClass}
                >
                  <o.Icon aria-hidden="true" className="h-5 w-5 shrink-0" />
                  <span>{o.label}{o.hint && <span className="font-normal text-stone-600"> — {o.hint}</span>}</span>
                </button>
              </li>
            ))}
            {onAddSession && (
              <li>
                <button type="button" onClick={() => { close(); onAddSession(game) }} className={itemClass}>
                  <AddPlayIcon aria-hidden="true" className="h-5 w-5 shrink-0" />
                  Enregistrer une partie
                </button>
              </li>
            )}
            <li>
              <Link to={`/games/${game.id}`} onClick={close} className={itemClass}>
                <EyeIcon aria-hidden="true" className="h-5 w-5 shrink-0" />
                Voir la fiche
              </Link>
            </li>
          </>
        )}
      </MoreMenu>
    </div>
  )
}
