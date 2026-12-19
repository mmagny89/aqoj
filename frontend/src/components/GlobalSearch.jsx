import { useEffect, useId, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { searchGames } from '../api'
import { SearchIcon } from './icons'
import { coverColor, initials } from './GameCard'
import { gameImage } from '../utils/game'

const MIN_CHARS = 2
const MAX_SUGGESTIONS = 6

/* Recherche de la barre du haut, avec saisie semi-automatique (motif « combobox » : flèches, Entrée, Échap).
   Les suggestions viennent de la base locale (`local`) : taper des lettres n'appelle jamais BoardGameGeek.
   Entrée sans suggestion choisie lance la recherche complète d'« Explorer » (qui, elle, peut interroger BGG). */
export default function GlobalSearch() {
  const id = useId()
  const listId = `${id}-liste`
  const navigate = useNavigate()
  const boxRef = useRef(null)
  const [query, setQuery] = useState('')
  const [results, setResults] = useState([])
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(-1)

  const term = query.trim()
  const enough = term.length >= MIN_CHARS

  useEffect(() => {
    if (!enough) return undefined
    let cancelled = false
    const timer = setTimeout(() => {
      searchGames({ q: term, local: true, limit: MAX_SUGGESTIONS })
        .then(games => { if (!cancelled) { setResults(Array.isArray(games) ? games.slice(0, MAX_SUGGESTIONS) : []); setActive(-1) } })
        .catch(() => { if (!cancelled) setResults([]) })
    }, 250)
    return () => { cancelled = true; clearTimeout(timer) }
  }, [term, enough])

  // Un clic ailleurs referme la liste.
  useEffect(() => {
    const onDown = (e) => { if (boxRef.current && !boxRef.current.contains(e.target)) setOpen(false) }
    document.addEventListener('pointerdown', onDown)
    return () => document.removeEventListener('pointerdown', onDown)
  }, [])

  const shown = enough && open ? results : []
  const listOpen = shown.length > 0

  const reset = () => { setQuery(''); setResults([]); setOpen(false); setActive(-1) }
  const goGame = (game) => { navigate(`/games/${game.id}`); reset() }
  const goSearch = () => { if (term) { navigate(`/rechercher?q=${encodeURIComponent(term)}`); reset() } }

  const submit = (event) => {
    event.preventDefault()
    if (listOpen && active >= 0) goGame(shown[active])
    else goSearch()
  }

  const onKeyDown = (event) => {
    if (event.key === 'ArrowDown' && listOpen) {
      event.preventDefault()
      setActive(i => (i + 1) % shown.length)
    } else if (event.key === 'ArrowUp' && listOpen) {
      event.preventDefault()
      setActive(i => (i <= 0 ? shown.length - 1 : i - 1))
    } else if (event.key === 'Escape' && open) {
      setOpen(false)
      setActive(-1)
    }
  }

  return (
    <div ref={boxRef} className="relative ml-auto min-w-0 max-w-2xl flex-1 lg:ml-0">
      <form onSubmit={submit} role="search" className="flex min-h-12 items-center gap-3 rounded-2xl border-[3px] border-ink bg-paper px-4 shadow-token-sm lg:min-h-14">
        <SearchIcon className="shrink-0 text-stone-500" width={22} height={22} />
        <label htmlFor={id} className="sr-only">Chercher un jeu</label>
        <input
          id={id}
          type="search"
          role="combobox"
          aria-expanded={listOpen}
          aria-controls={listId}
          aria-autocomplete="list"
          aria-activedescendant={listOpen && active >= 0 ? `${id}-o${active}` : undefined}
          autoComplete="off"
          value={query}
          onChange={event => { setQuery(event.target.value); setOpen(true) }}
          onFocus={() => setOpen(true)}
          onKeyDown={onKeyDown}
          placeholder="Chercher un jeu, en français ou en anglais"
          className="min-w-0 flex-1 bg-transparent text-base outline-none placeholder:text-stone-400"
        />
      </form>
      <ul
        id={listId}
        role="listbox"
        aria-label="Suggestions de jeux"
        hidden={!listOpen}
        className="absolute inset-x-0 top-full z-40 m-0 mt-2 list-none overflow-hidden rounded-2xl border-[3px] border-ink bg-paper p-0 shadow-token-sm"
      >
        {shown.map((game, i) => (
          <li
            key={game.id}
            id={`${id}-o${i}`}
            role="option"
            aria-selected={i === active}
            onMouseEnter={() => setActive(i)}
            onMouseDown={e => e.preventDefault()}
            onClick={() => goGame(game)}
            className={`flex min-h-14 cursor-pointer items-center gap-3 border-b-2 border-ink/15 px-3 py-2 last:border-b-0 ${i === active ? 'bg-brand-yellow' : ''}`}
          >
            <span aria-hidden="true" className={`grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg border-2 border-ink text-sm font-bold ${gameImage(game) ? 'bg-cream' : coverColor(game)}`}>
              {gameImage(game)
                ? <img src={gameImage(game)} alt="" loading="lazy" className="h-full w-full object-cover" />
                : initials(game.name)}
            </span>
            <span className="min-w-0 flex-1 break-words font-bold">{game.name}</span>
            <span className="shrink-0 text-sm text-stone-600">{game.isExpansion ? 'Extension' : game.yearPublished > 0 ? game.yearPublished : ''}</span>
          </li>
        ))}
        {listOpen && (
          <li role="presentation" className="border-t-2 border-ink/15 bg-cream">
            <button type="button" onMouseDown={e => e.preventDefault()} onClick={goSearch} className="flex min-h-11 w-full cursor-pointer items-center px-4 text-left text-sm font-bold text-brand-blue underline underline-offset-4">
              Voir tous les résultats pour « {term} »
            </button>
          </li>
        )}
      </ul>
    </div>
  )
}
