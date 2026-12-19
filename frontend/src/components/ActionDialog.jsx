import { useEffect, useId, useRef } from 'react'
import { CloseIcon } from './icons'

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'

/* Fenêtre modale d'une action de la fiche d'un jeu (mot de l'asso, conseiller, expliquer, noter une partie, vidéo ;
   `wide` pour la vidéo).
   `role="dialog"` + `aria-modal`, fermée par Échap, par le bouton « Fermer » ou un clic sur le fond ; le focus entre
   dans la fenêtre à l'ouverture, y reste (Tab boucle) et revient au bouton qui l'a ouverte à la fermeture. */
export default function ActionDialog({ open, title, onClose, wide = false, children }) {
  const titleId = useId()
  const panelRef = useRef(null)
  const onCloseRef = useRef(onClose)

  useEffect(() => { onCloseRef.current = onClose }, [onClose])

  useEffect(() => {
    if (!open) return undefined
    const opener = document.activeElement
    const panel = panelRef.current
    const first = panel?.querySelector('input:not([type="radio"]):not([type="checkbox"]), textarea, select') ?? panel?.querySelector(FOCUSABLE)
    first?.focus()

    const onKey = (e) => {
      // Avec deux fenêtres imbriquées, Échap ne ferme que la plus haute.
      const open = document.querySelectorAll('[role="dialog"]')
      if (open.length > 0 && open[open.length - 1] !== panel) return
      if (e.key === 'Escape') {
        e.stopPropagation()
        onCloseRef.current()
        return
      }
      if (e.key !== 'Tab' || !panel) return
      const items = [...panel.querySelectorAll(FOCUSABLE)]
      if (items.length === 0) return
      const head = items[0]
      const tail = items[items.length - 1]
      if (e.shiftKey && document.activeElement === head) { e.preventDefault(); tail.focus() }
      else if (!e.shiftKey && document.activeElement === tail) { e.preventDefault(); head.focus() }
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('keydown', onKey)
      if (opener instanceof HTMLElement && opener.isConnected) opener.focus()
    }
  }, [open])

  if (!open) return null

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink/50 p-0 sm:items-center sm:p-4" onClick={() => onClose()}>
      <div
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        onClick={(e) => e.stopPropagation()}
        className={`panel flex max-h-[90dvh] w-full flex-col gap-3 overflow-y-auto rounded-b-none p-5 shadow-token-lg sm:rounded-b-[inherit] ${wide ? 'sm:max-w-4xl' : 'sm:max-w-lg'}`}
      >
        <div className="flex items-start justify-between gap-3">
          <h2 id={titleId} className="m-0 font-display text-2xl leading-tight">{title}</h2>
          <button type="button" onClick={() => onClose()} aria-label="Fermer" title="Fermer" className="-mr-2 -mt-1 inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center text-brand-blue">
            <CloseIcon />
          </button>
        </div>
        {children}
      </div>
    </div>
  )
}
