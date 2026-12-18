import { useEffect, useState } from 'react'
import { getGroupProfile, putGroupProfile } from '../api'
import { ErrorMessage, Field } from './forms'

/* Réglage de « On joue à plusieurs ? » dans Mon compte : le nom sous lequel les autres membres peuvent me choisir comme invité
   (facultatif : sans nom, personne ne peut) et le refus d'y figurer. Jamais l'adresse e-mail. */
export default function GroupProfileForm() {
  const [loaded, setLoaded] = useState(false)
  const [name, setName] = useState('')
  const [refused, setRefused] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    let cancelled = false
    getGroupProfile()
      .then(p => { if (!cancelled) { setName(p?.displayName ?? ''); setRefused(Boolean(p?.refused)) } })
      .catch(e => { if (!cancelled) setError(e.message) })
      .finally(() => { if (!cancelled) setLoaded(true) })
    return () => { cancelled = true }
  }, [])

  const save = async (e) => {
    e.preventDefault()
    setError('')
    setMessage('')
    setSaving(true)
    try {
      const p = await putGroupProfile({ displayName: name.trim() || null, refused })
      setName(p.displayName ?? '')
      setRefused(p.refused)
      setMessage('Réglage enregistré.')
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <section className="panel flex flex-col gap-3 p-5 sm:p-6" aria-labelledby="titre-groupe-compte">
      <h2 id="titre-groupe-compte" className="text-2xl">Être invité dans « On joue à plusieurs ? »</h2>
      <p className="text-stone-600">
        Avec un nom affiché, les autres membres peuvent vous choisir comme invité : seul ce nom est visible, jamais votre
        adresse, vos jeux ni vos notes. Sans nom, personne ne peut vous choisir.
      </p>
      {!loaded ? <p role="status" className="text-stone-600">Chargement…</p> : (
        <form onSubmit={save} className="flex flex-col gap-3">
          <Field label="Nom affiché" hint="(facultatif, 2 à 30 caractères)" maxLength={30} autoComplete="off" value={name} onChange={e => setName(e.target.value)} />
          <label className="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
            <input type="checkbox" className="size-5" checked={refused} onChange={e => setRefused(e.target.checked)} />
            Ne pas me proposer, même avec un nom affiché
          </label>
          <ErrorMessage>{error}</ErrorMessage>
          {message && <p role="status" className="font-bold text-brand-green">{message}</p>}
          <div>
            <button type="submit" disabled={saving} className="btn btn-secondary">{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
          </div>
        </form>
      )}
    </section>
  )
}
