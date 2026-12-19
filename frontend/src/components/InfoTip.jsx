import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react'
import { HelpIcon } from './icons'

/* Pastille « i » qui porte une explication au lieu d'un paragraphe permanent : survol, focus ou clic/toucher l'ouvrent,
   Échap ou un clic ailleurs la ferment. `children` est le texte ; `label` le nom accessible du bouton. La bulle est
   décalée pour rester dans l'écran (téléphone). Un texte indispensable à une tâche ne va pas ici : il reste affiché. */
export default function InfoTip({ children, label = 'Plus d’informations', className = '', align = 'start' }) {
  const [open, setOpen] = useState(false)
  const [pinned, setPinned] = useState(false)
  const tipId = useId()
  const tipRef = useRef(null)
  const rootRef = useRef(null)

  useLayoutEffect(() => {
    const tip = tipRef.current
    if (!open || !tip) return
    const margin = 8
    const max = document.documentElement.clientWidth - margin
    tip.style.maxWidth = `${Math.max(max - margin, 0)}px`
    tip.style.transform = ''
    const { left, right } = tip.getBoundingClientRect()
    const dx = left < margin ? margin - left : right > max ? max - right : 0
    tip.style.transform = `translateX(${dx}px)`
  }, [open])

  useEffect(() => {
    if (!open) return undefined
    const close = () => { setOpen(false); setPinned(false) }
    const onKey = (e) => { if (e.key === 'Escape') close() }
    const onDown = (e) => { if (!rootRef.current?.contains(e.target)) close() }
    document.addEventListener('keydown', onKey)
    document.addEventListener('pointerdown', onDown)
    return () => {
      document.removeEventListener('keydown', onKey)
      document.removeEventListener('pointerdown', onDown)
    }
  }, [open])

  return (
    <span ref={rootRef} className={`relative inline-flex ${className}`}
      onMouseEnter={() => setOpen(true)} onMouseLeave={() => { if (!pinned) setOpen(false) }}>
      <button type="button" aria-label={label} aria-expanded={open} aria-describedby={open ? tipId : undefined}
        onFocus={() => setOpen(true)} onBlur={() => { if (!pinned) setOpen(false) }}
        onClick={() => { setPinned(!pinned); setOpen(!pinned) }}
        className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full text-brand-blue hover:bg-brand-yellow">
        <HelpIcon aria-hidden="true" className="h-6 w-6" />
      </button>
      {open && (
        <span ref={tipRef} id={tipId} role="tooltip"
          className={`absolute ${align === 'end' ? 'right-0' : 'left-0'} top-full z-30 mt-1 w-max max-w-72 rounded-xl border-[3px] border-ink bg-paper px-3 py-2 text-sm leading-snug text-ink shadow-token-sm`}>
          {children}
        </span>
      )}
    </span>
  )
}
