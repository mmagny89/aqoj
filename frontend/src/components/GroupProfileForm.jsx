import { useEffect, useState } from 'react'
import { getGroupProfile, putGroupProfile } from '../api'
import { ErrorMessage } from './forms'

/* Réglage de « On joue à plusieurs ? » dans Mon compte : le refus de figurer parmi les invités proposables. Le nom montré
   est le nom affiché du compte (DisplayNameForm). Jamais l'adresse e-mail. La case s'enregistre d'elle-même, sans bouton. */
export default function GroupProfileForm() {
  const [loaded, setLoaded] = useState(false)
  const [refused, setRefused] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    let cancelled = false
    getGroupProfile()
      .then(p => { if (!cancelled) setRefused(Boolean(p?.refused)) })
      .catch(e => { if (!cancelled) setError(e.message) })
      .finally(() => { if (!cancelled) setLoaded(true) })
    return () => { cancelled = true }
  }, [])

  // Revient en arrière si le serveur refuse.
  const toggle = async (next) => {
    setError('')
    setMessage('')
    setRefused(next)
    setSaving(true)
    try {
      const p = await putGroupProfile({ refused: next })
      setRefused(p.refused)
      setMessage(p.refused ? 'Vous n’êtes plus proposé comme invité.' : 'Vous pouvez être proposé comme invité.')
    } catch (err) {
      setRefused(!next)
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <section className="panel flex flex-col gap-3 p-5 sm:p-6" aria-labelledby="titre-groupe-compte">
      <h2 id="titre-groupe-compte" className="text-2xl">Être invité dans « On joue à plusieurs ? »</h2>
      <p className="text-stone-600">
        Les autres membres peuvent vous choisir comme invité sous votre nom affiché : seul ce nom est visible, jamais votre
        adresse, vos jeux ni vos notes. Cochez la case pour ne pas être proposé.
      </p>
      {!loaded ? <p role="status" className="text-stone-600">Chargement…</p> : (
        <div className="flex flex-col gap-2">
          <label className="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
            <input type="checkbox" className="size-5" checked={refused} disabled={saving} onChange={e => toggle(e.target.checked)} />
            Ne pas me proposer comme invité
          </label>
          <ErrorMessage>{error}</ErrorMessage>
          {message && <p role="status" className="m-0 font-bold text-brand-green">{message}</p>}
        </div>
      )}
    </section>
  )
}
