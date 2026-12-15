import { useState } from 'react'
import { VERBS, verbLabel } from '../utils/verbes'

/**
 * Filtres avancés : les 13 verbes d'action, en libellés courants, repliés au chargement.
 * Un bouton `aria-expanded` (clavier : Entrée ou Espace) déplie la liste ; chaque verbe est une puce `aria-pressed`.
 * Un verbe retenu reste compté dans le bouton même replié.
 */
export default function VerbFilters({ selected, onToggle, id = 'filtres-verbes', className = '' }) {
  const [open, setOpen] = useState(false)
  const count = selected.length

  return (
    <div className={`flex flex-col gap-2 ${className}`}>
      <button
        type="button"
        className="chip chip-sm self-start"
        aria-expanded={open}
        aria-controls={id}
        onClick={() => setOpen(v => !v)}
      >
        Filtres avancés{count > 0 && ` (${count})`}
        <span aria-hidden="true" className="ml-1.5">{open ? '−' : '+'}</span>
      </button>

      <div id={id} role="group" aria-label="Ce que l’on fait pendant la partie" hidden={!open} className="flex flex-wrap gap-1.5">
        {Object.keys(VERBS).map(key => (
          <button
            key={key}
            type="button"
            className="chip chip-sm"
            aria-pressed={selected.includes(key)}
            onClick={() => onToggle(key)}
          >
            {selected.includes(key) && <span aria-hidden="true" className="mr-1">✓</span>}
            {verbLabel(key)}
          </button>
        ))}
      </div>
    </div>
  )
}
