import { useEffect, useId, useState } from 'react'
import { Navigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { getReferenceGames, putReferenceGames, searchGames } from '../api'
import { ErrorMessage } from '../components/forms'

const MAX = 24

/* Recherche locale d'un jeu de base à ajouter (jamais d'appel à BGG) ; les jeux déjà choisis n'y figurent pas. */
function Finder({ chosen, onAdd, disabled }) {
  const id = useId()
  const [term, setTerm] = useState('')
  const [results, setResults] = useState([])
  const [error, setError] = useState('')
  const query = term.trim()

  useEffect(() => {
    if (query.length < 2) return undefined
    let cancelled = false
    const timer = setTimeout(() => {
      searchGames({ q: query, local: true })
        .then(games => { if (!cancelled) { setError(''); setResults(games) } })
        .catch(e => { if (!cancelled) setError(e.message) })
    }, 300)
    return () => { cancelled = true; clearTimeout(timer) }
  }, [query])

  const taken = new Set(chosen.map(g => g.id))
  const shown = (query.length < 2 ? [] : results).filter(g => !g.isExpansion && !taken.has(g.id)).slice(0, 8)

  return (
    <div>
      <label htmlFor={id} className="mb-1 block font-bold">Ajouter un jeu</label>
      <input
        id={id}
        type="search"
        value={term}
        onChange={e => setTerm(e.target.value)}
        placeholder="Tapez le nom du jeu : Catan, Dixit…"
        autoComplete="off"
        disabled={disabled}
        className="min-h-12 w-full rounded-xl border-[3px] border-ink bg-paper px-4 text-base placeholder:text-stone-400"
      />
      <ErrorMessage>{error}</ErrorMessage>
      {shown.length > 0 && (
        <ul aria-label="Résultats de la recherche" className="m-0 mt-2 flex list-none flex-col overflow-hidden rounded-xl border-[3px] border-ink bg-paper p-0">
          {shown.map(game => (
            <li key={game.id} className="border-b-2 border-ink/15 last:border-b-0">
              <button
                type="button"
                onClick={() => { onAdd(game); setTerm(''); setResults([]) }}
                className="flex min-h-11 w-full items-center justify-between gap-3 px-4 py-2 text-left hover:bg-amber-100"
              >
                <span className="min-w-0 break-words font-bold">Ajouter {game.name}</span>
                <span className="shrink-0 text-sm text-stone-600">{game.yearPublished ?? ''}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

/* « Jeux repères » (F19) : la douzaine de jeux connus qui sert de questionnaire de goûts. Réservé aux animateurs ;
   le serveur reste seul juge des droits. Liste vide enregistrée = retour au repli calculé. */
export default function ReferenceGamesPage() {
  const { user } = useAuth()
  const allowed = Boolean(user?.isAnimator || user?.isAdmin)
  const [games, setGames] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [pending, setPending] = useState(false)
  const [dirty, setDirty] = useState(false)

  useEffect(() => {
    if (!allowed) return undefined
    let cancelled = false
    getReferenceGames()
      .then(list => { if (!cancelled) setGames(list) })
      .catch(e => { if (!cancelled) { setError(e.message); setGames([]) } })
    return () => { cancelled = true }
  }, [allowed])

  if (!allowed) return <Navigate to="/" replace />

  const change = (next) => { setGames(next); setDirty(true); setNotice('') }
  const move = (index, delta) => {
    const next = [...games]
    ;[next[index], next[index + delta]] = [next[index + delta], next[index]]
    change(next)
  }
  const remove = (index) => change(games.filter((_, i) => i !== index))

  const save = async () => {
    if (pending) return
    setPending(true)
    setError('')
    try {
      await putReferenceGames(games.map(g => g.id))
      setDirty(false)
      setNotice('Liste enregistrée.')
    } catch (e) {
      setError(e.message)
    } finally {
      setPending(false)
    }
  }

  const list = games ?? []
  const full = list.length >= MAX

  return (
    <main className="mx-auto flex max-w-3xl flex-col gap-4 px-4 py-6 lg:px-10">
      <h1 className="font-display text-3xl">Jeux repères</h1>
      <p className="max-w-prose text-stone-700">
        Les jeux connus que les nouveaux membres voient pour dire ce qu’ils aiment : {MAX} au plus, dans l’ordre ci-dessous.
        Une liste vide revient au choix automatique, d’après les ludothèques des membres.
      </p>

      <section className="panel flex flex-col gap-4 p-4" aria-label="Choix des jeux repères">
        <Finder chosen={list} onAdd={game => change([...list, game])} disabled={full || games === null} />
        {full && <p role="status" className="font-bold">Vingt-quatre jeux : retirez-en un pour en ajouter.</p>}

        {games === null ? <p role="status">Chargement…</p> : list.length === 0 ? (
          <p>Aucun jeu choisi : le questionnaire utilise le choix automatique.</p>
        ) : (
          <ol className="m-0 flex list-none flex-col gap-2 p-0" aria-label="Jeux repères, dans l’ordre">
            {list.map((game, index) => (
              <li key={game.id} className="flex flex-wrap items-center gap-2 rounded-xl border-[3px] border-ink bg-cream px-3 py-2">
                <span className="w-7 font-display text-lg" aria-hidden="true">{index + 1}</span>
                <strong className="min-w-0 flex-1 break-words">{game.name}</strong>
                <button type="button" className="btn btn-secondary min-h-11 min-w-11" disabled={index === 0}
                  aria-label={`Monter ${game.name}`} onClick={() => move(index, -1)}>↑</button>
                <button type="button" className="btn btn-secondary min-h-11 min-w-11" disabled={index === list.length - 1}
                  aria-label={`Descendre ${game.name}`} onClick={() => move(index, 1)}>↓</button>
                <button type="button" className="min-h-11 px-2 font-bold text-brand-blue underline underline-offset-4"
                  aria-label={`Retirer ${game.name}`} onClick={() => remove(index)}>Retirer</button>
              </li>
            ))}
          </ol>
        )}

        <ErrorMessage>{error}</ErrorMessage>
        {notice && <p role="status" className="font-bold">{notice}</p>}
        <div>
          <button type="button" className="btn" onClick={save} disabled={pending || games === null || !dirty}>
            {pending ? 'Enregistrement…' : 'Enregistrer la liste'}
          </button>
        </div>
      </section>
    </main>
  )
}
