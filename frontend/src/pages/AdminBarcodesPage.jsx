import { useCallback, useEffect, useRef, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import {
  approveBarcodeProposal, deleteBarcodeLink, getBarcodeLinks, getBarcodeProposals, rejectBarcodeProposal, updateBarcodeLink,
} from '../api'
import { PageHeader, Section, Spinner, fmtDate, fmtNum } from '../components/AdminUi'
import { ErrorMessage, Field } from '../components/forms'
import GamePicker from '../components/GamePicker'

const SOURCES = { association: 'association', myludo: 'import MyLudo', admin: 'administration' }

function GameLink({ game }) {
  return (
    <a href={`/games/${game.id}`} target="_blank" rel="noopener noreferrer" className="break-words font-bold underline">
      {game.name}{game.year ? ` (${game.year})` : ''}<span className="sr-only"> (fiche du jeu, nouvel onglet)</span>
    </a>
  )
}

function Pager({ label, offset, pageSize, total, onChange }) {
  if (total <= pageSize) return null
  return (
    <nav aria-label={label} className="flex flex-wrap items-center gap-3">
      <button type="button" disabled={offset === 0} onClick={() => onChange(Math.max(0, offset - pageSize))} className="btn bg-paper">
        Précédent
      </button>
      <span className="text-sm">Page {Math.floor(offset / pageSize) + 1} sur {Math.ceil(total / pageSize)}</span>
      <button type="button" disabled={offset + pageSize >= total} onClick={() => onChange(offset + pageSize)} className="btn bg-paper">
        Suivant
      </button>
    </nav>
  )
}

/* Une page d'une liste, rechargée après chaque geste : le serveur reste la référence (un geste peut retirer plusieurs
   lignes, et une autre personne a pu traiter la même). `load` nul = rien à chercher. */
function usePage(load) {
  const [offset, setOffset] = useState(0)
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const request = useRef(0)

  const reload = useCallback(async () => {
    const id = ++request.current
    if (!load) {
      setData(null)
      return
    }
    try {
      const page = await load(offset)
      if (id !== request.current) return
      // La dernière ligne d'une page vient d'être traitée : on revient à la précédente.
      if (page.items.length === 0 && offset > 0) setOffset(Math.max(0, offset - page.pageSize))
      else setData(page)
    } catch (e) {
      if (id === request.current) setError(e.message)
    }
  }, [load, offset])

  useEffect(() => { reload() }, [reload])

  return { data, offset, setOffset, reload, error, setError }
}

/* Modération des codes-barres (F27) : la file des propositions, puis la correction des liens validés. */
export default function AdminBarcodesPage() {
  return (
    <>
      <PageHeader
        title="Codes-barres"
        intro="Validez un code proposé pour que le scan de la boîte ouvre la bonne fiche : les autres propositions de ce code disparaissent. Refuser supprime la proposition sans toucher au lien existant. Dans les deux cas, l’auteur n’est pas conservé."
      />
      <Moderation />
    </>
  )
}

function Moderation() {
  // Un geste sur les liens change le « jeu actuellement lié » de la file, et inversement.
  const [version, setVersion] = useState(0)
  const changed = useCallback(() => setVersion((v) => v + 1), [])
  return (
    <>
      <Proposals version={version} onChange={changed} />
      <Links version={version} onChange={changed} />
    </>
  )
}

/* Un geste à la fois ; la liste se relit ensuite, même en cas d'échec (ligne déjà traitée), et reprend le focus. */
function useAction(page, onChange) {
  const [busy, setBusy] = useState(false)
  const listRef = useRef(null)

  const act = async (fn, done) => {
    if (busy) return
    setBusy(true)
    page.setError('')
    let message = done
    try {
      await fn()
    } catch (e) {
      page.setError(e.message)
      message = ''
    }
    onChange()
    setBusy(false)
    listRef.current?.focus()
    return message
  }

  return { busy, act, listRef }
}

function Proposals({ version, onChange }) {
  const { setBarcodesPending } = useOutletContext() ?? {}
  // `version` change l'identité de `load` : la page se relit.
  const load = useCallback((offset) => getBarcodeProposals(offset), [version]) // eslint-disable-line react-hooks/exhaustive-deps
  const page = usePage(load)
  const { busy, act, listRef } = useAction(page, onChange)
  const [status, setStatus] = useState('')
  const total = page.data?.total

  useEffect(() => {
    if (total !== undefined) setBarcodesPending?.(total)
  }, [total, setBarcodesPending])

  const run = async (fn, done) => setStatus(await act(fn, done) ?? '')

  const approve = (item) => {
    let mode = null
    if (item.current && item.current.id !== item.game.id) {
      // Deux boîtes peuvent porter le même code (Behind et Behind: Purple) : on ajoute, ou on remplace.
      if (confirm(`Le code ${item.code} est lié à « ${item.current.name} ». OK : l’ajouter aussi pour « ${item.game.name} » (deux jeux, un même code). Annuler : voir le remplacement.`)) {
        mode = 'add'
      } else if (confirm(`Remplacer « ${item.current.name} » par « ${item.game.name} » pour le code ${item.code} ?`)) {
        mode = 'replace'
      } else return
    }
    run(() => approveBarcodeProposal(item.id, mode), `Code ${item.code} validé pour ${item.game.name}.`)
  }

  return (
    <Section id="propositions" title={total === undefined ? 'Propositions à traiter' : `Propositions à traiter (${fmtNum(total)})`}>
      <ErrorMessage>{page.error}</ErrorMessage>
      <p role="status" className="sr-only">{status}</p>
      {!page.data && !page.error && <Spinner />}
      <div ref={listRef} tabIndex={-1} role="group" aria-label="File des propositions">
        {page.data?.items.length === 0 && <p className="m-0 font-bold">Aucune proposition en attente.</p>}
        <ul className="m-0 flex list-none flex-col gap-4 p-0">
          {page.data?.items.map((item) => (
            <li key={item.id} className="flex flex-col gap-2 border-b-2 border-stone-200 pb-4 last:border-0">
              <p className="m-0 flex flex-wrap items-baseline gap-x-3">
                <code className="break-all font-bold">{item.code}</code>
                <GameLink game={item.game} />
              </p>
              <p className="m-0 break-all text-sm text-stone-600">Proposé par {item.author ?? 'import'} le {fmtDate(item.createdAt)}</p>
              {item.current && <p className="m-0 text-sm">Actuellement lié à <GameLink game={item.current} /></p>}
              <div className="flex flex-wrap gap-3">
                <button type="button" disabled={busy} onClick={() => approve(item)} className="btn btn-secondary">
                  Valider<span className="sr-only"> : {item.code}, {item.game.name}</span>
                </button>
                <button type="button" disabled={busy} onClick={() => run(() => rejectBarcodeProposal(item.id), `Proposition refusée pour le code ${item.code}.`)} className="btn bg-paper">
                  Refuser<span className="sr-only"> : {item.code}, {item.game.name}</span>
                </button>
              </div>
            </li>
          ))}
        </ul>
      </div>
      {page.data && <Pager label="Pages des propositions" offset={page.offset} pageSize={page.data.pageSize} total={total} onChange={page.setOffset} />}
    </Section>
  )
}

function Links({ version, onChange }) {
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const load = useCallback((offset) => getBarcodeLinks(query, offset), [query, version]) // eslint-disable-line react-hooks/exhaustive-deps
  const page = usePage(query ? load : null)
  const { setOffset, setError } = page
  const { busy, act, listRef } = useAction(page, onChange)
  const [status, setStatus] = useState('')

  // Recherche différée : une requête au repos, pas une par frappe.
  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search.trim())
      setOffset(0)
      setError('')
    }, 300)
    return () => clearTimeout(timer)
  }, [search, setOffset, setError])

  const run = async (fn, done) => setStatus(await act(fn, done) ?? '')

  return (
    <Section id="liens" title="Liens validés" intro="Retrouvez un code déjà reconnu pour changer son jeu ou le retirer.">
      <Field label="Rechercher un lien" hint="(code ou nom du jeu)" type="search" value={search}
        onChange={(e) => setSearch(e.target.value)} autoComplete="off" className="max-w-xl" />
      <ErrorMessage>{page.error}</ErrorMessage>
      <p role="status" className="sr-only">{status}</p>
      <div ref={listRef} tabIndex={-1} role="group" aria-label="Résultats des liens validés">
        {query && page.data?.items.length === 0 && <p className="m-0 font-bold">Aucun lien ne correspond.</p>}
        <ul className="m-0 flex list-none flex-col gap-4 p-0">
          {query && page.data?.items.map((link) => (
            <LinkRow key={`${link.code}-${link.game.id}`} link={link} busy={busy}
              onSave={(game) => run(() => updateBarcodeLink(link.code, game.id, link.game.id), `Code ${link.code} lié à ${game.name}.`)}
              onRemove={() => run(() => deleteBarcodeLink(link.code, link.game.id), `Lien du code ${link.code} retiré pour ${link.game.name}.`)} />
          ))}
        </ul>
      </div>
      {query && page.data && <Pager label="Pages des liens" offset={page.offset} pageSize={page.data.pageSize} total={page.data.total} onChange={setOffset} />}
    </Section>
  )
}

