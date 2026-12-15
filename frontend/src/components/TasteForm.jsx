import { useState } from 'react'
import { saveTaste } from '../api'
import { FAMILIES, TASTES_MAX, familyLabel, isFamily } from '../utils/verbes'

// Les huit familles grand public ; six au plus sont retenues (règle de l'API).
const TASTES = Object.keys(FAMILIES)
export { TASTES_MAX }

/**
 * Questionnaire de goûts : jusqu'à six familles, enregistrés sur le compte.
 * `allowEmpty` permet de tout décocher pour effacer ses goûts (page du compte).
 */
export default function TasteForm({ initial, onSaved, allowEmpty = false, labelledBy }) {
  const [selected, setSelected] = useState(() => initial.filter(isFamily))
  const [saving, setSaving]     = useState(false)
  const [error, setError]       = useState(null)
  const [saved, setSaved]       = useState(false)

  const [limit, setLimit]   = useState(false)

  const toggle = (key) => {
    setSaved(false)
    // Un septième choix est refusé avec un message, pas en silence.
    if (!selected.includes(key) && selected.length >= TASTES_MAX) { setLimit(true); return }
    setLimit(false)
    setSelected(prev => prev.includes(key) ? prev.filter(k => k !== key) : [...prev, key])
  }

  const submit = (event) => {
    event.preventDefault()
    setSaving(true)
    setError(null)
    saveTaste(selected)
      .then(result => { setSaved(true); onSaved?.(result) })
      .catch(() => setError('Impossible d’enregistrer vos goûts, réessayez.'))
      .finally(() => setSaving(false))
  }

  return (
    <form onSubmit={submit} aria-labelledby={labelledBy} className="flex flex-col gap-4">
      <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
        {TASTES.map(key => {
          const on = selected.includes(key)
          return (
            <li key={key}>
              <button type="button" className="chip" aria-pressed={on} aria-disabled={!on && selected.length >= TASTES_MAX ? 'true' : undefined} onClick={() => toggle(key)}>
                {familyLabel(key)}
              </button>
            </li>
          )
        })}
      </ul>
      {limit && <p role="alert" className="font-bold text-brand-red">Six goûts au plus : retirez-en un pour en choisir un autre.</p>}
      {error && <p role="alert" className="font-bold text-brand-red">{error}</p>}
      {saved && <p role="status" className="font-bold text-brand-green">Goûts enregistrés.</p>}
      <div>
        <button type="submit" className="btn btn-primary" disabled={saving || (!allowEmpty && selected.length === 0)}>
          {saving ? 'Enregistrement…' : 'Enregistrer mes goûts'}
        </button>
      </div>
    </form>
  )
}
