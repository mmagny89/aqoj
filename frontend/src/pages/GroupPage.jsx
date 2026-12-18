import { useEffect, useRef, useState } from 'react'
import { getGroupMembers, getGroupRecommendation, getReferenceGames } from '../api'
import GameCard from '../components/GameCard'
import { FeedbackNotice } from '../components/GameFeedback'
import ReferenceGrid from '../components/ReferenceGrid'
import { ErrorMessage, Field } from '../components/forms'
import { useGameFeedback } from '../hooks/useGameFeedback'
import { NO_FILTERS } from '../utils/contexte'

/* « On joue à plusieurs ? » (F24) : chaque personne présente est décrite par quelques jeux qu'elle aime, sans nom
   ni compte. Tout vit dans l'état de la page : rien n'est stocké, ni ici ni par le serveur. */

const MAX_GUESTS = 8
const MAX_GAMES = 6
const DURATIONS = [
  { label: '30 min', value: 30 },
  { label: '1 h', value: 60 },
  { label: '2 h', value: 120 },
  { label: 'Peu importe', value: null },
]

const chip = 'chip !min-h-11 min-w-11 justify-center px-4'

export default function GroupPage() {
  const feedback = useGameFeedback()
  const [games, setGames] = useState(null)
  const nextId = useRef(2)
  const [guests, setGuests] = useState([{ id: 1, gameIds: [], member: null }])
  const [activeId, setActiveId] = useState(1)
  const [maxTime, setMaxTime] = useState(null)
  const [memberQuery, setMemberQuery] = useState('')
  const [members, setMembers] = useState(null)
  const [anyMember, setAnyMember] = useState(false)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [pending, setPending] = useState(false)
  // Une réponse arrivée après un changement des invités ne doit pas s'afficher.
  const search = useRef(0)
  const activeRef = useRef(null)
  const focusActive = useRef(false)

  useEffect(() => {
    let cancelled = false
    getReferenceGames()
      .then(list => { if (!cancelled) setGames(Array.isArray(list) ? list : []) })
      .catch(e => { if (!cancelled) { setError(e.message); setGames([]) } })
    return () => { cancelled = true }
  }, [])

  // Membres proposables, recherchés par nom (différé de 300 ms) ; la section n'apparaît que s'il y en a.
  useEffect(() => {
    let cancelled = false
    const timer = setTimeout(() => {
      getGroupMembers(memberQuery.trim())
        .then(data => {
          if (cancelled) return
          setMembers(data.items ?? [])
          if (!memberQuery.trim() && (data.items ?? []).length > 0) setAnyMember(true)
        })
        .catch(() => { if (!cancelled) setMembers([]) })
    }, memberQuery ? 300 : 0)
    return () => { cancelled = true; clearTimeout(timer) }
  }, [memberQuery])

  // Après un ajout ou un retrait au clavier, le focus suit l'invité affiché.
  useEffect(() => {
    if (focusActive.current) activeRef.current?.focus()
    focusActive.current = false
  })

  const clearResult = () => {
    search.current += 1
    setResult(null)
    setError('')
    setPending(false)
  }

  const addGuest = () => {
    const id = nextId.current++
    setGuests(prev => [...prev, { id, gameIds: [], member: null }])
    setActiveId(id)
    focusActive.current = true
    clearResult()
  }

  const removeGuest = (index) => {
    const next = guests.filter((_, i) => i !== index)
    setGuests(next)
    setActiveId(next[Math.max(0, index - 1)].id)
    focusActive.current = true
    clearResult()
  }

  const restart = () => {
    const id = nextId.current++
    setGuests([{ id, gameIds: [], member: null }])
    setActiveId(id)
    setMaxTime(null)
    focusActive.current = true
    clearResult()
  }

  const toggleGame = (gameId) => {
    setGuests(prev => prev.map(guest => {
      if (guest.id !== activeId) return guest
      if (guest.gameIds.includes(gameId)) return { ...guest, gameIds: guest.gameIds.filter(i => i !== gameId) }
      return guest.gameIds.length >= MAX_GAMES ? guest : { ...guest, gameIds: [...guest.gameIds, gameId] }
    }))
    clearResult()
  }

  const pickMember = (member) => {
    setGuests(prev => prev.map(g => g.id === activeId ? { ...g, member, gameIds: [] } : g))
    clearResult()
  }

  const submit = async () => {
    const current = ++search.current
    setPending(true)
    setError('')
    setResult(null)
    try {
      const data = await getGroupRecommendation({
        guests: guests.map(g => (g.member ? { memberId: g.member.id } : { gameIds: g.gameIds })),
        ...(maxTime ? { maxTime } : {}),
      })
      if (current === search.current) setResult(data)
    } catch (e) {
      if (current === search.current) setError(e.message)
    } finally {
      if (current === search.current) setPending(false)
    }
  }

  const index = Math.max(0, guests.findIndex(g => g.id === activeId))
  const active = guests[index]
  const full = active.gameIds.length >= MAX_GAMES
  const unknown = guests.filter(g => !g.member && g.gameIds.length === 0).length
  const items = result?.items.filter(i => !feedback.isHidden(i.game.id)) ?? []
  const context = { ...NO_FILTERS, players: result?.players ?? null, maxTime }

  return (
    <main className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10">
      <div>
        <h1 className="m-0 text-3xl sm:text-4xl">On joue à plusieurs ?</h1>
        <p className="mt-2 max-w-prose text-stone-700">
          Ajoutez les personnes présentes et, pour chacune, quelques jeux qu’elle aime. Vos goûts comptent aussi.
          Rien n’est enregistré.
        </p>
      </div>

      <section className="panel flex flex-col gap-4 p-4 sm:p-5" aria-label="Personnes présentes">
        <div role="group" aria-label="Invités" className="flex flex-wrap gap-2">
          {guests.map((guest, i) => (
            <button
              key={guest.id}
              ref={guest.id === active.id ? activeRef : undefined}
              type="button"
              aria-pressed={guest.id === active.id}
              onClick={() => setActiveId(guest.id)}
              className={chip}
            >
              Invité {i + 1} · {guest.member ? guest.member.name : guest.gameIds.length === 0 ? 'goûts inconnus' : `${guest.gameIds.length} jeu${guest.gameIds.length > 1 ? 'x' : ''}`}
            </button>
          ))}
        </div>
        <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
          <button type="button" onClick={addGuest} disabled={guests.length >= MAX_GUESTS} className="btn btn-secondary">Ajouter un invité</button>
          {guests.length > 1 && (
            <button type="button" onClick={() => removeGuest(index)} className="inline-flex min-h-11 cursor-pointer items-center font-bold text-brand-blue underline underline-offset-4">
              Retirer l’invité {index + 1}
            </button>
          )}
        </div>

        {(
          <div role="group" aria-label={`Choisir un membre pour l’invité ${index + 1}`} className="flex flex-col gap-3">
            <h2 className="m-0 text-2xl">Un membre de la plateforme ?</h2>
            {active.member ? (
              <p className="m-0 flex flex-wrap items-center gap-x-4 gap-y-2">
                <span role="status" className="font-bold">Invité {index + 1} : {active.member.name}, on s’appuie sur ses goûts.</span>
                <button type="button" onClick={() => pickMember(null)} className="inline-flex min-h-11 cursor-pointer items-center font-bold text-brand-blue underline underline-offset-4">
                  Choisir plutôt des jeux
                </button>
              </p>
            ) : (
              <>
                <Field label="Chercher un membre" type="search" autoComplete="off" maxLength={40} value={memberQuery} onChange={e => setMemberQuery(e.target.value)} />
                <ul aria-label="Membres" className="m-0 flex list-none flex-wrap gap-2 p-0">
                  {(members ?? []).map(m => {
                    const taken = guests.some(g => g.member?.id === m.id)
                    return (
                      <li key={m.id}>
                        <button type="button" disabled={taken} onClick={() => pickMember(m)} className={`${chip} disabled:opacity-50`}>{m.name}</button>
                      </li>
                    )
                  })}
                </ul>
                {members?.length === 0 && (
                  <p className="m-0 text-stone-600">
                    {anyMember || memberQuery
                      ? 'Aucun membre ne correspond.'
                      : 'Aucun membre n’est encore proposable : chacun peut s’ajouter en donnant un nom affiché dans Mon compte, « Profil et sécurité ».'}
                  </p>
                )}
              </>
            )}
          </div>
        )}
        {!active.member && <>
        <h2 className="m-0 text-2xl">Jeux aimés par l’invité {index + 1}</h2>
        <p role="status" className="m-0 text-stone-700">
          {full ? `${MAX_GAMES} jeux choisis : retirez-en un pour en changer.` : `De 1 à ${MAX_GAMES} jeux, ou aucun si vous ne connaissez pas ses goûts.`}
        </p>
        {games === null && <p role="status">Chargement…</p>}
        {games?.length === 0 && !error && <p>Les jeux repères ne sont pas encore disponibles.</p>}
        {games?.length > 0 && (
          <ReferenceGrid
            games={games}
            label={`Jeux repères pour l’invité ${index + 1}`}
            selected={game => active.gameIds.includes(game.id)}
            disabled={() => full}
            onToggle={game => toggleGame(game.id)}
          />
        )}
        </>}
      </section>

      <section className="panel flex flex-col gap-3 p-4 sm:p-5" aria-label="Recherche">
        <div role="group" aria-label="Durée" className="flex flex-wrap items-center gap-2">
          <span className="font-bold" aria-hidden="true">Durée</span>
          {DURATIONS.map(d => (
            <button key={d.label} type="button" aria-pressed={maxTime === d.value} onClick={() => { setMaxTime(d.value); clearResult() }} className={chip}>
              {d.label}
            </button>
          ))}
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <button type="button" onClick={submit} disabled={pending} className="btn btn-primary disabled:opacity-50">
            {pending ? 'Recherche…' : 'Trouver des jeux'}
          </button>
          <button type="button" onClick={restart} className="btn">Recommencer</button>
        </div>
        {unknown > 0 && (
          <p className="m-0 text-stone-600">
            {unknown === 1 ? 'Un invité n’a pas de jeu choisi' : `${unknown} invités n’ont pas de jeu choisi`} : ses goûts sont inconnus, la sélection se base sur les autres (et compte tout de même pour le nombre de joueurs).
          </p>
        )}
        <ErrorMessage>{error}</ErrorMessage>
      </section>

      <div aria-live="polite">
        {result && (
          <p className="m-0">
            {items.length === 0 ? 'Aucun jeu ne correspond.' : `${items.length} jeu${items.length > 1 ? 'x' : ''} pour ${result.players} joueurs.`}
          </p>
        )}
      </div>
      {items.length > 0 && (
        <ul aria-label="Jeux proposés" className="m-0 grid list-none grid-cols-1 gap-4 p-0 sm:grid-cols-3 lg:grid-cols-4">
          {items.map(({ game, everyone, feedback: saved }) => (
            <li key={game.id} className="flex flex-col gap-2">
              {everyone && <span className="badge self-start bg-brand-yellow">Plaît à tout le monde</span>}
              <div className="flex-1">
                <GameCard game={game} context={context} verdict={feedback.verdictOf(game.id, saved)} onFeedback={feedback.send} />
              </div>
            </li>
          ))}
        </ul>
      )}
      <FeedbackNotice feedback={feedback} />
    </main>
  )
}
