import { useEffect, useId, useState } from 'react'
import { Link } from 'react-router-dom'
import InfoTip from './InfoTip'
import { deleteWishSharing, getWishSharing, putWishSharing } from '../api'
import { ErrorMessage, Field } from './forms'

/* Réglage de « Mes envies de jeu » (F32) : montrer mes envies aux autres membres sous un nom saisi. Décoché par défaut ;
   décocher retire la visibilité sans toucher aux envies. Jamais l'adresse e-mail. Le réglage complet vit dans « Mon compte » ;
   avec `compact`, les pages n'en gardent qu'une ligne d'état et le lien qui y mène. */
export default function WishSharing({ onChange, compact = false }) {
  const [loaded, setLoaded] = useState(false)
  const [enabled, setEnabled] = useState(false)
  const [name, setName] = useState('')
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [saving, setSaving] = useState(false)
  const checkId = useId()

  useEffect(() => {
    let cancelled = false
    getWishSharing()
      .then(s => { if (!cancelled) { setEnabled(Boolean(s?.enabled)); setName(s?.displayName ?? ''); onChange?.(Boolean(s?.enabled)) } })
      .catch(e => { if (!cancelled) setError(e.message) })
      .finally(() => { if (!cancelled) setLoaded(true) })
    return () => { cancelled = true }
    // Chargé une seule fois : `onChange` ne sert qu'à prévenir la page du réglage courant.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const run = async (action, done) => {
    setError('')
    setMessage('')
    setSaving(true)
    try {
      await action()
      done()
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  const toggle = (checked) => {
    if (checked) { setEnabled(true); return }
    run(() => deleteWishSharing(), () => { setEnabled(false); onChange?.(false); setMessage('Vos envies ne sont plus visibles des autres membres.') })
  }

  const save = (e) => {
    e.preventDefault()
    run(async () => { const s = await putWishSharing(name.trim()); setName(s.displayName); onChange?.(true) }, () => setMessage('Partage enregistré.'))
  }

  if (!loaded) return null

  if (compact) {
    return (
      <div className="mb-2 flex flex-wrap items-center gap-x-2">
        <p className="m-0 font-bold">
          {enabled ? `Envies visibles sous le nom « ${name} »` : 'Envies non partagées'}
        </p>
        <InfoTip label="À propos du partage de mes envies">
          {enabled
            ? 'Les autres membres voient, parmi les jeux de leur propre ludothèque, ceux que vous aimeriez jouer, avec ce nom. Jamais votre adresse.'
            : 'Les autres membres ne voient pas ce que vous aimeriez jouer. Vous pouvez l’activer, ce n’est pas obligatoire.'}
        </InfoTip>
        <Link to="/compte#profil" className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">Régler dans Mon compte</Link>
      </div>
    )
  }

  return (
    <form onSubmit={save} className="panel mb-4 flex flex-col gap-3 p-4" aria-label="Partage de mes envies">
      <div className="flex min-h-11 items-center gap-3">
        <input id={checkId} type="checkbox" className="size-5" checked={enabled} disabled={saving} onChange={e => toggle(e.target.checked)} />
        <label htmlFor={checkId} className="cursor-pointer font-bold">Montrer mes envies aux autres membres</label>
      </div>
      <p className="m-0 text-stone-600">
        Les autres membres voient, parmi les jeux de leur propre ludothèque, ceux que vous aimeriez jouer, avec le nom ci-dessous.
        Ni votre adresse, ni le reste de vos envies. Décochez pour arrêter : vos envies restent chez vous.
      </p>
      {enabled && (
        <>
          <Field label="Nom affiché" hint="(2 à 30 caractères)" maxLength={30} autoComplete="off" value={name} onChange={e => setName(e.target.value)} />
          <div>
            <button type="submit" disabled={saving} className="btn btn-secondary">{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
          </div>
        </>
      )}
      <ErrorMessage>{error}</ErrorMessage>
      {message && <p role="status" className="m-0 font-bold text-brand-green">{message}</p>}
    </form>
  )
}
