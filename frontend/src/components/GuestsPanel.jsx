import { useEffect, useRef, useState } from 'react'
import { getGroupMembers, getReferenceGames } from '../api'
import ActionDialog from './ActionDialog'
import ReferenceGrid from './ReferenceGrid'
import { Field } from './forms'

/* Les personnes présentes (F24) : chacune est décrite par un membre de la plateforme ou par quelques jeux qu'elle aime,
   sans nom ni compte. Tout vit dans l'état de la page : rien n'est stocké, ni ici ni par le serveur. */

export const MAX_GUESTS = 8
const MAX_GAMES = 6
const COLORS = ['bg-brand-yellow', 'bg-brand-blue', 'bg-brand-green', 'bg-brand-red']

const newGuest = (id) => ({ id, gameIds: [], member: null, mode: 'member' })

const summary = (guest) => {
  if (guest.member) return 'Membre de la plateforme'
  if (guest.gameIds.length === 0) return 'Goûts inconnus'
  return `${guest.gameIds.length} jeu${guest.gameIds.length > 1 ? 'x' : ''} aimé${guest.gameIds.length > 1 ? 's' : ''}`
}

/** Corps `guests` de l'API de groupe. */
export const guestsBody = (guests) => guests.map(g => (g.member ? { memberId: g.member.id } : { gameIds: g.gameIds }))

/** État des invités, tenu par la page qui les utilise (les résultats en dépendent). */
export function useGuests() {
  const nextId = useRef(2)
  const [guests, setGuests] = useState([newGuest(1)])
  const [activeId, setActiveId] = useState(1)
  // Compteur : chaque ajout, retrait ou remise à zéro demande que le focus suive l'invité affiché.
  const [focusTick, setFocusTick] = useState(0)

  const addGuest = () => {
    const id = nextId.current++
    setGuests(prev => [...prev, newGuest(id)])
    setActiveId(id)
    setFocusTick(t => t + 1)
  }
  const removeGuest = (index) => {
    const next = guests.filter((_, i) => i !== index)
    setGuests(next)
    setActiveId(next[Math.max(0, index - 1)].id)
    setFocusTick(t => t + 1)
  }
  const reset = () => {
    const id = nextId.current++
    setGuests([newGuest(id)])
    setActiveId(id)
    setFocusTick(t => t + 1)
  }
  // Aligne le nombre d'invités sur le nombre de joueurs choisi (vous comptez pour un) ; ne retire ni ne touche aucun invité déjà décrit.
  const setCount = (count) => setGuests(prev => {
    const target = Math.min(MAX_GUESTS, Math.max(1, count))
    if (prev.length >= target) return prev
    return [...prev, ...Array.from({ length: target - prev.length }, () => newGuest(nextId.current++))]
  })
  const toggleGame = (gameId) => setGuests(prev => prev.map(guest => {
    if (guest.id !== activeId) return guest
    if (guest.gameIds.includes(gameId)) return { ...guest, gameIds: guest.gameIds.filter(i => i !== gameId) }
    return guest.gameIds.length >= MAX_GAMES ? guest : { ...guest, gameIds: [...guest.gameIds, gameId] }
  }))
  const setMode = (mode) => setGuests(prev => prev.map(g => g.id === activeId ? { ...g, mode, ...(mode === 'games' ? { member: null } : {}) } : g))
  const replace = (list) => { setGuests(list); setActiveId(list[0].id) }
  const pickMember = (member) => setGuests(prev => prev.map(g => g.id === activeId ? { ...g, member, gameIds: [] } : g))

  return { guests, activeId, setActiveId, focusTick, addGuest, removeGuest, reset, setCount, replace, toggleGame, setMode, pickMember }
}

function ModeButton({ on, onClick, icon, title, hint }) {
  return (
    <button
      type="button"
      aria-pressed={on}
      onClick={onClick}
      className={`flex min-h-20 cursor-pointer items-start gap-3 rounded-2xl border-[3px] border-ink p-3 text-left ${on ? 'bg-brand-yellow shadow-none' : 'bg-paper shadow-[3px_3px_0_0_var(--color-ink)]'}`}
    >
      <span aria-hidden="true" className="text-2xl">{icon}</span>
      <span className="flex flex-col">
        <strong>{title}</strong>
        <span className="text-sm text-stone-700">{hint}</span>
      </span>
    </button>
  )
}

