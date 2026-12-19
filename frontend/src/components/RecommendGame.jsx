import { useId, useState } from 'react'
import { deleteRecommendation, sendRecommendation } from '../api'
import ActionDialog from './ActionDialog'
import { ErrorMessage, inputClass } from './forms'

const NOTE_MAX = 280

/* Conseil de l'association (F22), le même pour tous les membres : un mot facultatif, sans signature, affichés sur la
   fiche du jeu et dans la rangée « Envie de Jouer vous conseille » de l'accueil. Aucun envoi, aucun destinataire.
   Fenêtre ouverte depuis la fiche, pour les animateurs ; `current` est le conseil en cours (ou null), `onSaved`
   relit la fiche. Le serveur reste seul juge des droits. */
export default function RecommendGame({ gameId, current = null, open = false, onClose, onSaved }) {
  const [note, setNote] = useState(current?.note ?? '')
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const ids = { note: useId(), error: useId() }

  const run = async (action, fallback) => {
    if (pending) return
    setPending(true)
    setError('')
    try {
      await action()
      onSaved?.()
      onClose()
    } catch (err) {
      setError(err.message || fallback)
    } finally {
      setPending(false)
    }
  }

  const submit = (e) => {
    e.preventDefault()
    run(() => sendRecommendation({ gameId, note: note.trim() || undefined }), 'Le conseil n’a pas pu être enregistré.')
  }

  return (
    <ActionDialog open={open} title={current ? 'Modifier le conseil de l’asso' : 'Conseiller ce jeu'} onClose={() => { setError(''); onClose() }}>
      <p className="m-0 text-stone-700">Le conseil s’affiche pour tous les membres, sur la fiche du jeu et sur l’accueil, pendant 60 jours.</p>
      <form className="space-y-3" onSubmit={submit}>
        <div>
          <label htmlFor={ids.note} className="mb-1 block font-bold">
            Votre mot <span className="font-normal text-stone-600">(facultatif, {note.length}/{NOTE_MAX})</span>
          </label>
          <textarea
            id={ids.note}
            rows={3}
            maxLength={NOTE_MAX}
            value={note}
            onChange={(e) => setNote(e.target.value)}
            className={`${inputClass} py-2`}
          />
        </div>
        <ErrorMessage id={ids.error}>{error}</ErrorMessage>
        <div className="flex flex-wrap items-center gap-3">
          <button type="submit" disabled={pending} className="btn btn-primary min-h-11">{current ? 'Mettre à jour' : 'Conseiller'}</button>
          {current?.canRemove && (
            <button
              type="button"
              disabled={pending}
              onClick={() => run(() => deleteRecommendation(current.id), 'Le conseil n’a pas pu être retiré.')}
              className="btn bg-paper min-h-11"
            >
              Retirer le conseil
            </button>
          )}
        </div>
      </form>
    </ActionDialog>
  )
}
