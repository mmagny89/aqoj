import { useId, useState } from 'react'
import { Link } from 'react-router-dom'
import { putExplain, deleteExplain } from '../api'
import ActionDialog from './ActionDialog'
import { TeachIcon } from './icons'
import { ErrorMessage } from './forms'

/* « Qui peut m'expliquer ? » (F18). Liste des volontaires (noms saisis par eux, texte brut échappé par React, 20 au plus
   puis « et N autres », déjà triée et plafonnée par l'API) et, pour un jeu possédé, la case « Je veux bien expliquer ce jeu »,
   décochée par défaut. Cocher enregistre aussitôt, sous le nom affiché du compte (réglé dans Mon compte) ; décocher le retire. Le parent remonte le composant (`key`) quand la possession change.
   Avec `onDialogClose` (fiche d'un jeu), la page ne montre que les noms (et « Vous êtes volontaire ») : la case et le
   champ s'ouvrent en fenêtre (`dialogOpen`), depuis le menu « Plus d'actions ». */
export default function Explainers({ gameId, owned, explainers, explain, dialogOpen = false, onDialogClose }) {
  const inDialog = typeof onDialogClose === 'function'
  const names = explainers?.names ?? []
  const others = explainers?.others ?? 0
  const [volunteer, setVolunteer] = useState(Boolean(explain?.volunteer))
  const [name, setName] = useState(explain?.displayName ?? '')
  const [pending, setPending] = useState(false)
  const [error, setError] = useState('')
  const checkId = useId()
  const errorId = useId()

  if (names.length === 0 && others === 0 && !owned) return null

  const toggle = async (checked) => {
    if (pending) return
    setError('')
    setPending(true)
    try {
      if (checked) {
        const res = await putExplain(gameId)
        setName(res?.displayName ?? name)
        setVolunteer(true)
      } else {
        await deleteExplain(gameId)
        setVolunteer(false)
      }
    } catch (e) {
      setError(e.message || 'La modification n’a pas pu être enregistrée.')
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
          checked={volunteer}
          disabled={pending}
          onChange={(e) => toggle(e.target.checked)}
          className="h-6 w-6 shrink-0 accent-brand-green"
        />
        Je veux bien expliquer ce jeu
      </label>
      <p className="m-0 text-sm text-stone-600">
        {name ? `Les autres membres verront votre nom affiché : « ${name} ». ` : ''}
        <Link to="/compte#profil" className="font-bold text-brand-blue underline underline-offset-4">Modifier mon nom</Link>
      </p>
      <ErrorMessage id={errorId}>{error}</ErrorMessage>
    </div>
  )

  if (inDialog) {
    const close = () => { setError(''); onDialogClose() }
    return (
      <>
        {(names.length > 0 || others > 0 || volunteer) && (
          <section aria-label="Qui peut m’expliquer ce jeu" className="rounded-xl border-[3px] border-ink bg-paper px-4 py-2.5">
            <ExplainerList names={names} others={others} volunteer={volunteer} />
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
    <section aria-label="Qui peut m’expliquer ce jeu" className="rounded-xl border-[3px] border-ink bg-paper px-4 py-2.5">
      {(names.length > 0 || others > 0) && <ExplainerList names={names} others={others} volunteer={false} />}
      {owned && volunteerForm}
    </section>
  )
}

/* Volontaires en pastilles (initiale + prénom), « +N » pour le reste ; « Vous » en vert quand on s'est proposé. */
function ExplainerList({ names, others, volunteer }) {
  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
      <h2 className="m-0 flex items-center gap-2 font-display text-lg leading-tight">
        <TeachIcon aria-hidden="true" width={20} height={20} className="shrink-0" />
        Ils peuvent vous l’expliquer
      </h2>
      <ul className="m-0 flex list-none flex-wrap gap-1.5 p-0">
        {volunteer && (
          <li className="inline-flex items-center gap-1.5 rounded-full border-2 border-ink bg-brand-green py-0.5 pl-0.5 pr-2.5 text-sm font-bold text-paper">
            <span aria-hidden="true" className="grid h-6 w-6 place-items-center rounded-full bg-paper text-xs text-brand-green">✓</span>
            Vous
          </li>
        )}
        {names.map(name => (
          <li key={name} className="inline-flex items-center gap-1.5 rounded-full border-2 border-ink bg-cream py-0.5 pl-0.5 pr-2.5 text-sm font-bold">
            <span aria-hidden="true" className="grid h-6 w-6 place-items-center rounded-full bg-brand-yellow text-xs">{name.charAt(0).toUpperCase()}</span>
            {name}
          </li>
        ))}
        {others > 0 && (
          <li className="inline-flex items-center rounded-full border-2 border-ink/30 px-2.5 py-0.5 text-sm text-stone-700">
            et {others} {others > 1 ? 'autres' : 'autre'}
          </li>
        )}
      </ul>
    </div>
  )
}
