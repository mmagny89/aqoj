import { useEffect, useState } from 'react'
import { Link, Navigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { deleteRecommendation, getSentRecommendations } from '../api'
import { ErrorMessage } from '../components/forms'

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' })

/* « Mes envois » (F22) : les recommandations non expirées de l'animateur. Jamais l'identité du destinataire :
   « tous les membres » ou « un membre ». Le serveur reste seul juge des droits. */
export default function SentRecommendationsPage() {
  const { user } = useAuth()
  const allowed = Boolean(user?.isAnimator || user?.isAdmin)
  const [items, setItems] = useState(null)
  const [error, setError] = useState('')
  const [pending, setPending] = useState(false)

  useEffect(() => {
    if (!allowed) return undefined
    let cancelled = false
    getSentRecommendations()
      .then(res => { if (!cancelled) setItems(res?.items ?? []) })
      .catch(e => { if (!cancelled) { setError(e.message); setItems([]) } })
    return () => { cancelled = true }
  }, [allowed])

  if (!allowed) return <Navigate to="/" replace />

  const remove = async (id) => {
    if (pending) return
    setPending(true)
    setError('')
    try {
      await deleteRecommendation(id)
      setItems(list => list.filter(item => item.id !== id))
    } catch (e) {
      setError(e.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <main className="mx-auto flex max-w-3xl flex-col gap-4 px-4 py-6 lg:px-10">
      <h1 className="font-display text-3xl">Mes envois</h1>
      <p className="max-w-prose text-stone-700">
        Vos recommandations encore valables (60 jours). Vous ne voyez pas qui les a reçues.
      </p>
      <ErrorMessage>{error}</ErrorMessage>
      {items === null ? <p role="status">Chargement…</p> : items.length === 0 ? (
        <p>Aucun envoi en cours. Ouvrez la fiche d’un jeu et choisissez « Conseiller ce jeu ».</p>
      ) : (
        <ul aria-label="Mes envois" className="m-0 flex list-none flex-col gap-2 p-0">
          {items.map(item => (
            <li key={item.id} className="flex flex-wrap items-start gap-2 rounded-xl border-[3px] border-ink bg-cream px-3 py-2">
              <div className="min-w-0 flex-1">
                <Link to={`/games/${item.game.id}`} className="font-bold text-brand-blue underline underline-offset-4 break-words">
                  {item.game.name}
                </Link>
                <p className="m-0 text-sm text-stone-700">
                  {item.target === 'all' ? 'Tous les membres' : 'Un membre'} · signé « {item.authorName} » · {dateFormat.format(new Date(item.createdAt))}
                </p>
                {item.note && <p className="mt-1 whitespace-pre-line break-words">{item.note}</p>}
              </div>
              <button
                type="button"
                disabled={pending}
                aria-label={`Retirer l’envoi pour ${item.game.name}`}
                onClick={() => remove(item.id)}
                className="min-h-11 px-2 font-bold text-brand-blue underline underline-offset-4"
              >
                Retirer
              </button>
            </li>
          ))}
        </ul>
      )}
    </main>
  )
}
