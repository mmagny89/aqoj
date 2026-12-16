import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { getRecommendations, getUserPreferences } from '../api'
import GameCard from '../components/GameCard'
import { FeedbackNotice } from '../components/GameFeedback'
import { useGameFeedback } from '../hooks/useGameFeedback'
import { NO_FILTERS, PLAYERS } from '../utils/contexte'

/* Assistant « Ce soir » (F21) : trois questions, trois jeux. Les réponses vivent dans l'adresse (rien n'est stocké) ;
   la correspondance ambiance → familles est côté serveur (`mood`). */

const BATCH = 3
const STEPS = ['1', '2', '3']
const DURATIONS = [
  { url: '30', label: '30 min', minutes: 30 },
  { url: '60', label: '1 h', minutes: 60 },
  { url: '120', label: '2 h', minutes: 120 },
  { url: 'tout', label: 'Peu importe', minutes: null },
]
const MOODS = [
  { key: 'calme', label: 'Calme et réflexion' },
  { key: 'rires', label: 'Rires et ambiance' },
  { key: 'ensemble', label: 'Tous ensemble' },
  { key: 'peu_importe', label: 'Peu importe' },
]

/** La table enregistrée (15 à 240 min) ramenée à la durée proposée la plus proche. */
const durationFromTable = (minutes) => {
  if (!minutes) return null
  return minutes <= 45 ? '30' : minutes <= 90 ? '60' : '120'
}

const linkClass = 'inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4'

function Choice({ pressed, onClick, children }) {
  return (
    <button type="button" aria-pressed={pressed} onClick={onClick} className="chip !min-h-11 min-w-11 justify-center px-4 text-lg">
      {children}
    </button>
  )
}

