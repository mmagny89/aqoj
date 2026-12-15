import { useState, useEffect, useCallback } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import {
  getAdminThemeMappings,
  getUnmappedBggCategories,
  createThemeMapping,
  updateThemeMapping,
  deleteThemeMapping,
} from '../api'
import { invalidateThemeCache } from '../hooks/useThemeMappings'
import { ErrorMessage, Field, SelectField } from '../components/forms'

/* ── Fenêtre d'ajout / édition ───────────────────────────────────────── */
function MappingModal({ initial, universes, onSave, onClose }) {
  const [bggCategory, setBggCategory] = useState(initial?.bggCategory ?? '')
  const [themeGroup,  setThemeGroup]  = useState(initial?.themeGroup  ?? universes[0]?.key ?? 'hidden')
  const [saving, setSaving] = useState(false)
  const [error,  setError]  = useState(null)

  // Échap referme la fenêtre, comme un clic à l'extérieur.
  useEffect(() => {
    const onKey = (event) => { if (event.key === 'Escape') onClose() }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  const handleSave = async (e) => {
    e.preventDefault()
    if (!bggCategory.trim()) return
    setSaving(true)
    setError(null)
    try {
      await onSave({ bggCategory: bggCategory.trim(), themeGroup })
      onClose()
    } catch (err) {
      setError(err.message)
      setSaving(false)
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-ink/50 p-4" onClick={onClose}>
      <form
        role="dialog"
        aria-modal="true"
        aria-labelledby="titre-modal"
        onSubmit={handleSave}
        onClick={e => e.stopPropagation()}
        className="panel flex max-h-full w-full max-w-md flex-col gap-4 overflow-y-auto p-6 shadow-token-lg"
      >
        <h2 id="titre-modal" className="text-3xl">{initial && !initial._new ? 'Déplacer une catégorie' : 'Rattacher une catégorie'}</h2>

        <Field
          label="Catégorie BGG"
          value={bggCategory}
          onChange={e => setBggCategory(e.target.value)}
          placeholder="Ex : Science Fiction"
          disabled={!!initial}
          autoFocus={!initial}
        />

        <SelectField label="Univers" value={themeGroup} onChange={e => setThemeGroup(e.target.value)}>
          {universes.map(u => (
            <option key={u.key} value={u.key}>{u.label}</option>
          ))}
        </SelectField>

        <ErrorMessage>{error}</ErrorMessage>

        <div className="flex flex-wrap gap-3">
          <button type="submit" disabled={saving} className="btn btn-secondary flex-1">
            {saving ? 'Enregistrement…' : 'Enregistrer'}
          </button>
          <button type="button" onClick={onClose} className="btn bg-paper">Annuler</button>
        </div>
      </form>
    </div>
  )
}

/* Un tableau large défile dans sa boîte, jamais dans la page. */
function TableBox({ children }) {
  return <div className="panel relative overflow-x-auto">{children}</div>
}

const TH = 'px-4 py-3 text-left text-sm font-bold uppercase text-stone-600'
const LINK = 'inline-flex min-h-11 items-center px-2 font-bold underline underline-offset-4'

/* ── Page principale ─────────────────────────────────────────────────── */
export default function AdminThemesPage() {
  const { user }   = useAuth()
  const navigate   = useNavigate()

  const [mappings,  setMappings]  = useState([])
  const [universes, setUniverses] = useState([])
  const [unmapped,  setUnmapped]  = useState([])
  const [loading,   setLoading]   = useState(true)
  const [activeTab, setActiveTab] = useState('fantastique')
  const [modal,     setModal]     = useState(null)   // null | 'new' | ThemeMapping
  const [search,    setSearch]    = useState('')

  useEffect(() => {
    if (!user?.isAdmin) { navigate('/'); return }
    Promise.all([getAdminThemeMappings(), getUnmappedBggCategories()])
      .then(([m, u]) => { setMappings(m.items); setUniverses(m.universes); setUnmapped(u) })
      .finally(() => setLoading(false))
  }, [user, navigate])

  const closeModal = useCallback(() => setModal(null), [])

  if (!user?.isAdmin) return null

  const reload = () => {
    invalidateThemeCache()
    setLoading(true)
    Promise.all([getAdminThemeMappings(), getUnmappedBggCategories()])
      .then(([m, u]) => { setMappings(m.items); setUniverses(m.universes); setUnmapped(u) })
      .finally(() => setLoading(false))
  }

  const handleCreate = (data) => createThemeMapping(data).then(reload)
  const handleUpdate = (id) => (data) => updateThemeMapping(id, data).then(reload)
  const handleDelete = async (id) => {
    if (!confirm('Supprimer ce mapping ?')) return
    await deleteThemeMapping(id)
    reload()
  }

  // Univers (et « masqué ») avec compteurs
  const byGroup = {}
  for (const u of universes) byGroup[u.key] = mappings.filter(m => m.themeGroup === u.key)

  const visibleMappings = (activeTab === 'unmapped' ? [] : (byGroup[activeTab] ?? []))
    .filter(m => !search || m.bggCategory.toLowerCase().includes(search.toLowerCase()))

  const TABS = [
    ...universes.map(u => ({ ...u, count: byGroup[u.key]?.length ?? 0 })),
    { key: 'unmapped', label: 'Non mappées', count: unmapped.length },
  ]

  return (
    <div className="panel flex flex-col gap-6 p-5 sm:p-6">

      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-3xl leading-tight sm:text-4xl">Univers</h1>
          <p className="mt-1 text-lg text-stone-600">{mappings.length} catégories BGG rattachées à un univers ou masquées</p>
        </div>
        <button type="button" onClick={() => setModal('new')} className="btn btn-primary">Rattacher une catégorie</button>
      </div>

      <div role="tablist" aria-label="Univers" className="tab-list">
        {TABS.map(tab => (
          <button
            key={tab.key}
            type="button"
            role="tab"
            id={`theme-${tab.key}`}
            aria-selected={activeTab === tab.key}
            aria-controls="theme-panneau"
            onClick={() => { setActiveTab(tab.key); setSearch('') }}
            className="tab"
          >
            {tab.emoji && <span aria-hidden="true" className="mr-1.5">{tab.emoji}</span>}
            {tab.label}
            <span className="ml-2 text-sm opacity-80">{tab.count}</span>
          </button>
        ))}
      </div>

      <div id="theme-panneau" role="tabpanel" aria-labelledby={`theme-${activeTab}`} className="flex flex-col gap-4">
        {activeTab !== 'unmapped' && (
          <form role="search" onSubmit={e => e.preventDefault()} className="max-w-md">
            <Field
              label="Filtrer"
              type="search"
              value={search}
              onChange={e => setSearch(e.target.value)}
              placeholder="Catégorie BGG"
            />
          </form>
        )}

        {loading && (
          <p role="status" className="flex justify-center py-8">
            <span className="h-6 w-6 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
            <span className="sr-only">Chargement</span>
          </p>
        )}

        {!loading && activeTab !== 'unmapped' && (
          visibleMappings.length === 0 ? (
            <p className="panel mx-auto max-w-xl p-6 text-center font-bold">Aucun résultat.</p>
          ) : (
            <TableBox>
              <table className="w-full min-w-[34rem] border-collapse">
                <caption className="sr-only">Catégories BGG de l'univers sélectionné</caption>
                <thead className="border-b-[3px] border-ink bg-cream">
                  <tr>
                    <th scope="col" className={TH}>Catégorie BGG</th>
                    <th scope="col" className={TH}>Univers</th>
                    <th scope="col" className="px-4 py-3"><span className="sr-only">Actions</span></th>
                  </tr>
                </thead>
                <tbody className="divide-y-2 divide-ink/15">
                  {visibleMappings.map(m => (
                    <tr key={m.id}>
                      <th scope="row" className="px-4 py-2 text-left font-bold">{m.bggCategory}</th>
                      <td className="px-4 py-2">
                        <span className="badge bg-cream">{m.themeEmoji && <span aria-hidden="true" className="mr-1">{m.themeEmoji}</span>}{m.themeLabel}</span>
                      </td>
                      <td className="px-4 py-1">
                        <div className="flex justify-end">
                          <button type="button" onClick={() => setModal(m)} className={`${LINK} text-brand-blue`}>Déplacer</button>
                          <button type="button" onClick={() => handleDelete(m.id)} className={`${LINK} text-amber-600`}>Supprimer</button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableBox>
          )
        )}

        {!loading && activeTab === 'unmapped' && (
          unmapped.length === 0 ? (
            <p className="panel mx-auto max-w-xl p-6 text-center font-bold">Toutes les catégories BGG sont classées.</p>
          ) : (
            <TableBox>
              <table className="w-full min-w-[22rem] border-collapse">
                <caption className="sr-only">Catégories BGG sans mapping</caption>
                <thead className="border-b-[3px] border-ink bg-cream">
                  <tr>
                    <th scope="col" className={TH}>Catégorie BGG</th>
                    <th scope="col" className={TH}>Jeux</th>
                    <th scope="col" className="px-4 py-3"><span className="sr-only">Actions</span></th>
                  </tr>
                </thead>
                <tbody className="divide-y-2 divide-ink/15">
                  {unmapped.map(({ bgg_category, nb }) => (
                    <tr key={bgg_category}>
                      <th scope="row" className="px-4 py-2 text-left font-bold">{bgg_category}</th>
                      <td className="px-4 py-2 text-stone-700">{Number(nb).toLocaleString('fr')}</td>
                      <td className="px-4 py-1 text-right">
                        <button
                          type="button"
                          onClick={() => setModal({ bggCategory: bgg_category, themeGroup: 'hidden', _new: true })}
                          className={`${LINK} text-brand-blue`}
                        >
                          Mapper
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableBox>
          )
        )}
      </div>

      {modal && (
        <MappingModal
          universes={universes}
          initial={modal === 'new' ? null : (modal._new ? { ...modal, id: undefined } : modal)}
          onSave={modal === 'new' || modal._new ? handleCreate : handleUpdate(modal.id)}
          onClose={closeModal}
        />
      )}
    </div>
  )
}
