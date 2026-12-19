import { useId, useRef, useState } from 'react'

const STARS = [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]]
const STAR_PATH = 'M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6L2.5 9.4l6.6-.8z'

/** Note en français : « 7 », « 7,5 ». */
export const formatRating = (v) => (Number.isInteger(v) ? String(v) : v.toFixed(1).replace('.', ','))

/** Valeur après un toucher sur l'étoile `n` : entière, puis demi-valeur sur un second toucher, puis entière ; la 1re n'a pas de demie. */
export function nextValue(current, n) {
  if (current === n && n > 1) return n - 0.5
  return n
}

// Forme (pas seulement la couleur) : étoile vide = contour, demie = moitié gauche pleine sous contour, pleine = remplie.
function Star({ fill, uid }) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" className="size-9">
      {fill === 'half' && (
        <defs><clipPath id={uid}><rect x="0" y="0" width="12" height="24" /></clipPath></defs>
      )}
      {fill === 'full' && <path d={STAR_PATH} fill="currentColor" stroke="currentColor" strokeWidth="1.5" strokeLinejoin="round" />}
      {fill === 'half' && <path d={STAR_PATH} fill="currentColor" clipPath={`url(#${uid})`} />}
      <path d={STAR_PATH} fill="none" stroke="currentColor" strokeWidth={fill === 'empty' ? 1.5 : 2} strokeLinejoin="round" strokeDasharray={fill === 'empty' ? '2 2' : undefined} />
    </svg>
  )
}

/* Dix étoiles sur deux rangées de cinq, demi-valeurs comprises. Composant autonome (aucun appel réseau) : `value` (1 à 10 par
   demi-point, ou null), `onChange(valeur)`. Groupe de choix unique : une seule étoile dans l'ordre de tabulation ; flèches
   ± 0,5, Début 1, Fin 10. Au survol, les étoiles montrent la note qu'un clic donnerait (moitié gauche : demi-point) (`onHover(valeur | null)` la remonte). L'annonce de la valeur en texte est à la charge de l'appelant. */
export default function StarRating({ value = null, onChange, onHover, disabled = false, label = 'Note sur 10' }) {
  const uid = useId()
  const [hover, setHover] = useState(null)
  const refs = useRef({})
  const checked = value == null ? null : Math.ceil(value)
  // Sans valeur, la première étoile reçoit le focus ; sinon l'étoile choisie.
  const tabbable = checked ?? 1

  const choose = (v) => {
    if (!disabled) onChange?.(v)
  }
  const preview = (v) => {
    if (disabled) return
    setHover(v)
    onHover?.(v)
  }
  const shown = hover ?? value
  // Souris : moitié gauche d'une étoile = demi-note (sauf la 1re), moitié droite = note entière. Sans mesure (tests), le cycle des touchers.
  const hoverValue = (e, n) => {
    const r = e.currentTarget.getBoundingClientRect()
    if (!r.width) return nextValue(value, n)
    return n > 1 && e.clientX - r.left < r.width / 2 ? n - 0.5 : n
  }
  const click = (n) => {
    const v = hover ?? nextValue(value, n)
    preview(null)
    choose(v)
  }

  const onKeyDown = (e) => {
    const step = { ArrowRight: 0.5, ArrowUp: 0.5, ArrowLeft: -0.5, ArrowDown: -0.5 }[e.key]
    let next
    if (step !== undefined) next = Math.min(10, Math.max(1, (value ?? (step > 0 ? 0.5 : 1.5)) + step))
    else if (e.key === 'Home') next = 1
    else if (e.key === 'End') next = 10
    else return
    e.preventDefault()
    choose(next)
    refs.current[Math.ceil(next)]?.focus()
  }

  return (
    <div role="radiogroup" aria-label={label} onKeyDown={onKeyDown} onMouseLeave={() => preview(null)} className="flex flex-col gap-1">
      {STARS.map((row, i) => (
        <div key={i} className="flex">
          {row.map((n) => {
            const fill = shown == null ? 'empty' : shown >= n ? 'full' : shown >= n - 0.5 ? 'half' : 'empty'
            return (
              <button
                key={n}
                ref={(el) => { refs.current[n] = el }}
                type="button"
                role="radio"
                aria-checked={checked === n}
                aria-label={`${n} sur 10`}
                tabIndex={n === tabbable ? 0 : -1}
                aria-disabled={disabled || undefined}
                onClick={() => click(n)}
                onMouseMove={(e) => { const v = hoverValue(e, n); if (v !== hover) preview(v) }}
                className="grid cursor-pointer size-11 min-h-11 min-w-11 place-items-center rounded-lg text-amber-600 focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-1 focus-visible:outline-ink"
              >
                <Star fill={fill} uid={`${uid}-${n}`} />
              </button>
            )
          })}
        </div>
      ))}
    </div>
  )
}