function LinkRow({ link, busy, onSave, onRemove }) {
  const [editing, setEditing] = useState(false)
  const [game, setGame] = useState(null)

  const close = () => {
    setEditing(false)
    setGame(null)
  }

  return (
    <li className="flex flex-col gap-2 border-b-2 border-stone-200 pb-4 last:border-0">
      <p className="m-0 flex flex-wrap items-baseline gap-x-3">
        <code className="break-all font-bold">{link.code}</code>
        <GameLink game={link.game} />
        <span className="text-sm text-stone-600">{SOURCES[link.source] ?? link.source}</span>
      </p>
      {editing && <GamePicker value={game} onChange={setGame} label="Nouveau jeu" />}
      <div className="flex flex-wrap gap-3">
        {editing && game && (
          <button type="button" disabled={busy} onClick={() => { close(); onSave(game) }} className="btn btn-secondary">
            Enregistrer<span className="sr-only"> : {link.code}</span>
          </button>
        )}
        <button type="button" aria-expanded={editing} onClick={() => (editing ? close() : setEditing(true))} className="btn bg-paper">
          {editing ? 'Annuler' : 'Changer le jeu'}<span className="sr-only"> : {link.code}</span>
        </button>
        <button type="button" disabled={busy} onClick={onRemove} className="btn bg-paper">
          Retirer le lien<span className="sr-only"> : {link.code}</span>
        </button>
      </div>
    </li>
  )
}
