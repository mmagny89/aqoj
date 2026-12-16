import { useId, useState } from 'react'
import { putAssociationNote } from '../api'
import ActionDialog from './ActionDialog'
import { NoteIcon } from './icons'
import { ErrorMessage, inputClass } from './forms'

const MAX = 280

/* « Bon à savoir » (F15, ancien « mot de l'asso ») : texte brut (React l'échappe), absent = rien. Les animateurs et admins voient en plus
   un petit formulaire (`canEdit`, déjà exclu pour une extension). Le serveur reste seul juge des droits.
   Avec `onDialogClose` (fiche d'un jeu), la page ne montre que le mot : le formulaire s'ouvre en fenêtre (`dialogOpen`),
   déclenchée par le menu « Plus d'actions ». */
export default function AssociationNote({ gameId, note, canEdit, dialogOpen = false, onDialogClose }) {
  const inDialog = typeof onDialogClose === 'function'
  const [saved, setSaved] = useState(note ?? null)
  const [draft, setDraft] = useState(note ?? '')
  const [localEditing, setEditing] = useState(false)
  const editing = inDialog ? dialogOpen : localEditing
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const fieldId = useId()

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
      if (inDialog) onDialogClose()
    } catch (e) {
      setError(e.message)
    } finally {
      setPending(false)
    }
  }

  const form = (
    <form
      className="mt-2 space-y-2"
      onSubmit={(e) => { e.preventDefault(); submit(draft) }}
    >
      <label htmlFor={fieldId} className="block font-bold">
        Bon à savoir <span className="font-normal text-stone-600">({draft.length}/{MAX})</span>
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
        <button type="button" disabled={pending} onClick={() => { setEditing(false); setDraft(saved ?? ''); setError(''); if (inDialog) onDialogClose() }} className="btn">
          Annuler
        </button>
      </div>
    </form>
  )

  return (
    <>
      {(saved || (canEdit && !inDialog)) && (
        <section aria-label="Bon à savoir" className="rounded-xl border-[3px] border-ink bg-cream px-4 py-2.5">
          {saved && (
            <>
              <h2 className="m-0 flex items-center gap-2 font-display text-lg leading-tight">
                <NoteIcon aria-hidden="true" width={20} height={20} className="shrink-0" />
                Bon à savoir
              </h2>
              <p className="mt-1 whitespace-pre-line break-words text-base">{saved}</p>
            </>
          )}
          {canEdit && !inDialog && !editing && (
            <button
              type="button"
              onClick={() => setEditing(true)}
              className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4"
            >
              {saved ? 'Modifier le « Bon à savoir »' : 'Ajouter un « Bon à savoir »'}
            </button>
          )}
          {canEdit && !inDialog && editing && form}
        </section>
      )}
      {canEdit && inDialog && (
        <ActionDialog open={dialogOpen} title="Bon à savoir" onClose={() => { setDraft(saved ?? ''); setError(''); onDialogClose() }}>
          {form}
        </ActionDialog>
      )}
    </>
  )
}
