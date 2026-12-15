import { useId, useState } from 'react'
import { putAssociationNote } from '../api'
import { ErrorMessage, inputClass } from './forms'

const MAX = 280

/* « Le mot de l'asso » (F15) : texte brut (React l'échappe), absent = rien. Les animateurs et admins voient en plus
   un petit formulaire (`canEdit`, déjà exclu pour une extension). Le serveur reste seul juge des droits. */
export default function AssociationNote({ gameId, note, canEdit }) {
  const [saved, setSaved] = useState(note ?? null)
  const [draft, setDraft] = useState(note ?? '')
  const [editing, setEditing] = useState(false)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const fieldId = useId()

  if (!saved && !canEdit) return null

  const submit = async (next) => {
    if (pending) return
    setPending(true)
    setError('')
    try {
      const res = await putAssociationNote(gameId, next)
      const value = res?.associationNote ?? null
      setSaved(value)
      setDraft(value ?? '')
      setEditing(false)
    } catch (e) {
      setError(e.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <section aria-label="Le mot de l’asso" className="mt-3 max-w-prose rounded-xl border-[3px] border-ink bg-cream px-4 py-3">
      {saved && (
        <>
          <h2 className="font-display text-lg leading-tight">Le mot de l’asso</h2>
          <p className="mt-1 whitespace-pre-line break-words text-base">{saved}</p>
        </>
      )}
      {canEdit && !editing && (
        <button
          type="button"
          onClick={() => setEditing(true)}
          className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4"
        >
          {saved ? 'Modifier le mot de l’asso' : 'Ajouter un mot de l’asso'}
        </button>
      )}
      {canEdit && editing && (
        <form
          className="mt-2 space-y-2"
          onSubmit={(e) => { e.preventDefault(); submit(draft) }}
        >
          <label htmlFor={fieldId} className="block font-bold">
            Mot de l’asso <span className="font-normal text-stone-600">({draft.length}/{MAX})</span>
          </label>
          <textarea
            id={fieldId}
            rows={3}
            maxLength={MAX}
            value={draft}
            onChange={(e) => setDraft(e.target.value)}
            className={`${inputClass} py-2`}
          />
          <ErrorMessage>{error}</ErrorMessage>
          <div className="flex flex-wrap gap-2">
            <button type="submit" disabled={pending} className="btn btn-primary">Enregistrer</button>
            {saved && (
              <button type="button" disabled={pending} onClick={() => submit(null)} className="btn">Supprimer</button>
            )}
            <button type="button" disabled={pending} onClick={() => { setEditing(false); setDraft(saved ?? ''); setError('') }} className="btn">
              Annuler
            </button>
          </div>
        </form>
      )}
    </section>
  )
}
