import { useEffect, useState } from 'react'
import { clearGameFeedback, getReferenceGames, saveTaste, setGameFeedback } from '../api'
import { useMyGames } from '../context/MyGamesContext'
import { TASTES_MAX, isFamily } from '../utils/verbes'
import ReferenceGrid from './ReferenceGrid'
import TasteForm from './TasteForm'

/* Familles retenues d'après les jeux cochés : les plus fréquentes d'abord, six au plus (règle de l'API). */
export function familiesOf(games) {
  const counts = new Map()
  for (const game of games) for (const key of (game.families ?? []).filter(isFamily)) counts.set(key, (counts.get(key) ?? 0) + 1)
  return [...counts.entries()].sort((a, b) => b[1] - a[1]).slice(0, TASTES_MAX).map(([key]) => key)
}

/**
 * Goûts par les jeux repères : le membre coche ceux qu'il a aimés (verdict « j'ai aimé »), et ses familles de goûts
 * en sont déduites. Même écran à l'accueil de première connexion et dans Mon compte. Sans jeux repères, on
 * retombe sur le choix direct des familles. `onSaved` est appelé après l'enregistrement.
 */
export default function TasteGames({ declared = [], allowEmpty = false, labelledBy, onSaved, submitLabel = 'Enregistrer mes goûts' }) {
  const [games, setGames] = useState(null)
  const [initial, setInitial] = useState(() => new Set())
  const [selected, setSelected] = useState(() => new Set())
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)
  const myGames = useMyGames()

  useEffect(() => {
    let cancelled = false
    getReferenceGames()
      .then(list => {
        if (cancelled) return
        const liked = new Set((Array.isArray(list) ? list : []).filter(g => g.liked).map(g => g.id))
        setGames(Array.isArray(list) ? list : [])
        setInitial(liked)
        setSelected(new Set(liked))
      })
      .catch(() => { if (!cancelled) setGames([]) })
    return () => { cancelled = true }
  }, [])

  if (games === null) return <p role="status" className="text-stone-600">Chargement…</p>
  if (games.length === 0) return <TasteForm initial={declared} allowEmpty={allowEmpty} labelledBy={labelledBy} onSaved={onSaved} />

  const toggle = (game) => {
    setSaved(false)
    setSelected(prev => {
      const next = new Set(prev)
      if (next.has(game.id)) next.delete(game.id)
      else next.add(game.id)
      return next
    })
  }

  const save = async (event) => {
    event.preventDefault()
    setSaving(true)
    setError('')
    try {
      for (const game of games) {
        const was = initial.has(game.id)
        const now = selected.has(game.id)
        if (now === was) continue
        if (now) await setGameFeedback(game.id, 'played_liked')
        else await clearGameFeedback(game.id)
        myGames?.setVerdict(game.id, now ? 'played_liked' : null)
      }
      // Rien de coché et rien à retirer : les goûts déjà déclarés restent tels quels.
      if (selected.size > 0 || initial.size > 0) await saveTaste(familiesOf(games.filter(g => selected.has(g.id))))
      setInitial(new Set(selected))
      setSaved(true)
      onSaved?.()
    } catch {
      setError('Impossible d’enregistrer vos goûts, réessayez.')
    } finally {
      setSaving(false)
    }
  }

  const count = selected.size
  return (
    <form onSubmit={save} aria-labelledby={labelledBy} className="flex flex-col gap-4">
      <ReferenceGrid games={games} label="Jeux repères" actionLabel="Aimé" onToggle={toggle} selected={g => selected.has(g.id)} />
      <p role="status" className="badge bg-cream !text-base tabular-nums self-start">{count} jeu{count > 1 ? 'x' : ''} aimé{count > 1 ? 's' : ''}</p>
      {error && <p role="alert" className="font-bold text-brand-red">{error}</p>}
      {saved && <p role="status" className="font-bold text-brand-green">Goûts enregistrés.</p>}
      <div>
        <button type="submit" className="btn btn-primary" disabled={saving || (!allowEmpty && count === 0)}>
          {saving ? 'Enregistrement…' : submitLabel}
        </button>
      </div>
    </form>
  )
}
