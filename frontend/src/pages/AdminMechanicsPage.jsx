import { useState, useEffect, useCallback } from 'react'
import {
  getMechanicMappings,
  createMechanicMapping,
  updateMechanicMapping,
  deleteMechanicMapping,
  recomputeMechanicFamilies,
} from '../api'
import { useAuth } from '../context/AuthContext'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { ErrorMessage, Field } from '../components/forms'

// Valeur du sélecteur : « verbe:xxx », « attribut:xxx » ou vide (neutre).
const toValue = (item) => (item.action ? `verbe:${item.action}` : item.attribute ? `attribut:${item.attribute}` : '')
const fromValue = (value) => {
  const [kind, key] = value.split(':')
  return { action: kind === 'verbe' ? key : null, attribute: kind === 'attribut' ? key : null }
}

export default function AdminMechanicsPage() {
  const { user } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()

  const [items, setItems]       = useState([])
  const [verbs, setVerbs]       = useState({})
  const [attributes, setAttributes] = useState({})
  const [loading, setLoading]   = useState(true)
  const [error, setError]       = useState(null)
  const [onlyToClassify, setOnlyToClassify] = useState(() => searchParams.get('tab') === 'unmapped')
  const [search, setSearch]     = useState('')
  const [savingKey, setSavingKey] = useState(null)

  const [recomputing, setRecomputing] = useState(false)
  const [recomputeResult, setRecomputeResult] = useState(null)

  useEffect(() => {
    if (!user?.isAdmin) navigate('/')
  }, [user, navigate])

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const data = await getMechanicMappings()
      setItems(data.items)
      setVerbs(data.verbs)
      setAttributes(data.attributes)
    } catch (e) {
      setError(e.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { load() }, [load])

  const handleChange = async (item, value) => {
    setSavingKey(item.bggMechanic)
    setError(null)
    try {
      const payload = fromValue(value)
      if (item.id === null) {
        await createMechanicMapping({ bggMechanic: item.bggMechanic, ...payload })
      } else {
        await updateMechanicMapping(item.id, payload)
      }
      await load()
    } catch (e) {
      setError(e.message)
    } finally {
      setSavingKey(null)
    }
  }

  const handleDelete = async (item) => {
    if (!confirm(`Retirer « ${item.bggMechanic} » de la table ? Elle reviendra dans « à classer ».`)) return
    await deleteMechanicMapping(item.id)
    await load()
  }

  const handleRecompute = async () => {
    if (!confirm('Recalculer les verbes de tous les jeux en base ?')) return
    setRecomputing(true)
    setRecomputeResult(null)
    try {
      const result = await recomputeMechanicFamilies()
      setRecomputeResult(`${result.updated} jeux mis à jour.`)
    } catch (e) {
      setRecomputeResult(`Erreur : ${e.message}`)
    } finally {
      setRecomputing(false)
    }
  }

  if (!user?.isAdmin) return null

  const toClassifyCount = items.filter(i => i.toClassify).length
  const q = search.trim().toLowerCase()
  const shown = items.filter(i =>
    (!onlyToClassify || i.toClassify) && (!q || i.bggMechanic.toLowerCase().includes(q))
  )

  return (
    <div className="panel flex flex-col gap-6 p-5 sm:p-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-3xl leading-tight sm:text-4xl">Mécaniques et verbes d'action</h1>
          <p className="mt-1 text-lg text-stone-600">
            Chaque mécanique BGG reçoit un verbe d'action, un attribut (solo, campagne) ou reste neutre.
            Les mécaniques « à classer » sont en tête ; tant qu'elles ne sont pas classées, elles n'écartent rien.
          </p>
        </div>
        <button type="button" onClick={handleRecompute} disabled={recomputing} className="btn bg-paper">
          {recomputing ? 'Recalcul…' : 'Recalculer les jeux'}
        </button>
      </div>

      {recomputeResult && (
        <p role="status" className="rounded-xl border-[3px] border-ink bg-cream px-4 py-3 font-bold">{recomputeResult}</p>
      )}

      <form role="search" onSubmit={e => e.preventDefault()} className="flex flex-wrap items-end gap-4">
        <Field
          label="Rechercher une mécanique"
          type="search"
          value={search}
          onChange={e => setSearch(e.target.value)}
          placeholder="Nom BGG"
        />
        <button
          type="button"
          className="chip"
          aria-pressed={onlyToClassify}
          onClick={() => setOnlyToClassify(v => !v)}
        >
          À classer ({toClassifyCount})
        </button>
      </form>

      <ErrorMessage>{error}</ErrorMessage>
      {loading && <p role="status" className="text-stone-600">Chargement…</p>}

      {!loading && shown.length === 0 && (
        <p className="panel mx-auto max-w-xl p-6 text-center font-bold">Aucune mécanique à afficher.</p>
      )}

      {!loading && shown.length > 0 && (
        <ul className="panel m-0 list-none divide-y-2 divide-ink/15 overflow-hidden p-0">
          {shown.map(item => {
            const id = `meca-${item.bggMechanic.replace(/\W+/g, '-')}`
            return (
              <li key={item.bggMechanic} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2">
                <span className="min-w-0">
                  <label htmlFor={id} className="break-words font-bold">{item.bggMechanic}</label>
                  {item.toClassify && <span className="badge ml-2">à classer</span>}
                  <span className="ml-2 text-sm text-stone-600">{item.gameCount} jeu{item.gameCount > 1 ? 'x' : ''}</span>
                </span>
                <span className="flex items-center gap-2">
                  <select
                    id={id}
                    value={toValue(item)}
                    disabled={savingKey === item.bggMechanic}
                    onChange={e => handleChange(item, e.target.value)}
                    className="min-h-11 rounded-xl border-[3px] border-ink bg-paper px-2"
                  >
                    <option value="">Neutre (aucun verbe)</option>
                    <optgroup label="Verbes structurants">
                      {Object.entries(verbs).filter(([, v]) => v.structurant).map(([key, v]) => (
                        <option key={key} value={`verbe:${key}`}>{v.label}</option>
                      ))}
                    </optgroup>
                    <optgroup label="Autres verbes">
                      {Object.entries(verbs).filter(([, v]) => !v.structurant).map(([key, v]) => (
                        <option key={key} value={`verbe:${key}`}>{v.label}</option>
                      ))}
                    </optgroup>
                    <optgroup label="Attributs du jeu">
                      {Object.entries(attributes).map(([key, label]) => (
                        <option key={key} value={`attribut:${key}`}>{label}</option>
                      ))}
                    </optgroup>
                  </select>
                  {item.id !== null && (
                    <button type="button" onClick={() => handleDelete(item)} className="inline-flex min-h-11 items-center px-2 font-bold text-amber-600 underline underline-offset-4">
                      Retirer
                    </button>
                  )}
                </span>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
