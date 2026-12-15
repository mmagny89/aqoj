import { useEffect, useId, useState } from 'react'
import { Link } from 'react-router-dom'
import { getSentRecommendations, sendRecommendation } from '../api'
import ActionDialog from './ActionDialog'
import { ErrorMessage, inputClass } from './forms'

const NAME_MAX = 30
const NOTE_MAX = 280

/* « Conseiller ce jeu » (F22), pour les animateurs : un membre (par son e-mail) ou tous, une signature (pré-remplie
   avec la dernière) et un mot facultatif. Le serveur répond pareil que l'adresse corresponde ou non à un membre actif,
   d'où le message « Envoyée si… » : on ne dit jamais si le compte existe. Le serveur reste seul juge des droits. */
export default function RecommendGame({ gameId, dialogOpen = false, onDialogClose }) {
  // Avec `onDialogClose` (fiche d'un jeu), le formulaire s'ouvre en fenêtre depuis le menu « Plus d'actions ».
  const inDialog = typeof onDialogClose === 'function'
  const [localOpen, setOpen] = useState(false)
  const open = inDialog ? dialogOpen : localOpen
  const [target, setTarget] = useState('member')
  const [email, setEmail] = useState('')
  const [name, setName] = useState('')
  const [note, setNote] = useState('')
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const ids = { email: useId(), name: useId(), note: useId(), error: useId() }

  // Signature pré-remplie : on ne la lit qu'à l'ouverture du formulaire.
  useEffect(() => {
    if (!open) return undefined
    let cancelled = false
    getSentRecommendations()
      .then(res => { if (!cancelled && res?.lastAuthorName) setName(current => current || res.lastAuthorName) })
      .catch(() => {})
    return () => { cancelled = true }
  }, [open])

  const submit = async (e) => {
    e.preventDefault()
    if (pending) return
    setPending(true)
    setError('')
    setDone('')
    try {
      await sendRecommendation({
        gameId,
        recipient: target === 'all' ? 'all' : { email: email.trim() },
        authorName: name,
        note: note.trim() || undefined,
      })
      setDone(target === 'all' ? 'Envoyée à tous les membres.' : 'Envoyée si l’adresse correspond à un membre actif.')
      setEmail('')
      setNote('')
    } catch (err) {
      setError(err.message || 'L’envoi n’a pas pu être fait.')
    } finally {
      setPending(false)
    }
  }

  const form = (
    <form className="mt-2 space-y-3" onSubmit={submit}>
      <fieldset className="m-0 border-0 p-0">
        <legend className="mb-1 font-bold">À qui ?</legend>
        <div className="flex flex-wrap gap-x-6">
          <label className="flex min-h-11 cursor-pointer items-center gap-2">
            <input type="radio" name={`cible-${gameId}`} checked={target === 'member'} onChange={() => setTarget('member')} className="h-6 w-6 accent-brand-green" />
            Un membre
          </label>
          <label className="flex min-h-11 cursor-pointer items-center gap-2">
            <input type="radio" name={`cible-${gameId}`} checked={target === 'all'} onChange={() => setTarget('all')} className="h-6 w-6 accent-brand-green" />
            Tous les membres
          </label>
        </div>
      </fieldset>
      {target === 'member' && (
        <div>
          <label htmlFor={ids.email} className="mb-1 block font-bold">Adresse e-mail du membre</label>
          <input
            id={ids.email}
            type="email"
            required
            autoComplete="off"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            className={inputClass}
          />
        </div>
      )}
      <div>
        <label htmlFor={ids.name} className="mb-1 block font-bold">
          Signature <span className="font-normal text-stone-600">(2 à {NAME_MAX} caractères, vue du destinataire)</span>
        </label>
        <input
          id={ids.name}
          type="text"
          required
          minLength={2}
          maxLength={NAME_MAX}
          autoComplete="off"
          value={name}
          onChange={(e) => setName(e.target.value)}
          className={inputClass}
        />
      </div>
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
        <button type="submit" disabled={pending} className="btn btn-primary min-h-11">Envoyer</button>
        <p role="status" className="text-sm font-bold text-brand-green">{done}</p>
      </div>
      {target === 'member' && (
        <p className="text-sm text-stone-600">Envoyée si l’adresse correspond à un membre actif : on ne vous dira pas si le compte existe.</p>
      )}
    </form>
  )

  if (inDialog) {
    return (
      <ActionDialog open={dialogOpen} title="Conseiller ce jeu" onClose={() => { setDone(''); setError(''); onDialogClose() }}>
        {form}
        <Link to="/animation/mes-envois" className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">
          Voir mes envois
        </Link>
      </ActionDialog>
    )
  }

  return (
    <section aria-label="Conseiller ce jeu" className="mt-3 max-w-prose rounded-xl border-[3px] border-ink bg-paper px-4 py-3">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
        <button
          type="button"
          aria-expanded={open}
          onClick={() => setOpen(o => !o)}
          className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4"
        >
          Conseiller ce jeu
        </button>
        <Link to="/animation/mes-envois" className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">
          Mes envois
        </Link>
      </div>
      {open && form}
    </section>
  )
}