export default function CeSoirPage() {
  const [params, setParams] = useSearchParams()
  const feedback = useGameFeedback()
  const titleRef = useRef(null)
  const [prefill, setPrefill] = useState({ players: null, duration: null })
  const [relax, setRelax] = useState({ mood: false, catalog: false })
  const [state, setState] = useState({ status: 'idle', items: [], moodFamilies: null })
  const [shown, setShown] = useState(() => new Set())

  const step = params.get('etape') ?? '1'
  const answers = {
    players: PLAYERS.includes(Number(params.get('joueurs'))) ? Number(params.get('joueurs')) : prefill.players,
    duration: DURATIONS.some(d => d.url === params.get('duree')) ? params.get('duree') : prefill.duration,
    mood: MOODS.some(m => m.key === params.get('ambiance')) ? params.get('ambiance') : null,
  }
  const isResult = step === 'resultat'

  // Valeurs de départ : la table enregistrée, lue seulement (l'assistant ne l'écrit jamais).
  useEffect(() => {
    let current = true
    getUserPreferences().then(prefs => {
      if (!current || !prefs?.table) return
      setPrefill({ players: prefs.table.players ?? null, duration: durationFromTable(prefs.table.maxTime) })
    }).catch(() => {})
    return () => { current = false }
  }, [])

  // Focus sur le titre à chaque écran.
  useEffect(() => { titleRef.current?.focus() }, [step])

  const go = (next, patch = {}) => {
    // Une réponse modifiée repart d'une recherche neuve : ni élargissement ni jeux déjà vus ne survivent à un autre contexte.
    const current = { joueurs: answers.players, duree: answers.duration, ambiance: answers.mood }
    if (Object.entries(patch).some(([k, v]) => k in current && String(current[k]) !== String(v))) {
      setRelax({ mood: false, catalog: false })
      setShown(new Set())
      setState({ status: 'idle', items: [], moodFamilies: null })
    }
    applyParams(next, patch)
  }

  const applyParams = (next, patch) => setParams(prev => {
    const out = new URLSearchParams(prev)
    // Les réponses déjà visibles (y compris pré-remplies) sont écrites avec le geste.
    if (answers.players != null) out.set('joueurs', String(answers.players))
    if (answers.duration != null) out.set('duree', answers.duration)
    if (answers.mood != null) out.set('ambiance', answers.mood)
    Object.entries(patch).forEach(([k, v]) => (v == null ? out.delete(k) : out.set(k, String(v))))
    out.set('etape', next)
    return out
  })

  const restart = () => {
    setRelax({ mood: false, catalog: false })
    setShown(new Set())
    setState({ status: 'idle', items: [], moodFamilies: null })
    setParams({}) // retour à la première question, réponses effacées
  }

  const minutes = DURATIONS.find(d => d.url === answers.duration)?.minutes ?? null
  const mood = answers.mood
  const fetchKey = isResult ? [answers.players, minutes, mood, relax.mood, relax.catalog].join('|') : null

  useEffect(() => {
    if (!fetchKey) return
    let current = true
    setState(prev => ({ ...prev, status: 'loading' }))
    getRecommendations({
      players: answers.players,
      maxTime: minutes,
      mood: relax.mood ? undefined : mood,
      scope: relax.catalog ? 'discover' : 'library',
    }).then(({ items, moodFamilies }) => {
      if (!current) return
      // Un élargissement complète la liste : ce qui était déjà proposé reste en tête.
      setState(prev => {
        const known = new Set(prev.items.map(i => i.game.id))
        const kept = (relax.mood || relax.catalog) ? prev.items : []
        return { status: 'done', items: [...kept, ...items.filter(i => !known.has(i.game.id) || kept.length === 0)], moodFamilies: moodFamilies ?? prev.moodFamilies }
      })
    }).catch(() => { if (current) setState(prev => ({ ...prev, status: 'error' })) })
    return () => { current = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fetchKey])

  // Jeux écartés retirés, jeux des lots précédents sautés : un jeu écarté est remplacé par le suivant, jamais reproposé.
  const candidates = state.items.filter(i => !feedback.isHidden(i.game.id) && !shown.has(i.game.id))
  const batch = candidates.slice(0, BATCH)
  const hasMore = candidates.length > BATCH
  const moodActive = mood && mood !== 'peu_importe' && !relax.mood
  const canWiden = !relax.catalog
  const widen = () => (moodActive ? setRelax(r => ({ ...r, mood: true })) : setRelax(r => ({ ...r, catalog: true })))

  const nextBatch = () => setShown(prev => new Set([...prev, ...batch.map(i => i.game.id)]))

  const settingsLink = () => {
    const q = new URLSearchParams()
    if (answers.players) q.set('joueurs', String(answers.players))
    if (minutes) q.set('duree', String(minutes))
    if (state.moodFamilies?.length) q.set('genres', state.moodFamilies.join(','))
    return `/recommander?${q}`
  }

  const context = { ...NO_FILTERS, players: answers.players, maxTime: minutes }

  /* ── Une question par écran ─────────────────────────────────────── */
  if (!isResult) {
    const n = STEPS.includes(step) ? Number(step) : 1
    const title = ['Combien êtes-vous ?', 'Combien de temps ?', 'Quelle ambiance ?'][n - 1]
    return (
      <main className="mx-auto flex min-h-[70vh] max-w-2xl flex-col gap-6 px-4 py-6 sm:px-6">
        <p className="m-0 text-stone-600" aria-live="polite">Question {n} sur 3</p>
        <h1 ref={titleRef} tabIndex={-1} className="m-0 text-3xl outline-none sm:text-4xl">{title}</h1>

        {n === 1 && (
          <div role="group" aria-label={title} className="flex flex-wrap gap-2">
            {PLAYERS.map(p => (
              <Choice key={p} pressed={answers.players === p} onClick={() => go('2', { joueurs: p })}>
                {p === PLAYERS.at(-1) ? '8 ou plus' : p}
              </Choice>
            ))}
          </div>
        )}
        {n === 2 && (
          <div role="group" aria-label={title} className="flex flex-wrap gap-2">
            {DURATIONS.map(d => (
              <Choice key={d.url} pressed={answers.duration === d.url} onClick={() => go('3', { duree: d.url })}>{d.label}</Choice>
            ))}
          </div>
        )}
        {n === 3 && (
          <div role="group" aria-label={title} className="flex flex-wrap gap-2">
            {MOODS.map(m => (
              <Choice key={m.key} pressed={answers.mood === m.key} onClick={() => go('resultat', { ambiance: m.key })}>{m.label}</Choice>
            ))}
          </div>
        )}

        <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
          {n > 1 && <button type="button" onClick={() => go(String(n - 1))} className={`${linkClass} cursor-pointer`}>Précédent</button>}
          <Link to="/groupe" className={linkClass}>On joue à plusieurs ?</Link>
        </div>
      </main>
    )
  }

  /* ── Résultat ───────────────────────────────────────────────────── */
  const loading = state.status === 'loading' || state.status === 'idle'
  return (
    <main className="mx-auto max-w-5xl px-4 py-6 sm:px-6">
      <h1 ref={titleRef} tabIndex={-1} className="m-0 mb-2 text-3xl outline-none sm:text-4xl">Pour ce soir</h1>
      <p className="mb-4 mt-0 text-stone-600">
        {answers.players ?? '?'} joueur{answers.players > 1 ? 's' : ''} · {DURATIONS.find(d => d.url === answers.duration)?.label ?? 'peu importe'} · {MOODS.find(m => m.key === mood)?.label ?? 'peu importe'}
        {relax.catalog ? ' · tout le catalogue' : relax.mood ? ' · ambiance retirée' : ''}
      </p>

      <div aria-live="polite">
        {loading && <p>Recherche en cours…</p>}
        {state.status === 'error' && <p role="alert" className="panel p-4">Impossible de charger des idées pour l’instant.</p>}
        {state.status === 'done' && batch.length === 0 && (
          <p className="panel p-4">
            {shown.size > 0 ? 'Plus d’autres idées pour ces réponses.' : 'Aucun jeu ne correspond à ces réponses.'}
          </p>
        )}
        {state.status === 'done' && shown.size > 0 && batch.length > 0 && !hasMore && (
          <p className="mb-2 mt-0 text-stone-600">C’est la fin de la liste.</p>
        )}
      </div>

      {batch.length > 0 && (
        <ul className="m-0 mt-2 grid list-none grid-cols-1 gap-4 p-0 sm:grid-cols-3">
          {batch.map(({ game, why, feedback: saved }, i) => (
            <li key={game.id}>
              <GameCard game={game} rank={i + 1} why={why} verdict={feedback.verdictOf(game.id, saved)} onFeedback={feedback.send} context={context} />
            </li>
          ))}
        </ul>
      )}

      {state.status === 'done' && (
        <div className="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2">
          {hasMore && <button type="button" onClick={nextBatch} className="btn btn-primary">Trois autres idées</button>}
          {batch.length < BATCH && canWiden && <button type="button" onClick={widen} className="btn btn-secondary">Élargir la recherche</button>}
          <button type="button" onClick={restart} className="btn">Recommencer</button>
          {!relax.catalog && <button type="button" onClick={() => setRelax(r => ({ ...r, catalog: true }))} className={`${linkClass} cursor-pointer`}>Chercher dans tout le catalogue</button>}
          <Link to={settingsLink()} className={linkClass}>Plus de réglages</Link>
          <Link to="/groupe" className={linkClass}>On joue à plusieurs ?</Link>
        </div>
      )}
      <FeedbackNotice feedback={feedback} />
    </main>
  )
}
