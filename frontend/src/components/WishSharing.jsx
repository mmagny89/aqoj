import { useEffect, useId, useState } from 'react'
import { deleteWishSharing, getWishSharing, putWishSharing } from '../api'
import { ErrorMessage } from './forms'

/* Réglage de « Mes envies de jeu » (F32) : montrer mes envies aux autres membres sous un nom saisi. Décoché par défaut ;
   décocher retire la visibilité sans toucher aux envies. Le nom montré est le nom affiché du compte. Jamais l'adresse e-mail. Le réglage vit dans « Mon compte » seulement. */
export default function WishSharing({ onChange }) {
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
    if (checked) {
      run(async () => { const s = await putWishSharing(); setName(s?.displayName ?? name) }, () => { setEnabled(true); onChange?.(true); setMessage('Vos envies sont visibles des autres membres.') })
      return
    }
    run(() => deleteWishSharing(), () => { setEnabled(false); onChange?.(false); setMessage('Vos envies ne sont plus visibles des autres membres.') })
  }

  if (!loaded) return null

  return (
    <section className="panel flex flex-col gap-3 p-5 sm:p-6" aria-labelledby="titre-partage-envies">
      <h2 id="titre-partage-envies" className="text-2xl">Partager mes envies de jeu</h2>
      <p className="text-stone-600">
        Les autres membres voient, parmi les jeux de leur propre ludothèque, ceux que vous aimeriez jouer, sous votre nom affiché
        {name ? ` (« ${name} »)` : ''}. Ni votre adresse, ni le reste de vos envies. Décochez pour arrêter : vos envies restent chez vous.
      </p>
      <label className="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
        <input id={checkId} type="checkbox" className="size-5" checked={enabled} disabled={saving} onChange={e => toggle(e.target.checked)} />
        Montrer mes envies aux autres membres
      </label>
      <ErrorMessage>{error}</ErrorMessage>
      {message && <p role="status" className="m-0 font-bold text-brand-green">{message}</p>}
    </section>
  )
}
