import { useId, useState } from 'react'
import { putExplain, deleteExplain } from '../api'
import ActionDialog from './ActionDialog'
import { ErrorMessage, inputClass } from './forms'

const NAME_MAX = 30

/* « Qui peut m'expliquer ? » (F18). Liste des volontaires (noms saisis par eux, texte brut échappé par React, 20 au plus
   puis « et N autres », déjà triée et plafonnée par l'API) et, pour un jeu possédé, la case « Je veux bien expliquer ce jeu »,
   décochée par défaut. Cocher ouvre le champ du nom (pré-rempli par l'API) ; le volontariat n'existe qu'une fois enregistré.
   Décocher le retire aussitôt. Le parent remonte le composant (`key`) quand la possession change.
   Avec `onDialogClose` (fiche d'un jeu), la page ne montre que les noms (et « Vous êtes volontaire ») : la case et le
   champ s'ouvrent en fenêtre (`dialogOpen`), depuis le menu « Plus d'actions ». */
export default function Explainers({ gameId, owned, explainers, explain, dialogOpen = false, onDialogClose }) {
  const inDialog = typeof onDialogClose === 'function'
  const names = explainers?.names ?? []
  const others = explainers?.others ?? 0
  const [volunteer, setVolunteer] = useState(Boolean(explain?.volunteer))
  const [open, setOpen] = useState(Boolean(explain?.volunteer))
  const [name, setName] = useState(explain?.displayName ?? '')
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)
  const checkId = useId()
  const nameId = useId()
  const errorId = useId()

  if (names.length === 0 && others === 0 && !owned) return null

  const toggle = async (checked) => {
    if (pending) return
    setError('')
    setSaved(false)
    if (checked) {
      setOpen(true)
      return
    }
    if (!volunteer) {
      setOpen(false)
      return
    }
    setPending(true)
    try {
      await deleteExplain(gameId)
      setVolunteer(false)
      setOpen(false)
    } catch (e) {
      setError(e.message || 'La modification n’a pas pu être enregistrée.')
    } finally {
      setPending(false)
    }
  }

  const submit = async (e) => {
    e.preventDefault()
    if (pending) return
    setPending(true)
    setError('')
    setSaved(false)
    try {
      const res = await putExplain(gameId, name)
      setName(res?.displayName ?? name)
      setVolunteer(true)
      setSaved(true)
    } catch (err) {
      setError(err.message || 'La modification n’a pas pu être enregistrée.')
    } finally {
      setPending(false)
    }
  }

  const volunteerForm = (
        <div className={!inDialog && (names.length > 0 || others > 0) ? 'mt-2' : ''}>
          <label htmlFor={checkId} className="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
            <input
              id={checkId}
              type="checkbox"
              checked={open}
              disabled={pending}
              onChange={(e) => toggle(e.target.checked)}
              className="h-6 w-6 shrink-0 accent-brand-green"
            />
            Je veux bien expliquer ce jeu
          </label>
          {open && (
            <form className="mt-2 space-y-2" onSubmit={submit}>
              <label htmlFor={nameId} className="block font-bold">
                Nom affiché <span className="font-normal text-stone-600">(2 à {NAME_MAX} caractères, visible des autres membres)</span>
              </label>
              <input
                id={nameId}
                type="text"
                value={name}
                maxLength={NAME_MAX}
                autoComplete="off"
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined}
                onChange={(e) => { setName(e.target.value); setSaved(false) }}
                className={inputClass}
              />
              <ErrorMessage id={errorId}>{error}</ErrorMessage>
              <div className="flex flex-wrap items-center gap-3">
                <button type="submit" disabled={pending} className="btn btn-primary min-h-11">
                  {volunteer ? 'Modifier mon nom' : 'Enregistrer'}
                </button>
                <p role="status" className="text-sm font-bold text-brand-green">{saved ? 'Enregistré' : ''}</p>
              </div>
            </form>
          )}
        </div>
  )

  if (inDialog) {
    const close = () => { setError(''); setSaved(false); onDialogClose() }
    return (
      <>
        {(names.length > 0 || others > 0 || volunteer) && (
          <section aria-label="Qui peut m’expliquer ce jeu" className="mt-3 max-w-prose rounded-xl border-[3px] border-ink bg-paper px-4 py-3">
            {(names.length > 0 || others > 0) && (
              <>
                <h2 className="font-display text-lg leading-tight">Ils peuvent vous l’expliquer</h2>
                <p className="mt-1 break-words text-base">
                  {names.join(', ')}
                  {others > 0 && `${names.length > 0 ? ' ' : ''}et ${others} ${others > 1 ? 'autres' : 'autre'}`}
                </p>
              </>
            )}
            {volunteer && <p className="m-0 mt-1 font-bold text-brand-green">Vous vous proposez de l’expliquer.</p>}
          </section>
        )}
        {owned && (
          <ActionDialog open={dialogOpen} title="Je veux bien expliquer ce jeu" onClose={close}>
            {volunteerForm}
          </ActionDialog>
        )}
      </>
    )
  }

  return (
    <section aria-label="Qui peut m’expliquer ce jeu" className="mt-3 max-w-prose rounded-xl border-[3px] border-ink bg-paper px-4 py-3">
      {(names.length > 0 || others > 0) && (
        <>
          <h2 className="font-display text-lg leading-tight">Ils peuvent vous l’expliquer</h2>
          <p className="mt-1 break-words text-base">
            {names.join(', ')}
            {others > 0 && `${names.length > 0 ? ' ' : ''}et ${others} ${others > 1 ? 'autres' : 'autre'}`}
          </p>
        </>
      )}
      {owned && volunteerForm}
    </section>
  )
}
