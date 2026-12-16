import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { getLibrarySuggestions, searchGames } from '../api'
import GameCard from '../components/GameCard'
import LikedGamesQuestionnaire from '../components/LikedGamesQuestionnaire'
import SerialScanner from '../components/SerialScanner'
import { ErrorMessage, Field } from '../components/forms'

const SEARCH_DELAY_MS = 300
const SEARCH_MIN_CHARS = 2

/* « Construire ma ludothèque » (F09) : une grille de jeux à cocher, ceux de l'association d'abord, et une recherche pour
   ajouter en série. La possession vit ici dans `owned` (id -> booléen) : une carte qui change d'état reste affichée, et la
   grille comme la liste de résultats relisent cet état quand elles se remontent. Aucun nom de membre n'est reçu :
   `owners` est un nombre, nul sous le seuil d'anonymat de l'API. */
export default function BuildLibraryPage() {
  const [items, setItems] = useState([])
  const [page, setPage] = useState(1)
  const [hasMore, setHasMore] = useState(false)
  const [baseCount, setBaseCount] = useState(0)
  const [delta, setDelta] = useState(0)
  const [owned, setOwned] = useState(() => new Map())
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const [query, setQuery] = useState('')
  const [results, setResults] = useState(null)
  const [searching, setSearching] = useState(false)
  const [searchError, setSearchError] = useState(null)
  const searchSeq = useRef(0)

  const loadPage = useCallback(async (next) => {
    setLoading(true)
    setError(null)
    try {
      const data = await getLibrarySuggestions(next)
      setItems(prev => {
        const known = new Set(prev.map(g => g.id))
        return [...prev, ...data.items.filter(g => !known.has(g.id))]
      })
      setPage(next)
      setHasMore(Boolean(data.hasMore))
      if (next === 1) setBaseCount(data.ownedCount ?? 0)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { loadPage(1) }, [loadPage])

  // Recherche différée ; une réponse tardive d'une saisie périmée est ignorée.
  const trimmed = query.trim()
  useEffect(() => {
    if (trimmed.length < SEARCH_MIN_CHARS) {
      searchSeq.current += 1
      setResults(null)
      setSearching(false)
      setSearchError(null)
      return undefined
    }
    const seq = ++searchSeq.current
    const timer = setTimeout(async () => {
      setSearching(true)
      setSearchError(null)
      try {
        const data = await searchGames({ q: trimmed })
        if (seq === searchSeq.current) setResults(Array.isArray(data) ? data : [])
      } catch (err) {
        if (seq === searchSeq.current) setSearchError(err.message)
      } finally {
        if (seq === searchSeq.current) setSearching(false)
      }
    }, SEARCH_DELAY_MS)
    return () => clearTimeout(timer)
  }, [trimmed])

  const ownedOf = (game) => owned.has(game.id) ? owned.get(game.id) : Boolean(game.owned)

  // L'API a accepté : le compteur suit le changement réel d'état de ce jeu, jamais le nombre de clics.
  const changed = (game, next) => {
    if (ownedOf(game) !== next) setDelta(d => d + (next ? 1 : -1))
    setOwned(prev => new Map(prev).set(game.id, next))
  }

  const count = baseCount + delta
  const searchActive = trimmed.length >= SEARCH_MIN_CHARS
  const renderCard = (game) => (
    <li key={game.id}>
      <GameCard game={game} owned={ownedOf(game)} onOwnedChange={(next) => changed(game, next)} />
      {game.owners != null && (
        <p className="mt-1 text-sm text-stone-600">{game.owners} membres l’ont</p>
      )}
    </li>
  )

  return (
    <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-4xl leading-tight sm:text-5xl">Construire ma ludothèque</h1>
          <p className="mt-1 text-lg text-stone-600">Cochez les jeux que vous avez chez vous, ou cherchez-les par leur nom.</p>
        </div>
        <p role="status" className="badge bg-cream !text-base tabular-nums">
          {count} jeu{count > 1 ? 'x' : ''} dans ma ludothèque
        </p>
      </div>

      <LikedGamesQuestionnaire />

      <SerialScanner ownedOf={ownedOf} onOwnedChange={changed} count={count} />

      {count === 0 && !searchActive && !loading && (
        <section className="panel p-5" aria-labelledby="titre-accueil-construire">
          <h2 id="titre-accueil-construire" className="text-2xl">Bienvenue dans votre ludothèque</h2>
          <p className="mt-2">
            Vous n’avez encore aucun jeu : cochez ci-dessous ceux que vous possédez, en commençant par ceux de l’association.
            Vous pouvez aussi les chercher par leur nom, ou <Link to="/ludotheque?import=myludo" className="font-bold text-brand-blue underline underline-offset-4">importer votre collection</Link>.
          </p>
        </section>
      )}

      <section aria-labelledby="titre-recherche" className="panel flex flex-col gap-3 p-5">
        <h2 id="titre-recherche" className="text-2xl">Chercher un jeu</h2>
        <Field
          label="Nom du jeu"
          type="search"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          autoComplete="off"
          hint="(au moins 2 lettres)"
        />
        {searching && <p role="status" className="text-stone-600">Recherche en cours…</p>}
        <ErrorMessage>{searchError}</ErrorMessage>
        {searchActive && results && !searching && results.length === 0 && !searchError && (
          <p role="status">Aucun jeu ne correspond à « {trimmed} ».</p>
        )}
        {searchActive && results && results.length > 0 && (
          <ul aria-label="Résultats de la recherche" className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4 2xl:grid-cols-5">
            {results.map(renderCard)}
          </ul>
        )}
      </section>

      {!searchActive && (
        <section aria-labelledby="titre-grille" className="flex flex-col gap-4">
          <h2 id="titre-grille" className="text-2xl">Jeux à cocher</h2>
          <ErrorMessage>{error}</ErrorMessage>
          {items.length > 0 && (
            <ul className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4 2xl:grid-cols-5">
              {items.map(renderCard)}
            </ul>
          )}
          {loading && <p role="status" className="py-4 text-center text-stone-600">Chargement des jeux…</p>}
          {!loading && !error && items.length === 0 && (
            <p role="status" className="panel p-5">
              Tous les jeux que nous connaissons sont déjà dans votre ludothèque. Cherchez un jeu par son nom pour en ajouter d’autres.
            </p>
          )}
          {hasMore && !loading && (
            <div className="text-center">
              <button type="button" onClick={() => loadPage(page + 1)} className="btn btn-secondary">Voir plus de jeux</button>
            </div>
          )}
        </section>
      )}

      <p>
        <Link to="/ludotheque" className="font-bold text-brand-blue underline underline-offset-4">Retour à ma ludothèque</Link>
      </p>
    </div>
  )
}