export default function GuestsPanel({ state }) {
  const { guests, activeId, setActiveId, focusTick, addGuest, removeGuest, toggleGame, setMode, pickMember } = state
  const [games, setGames] = useState(null)
  const [pickerOpen, setPickerOpen] = useState(false)
  const [memberQuery, setMemberQuery] = useState('')
  const [members, setMembers] = useState(null)
  const [anyMember, setAnyMember] = useState(false)
  const [loadError, setLoadError] = useState(false)
  const activeRef = useRef(null)

  useEffect(() => {
    let cancelled = false
    getReferenceGames()
      .then(list => { if (!cancelled) setGames(Array.isArray(list) ? list : []) })
      .catch(() => { if (!cancelled) { setLoadError(true); setGames([]) } })
    return () => { cancelled = true }
  }, [])

  // Membres proposables, recherchés par nom (différé de 300 ms).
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
    if (focusTick > 0) activeRef.current?.focus()
  }, [focusTick])

  const index = Math.max(0, guests.findIndex(g => g.id === activeId))
  const active = guests[index]
  const full = active.gameIds.length >= MAX_GAMES
  const chosenGames = (games ?? []).filter(g => active.gameIds.includes(g.id))

  return (
  <section className="flex flex-col gap-5" aria-label="Personnes présentes">
    <div className="flex flex-col gap-3">
  <h2 className="m-0 text-2xl">Qui joue ? <span className="text-lg font-normal text-stone-600">({guests.length + 1} joueurs dont vous)</span></h2>
  <ul aria-label="Invités" className="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-2 lg:grid-cols-4">
    {guests.map((guest, i) => {
      const on = guest.id === active.id
      return (
        <li key={guest.id} className="relative">
          <button
            ref={on ? activeRef : undefined}
            type="button"
            aria-pressed={on}
            onClick={() => setActiveId(guest.id)}
            className={`flex min-h-16 w-full cursor-pointer items-center gap-3 rounded-2xl border-[3px] border-ink p-2 pr-4 text-left ${on ? 'bg-ink text-paper shadow-none' : 'bg-paper shadow-[3px_3px_0_0_var(--color-ink)]'}`}
          >
            <span aria-hidden="true" className={`flex size-11 shrink-0 items-center justify-center rounded-full border-[3px] border-ink text-lg font-bold text-ink ${COLORS[i % COLORS.length]}`}>
              {guest.member ? guest.member.name.charAt(0).toUpperCase() : i + 1}
            </span>
            <span className="flex min-w-0 flex-col">
              <strong className="truncate">{guest.member ? guest.member.name : `Invité ${i + 1}`}</strong>
              <span className="text-sm">{summary(guest)}</span>
            </span>
          </button>
          {guests.length > 1 && (
            <button
              type="button"
              aria-label={`Retirer l’invité ${i + 1}`}
              onClick={() => removeGuest(i)}
              className="absolute -right-2 -top-2 flex size-11 cursor-pointer items-center justify-center rounded-full border-[3px] border-ink bg-paper text-lg font-bold text-ink hover:bg-brand-red"
            >
              <span aria-hidden="true">✕</span>
            </button>
          )}
        </li>
      )
    })}
  </ul>
  <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
    <button type="button" onClick={addGuest} disabled={guests.length >= MAX_GUESTS} className="btn btn-secondary">
      <span aria-hidden="true">＋ </span>Ajouter un invité
    </button>
  </div>
    </div>

    <div className="flex flex-col gap-4 border-t-[3px] border-dashed border-ink pt-4">
  <h2 className="m-0 text-2xl">Invité {index + 1} : comment le décrire ?</h2>
  <div role="group" aria-label={`Façon de décrire l’invité ${index + 1}`} className="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <ModeButton on={active.mode === 'member'} onClick={() => setMode('member')} icon="👤" title="Un membre de la plateforme" hint="On s’appuie sur ses goûts, sans rien montrer de ses jeux." />
    <ModeButton on={active.mode === 'games'} onClick={() => { setMode('games'); setPickerOpen(true) }} icon="🎲" title="Par des jeux qu’il aime" hint="Choisissez de 1 à 6 jeux, ou aucun si vous ne connaissez pas ses goûts." />
  </div>

  {active.mode === 'member' && (
    <div className="flex flex-col gap-3">
      {active.member ? (
        <p className="m-0 flex flex-wrap items-center gap-x-4 gap-y-2">
          <span role="status" className="font-bold">{active.member.name} est l’invité {index + 1}.</span>
          <button type="button" onClick={() => pickMember(null)} className="inline-flex min-h-11 cursor-pointer items-center font-bold text-brand-blue underline underline-offset-4">
            Choisir quelqu’un d’autre
          </button>
        </p>
      ) : (
        <>
          {(anyMember || memberQuery) && (
            <Field label="Chercher un membre" type="search" autoComplete="off" maxLength={40} value={memberQuery} onChange={e => setMemberQuery(e.target.value)} />
          )}
          <ul aria-label="Membres" className="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-2 lg:grid-cols-4">
            {(members ?? []).map((m, k) => {
              const taken = guests.some(g => g.member?.id === m.id)
              return (
                <li key={m.id}>
                  <button type="button" disabled={taken} onClick={() => pickMember(m)} className="flex min-h-16 w-full cursor-pointer items-center gap-3 rounded-2xl border-[3px] border-ink bg-paper p-2 pr-4 text-left shadow-[3px_3px_0_0_var(--color-ink)] disabled:cursor-not-allowed disabled:opacity-50">
                    <span aria-hidden="true" className={`flex size-11 shrink-0 items-center justify-center rounded-full border-[3px] border-ink text-lg font-bold text-ink ${COLORS[k % COLORS.length]}`}>{m.name.charAt(0).toUpperCase()}</span>
                    <strong className="truncate">{m.name}</strong>
                    {taken && <span className="text-sm">(déjà invité)</span>}
                  </button>
                </li>
              )
            })}
          </ul>
          {members?.length === 0 && (
            <p role="status" className="m-0 rounded-2xl border-[3px] border-dashed border-ink bg-snow p-4 text-stone-700">
              {anyMember || memberQuery
                ? 'Aucun membre ne correspond.'
                : 'Personne n’est encore proposable. Chaque membre peut s’ajouter en donnant un nom affiché dans Mon compte, « Profil et sécurité ».'}
            </p>
          )}
        </>
      )}
    </div>
  )}

  {active.mode === 'games' && (
    <div className="flex flex-col gap-3">
      {chosenGames.length === 0 ? (
        <p role="status" className="m-0 text-stone-700">Aucun jeu choisi : ses goûts resteront inconnus.</p>
      ) : (
        <ul aria-label={`Jeux aimés par l’invité ${index + 1}`} className="m-0 flex list-none flex-wrap gap-2 p-0">
          {chosenGames.map(game => (
            <li key={game.id} className="flex items-center gap-2 rounded-full border-[3px] border-ink bg-paper py-1 pl-1 pr-3">
              {game.image && <img src={game.image} alt="" className="size-8 rounded-full border-2 border-ink object-cover" />}
              <span className="font-bold">{game.name}</span>
            </li>
          ))}
        </ul>
      )}
      <div>
        <button type="button" onClick={() => setPickerOpen(true)} className="btn btn-secondary">
          {chosenGames.length === 0 ? 'Choisir des jeux' : 'Modifier les jeux'}
        </button>
      </div>
      <ActionDialog open={pickerOpen} onClose={() => setPickerOpen(false)} title={`Jeux aimés par l’invité ${index + 1}`} wide>
        <p role="status" className="m-0 text-stone-700">
          {active.gameIds.length === 0
            ? 'Touchez une illustration pour dire que l’invité aime ce jeu.'
            : `${active.gameIds.length} jeu${active.gameIds.length > 1 ? 'x' : ''} sur ${MAX_GAMES}${full ? ' : retirez-en un pour en changer.' : '.'}`}
        </p>
        {games === null && <p role="status">Chargement…</p>}
        {games?.length === 0 && !loadError && <p>Les jeux repères ne sont pas encore disponibles.</p>}
        {games?.length > 0 && (
          <ReferenceGrid
            games={games}
            label={`Jeux repères pour l’invité ${index + 1}`}
            selected={game => active.gameIds.includes(game.id)}
            disabled={() => full}
            onToggle={game => toggleGame(game.id)}
          />
        )}
        <div>
          <button type="button" onClick={() => setPickerOpen(false)} className="btn btn-primary">Terminer</button>
        </div>
      </ActionDialog>
    </div>
  )}
    </div>
  </section>
  )
}
