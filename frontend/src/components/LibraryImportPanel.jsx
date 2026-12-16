import { useState } from 'react'
import { useAuth } from '../context/AuthContext'
import AssociationLibraryPanel from './AssociationLibraryPanel'
import ImportBggTab from './ImportBggTab'
import ImportMyLudoTab from './ImportMyLudoTab'

/* Un administrateur choisit où va l'import : sa ludothèque, ou celle de l'association. */
function TargetPicker({ target, onChange }) {
  return (
    <fieldset className="m-0 flex flex-col gap-1 border-0 p-0">
      <legend className="mb-1 font-bold">Importer dans</legend>
      {[
        ['me', 'Ma ludothèque'],
        ['association', 'La ludothèque de l’association'],
      ].map(([value, label]) => (
        <label key={value} className="flex min-h-11 cursor-pointer items-center gap-3">
          <input type="radio" name="import-cible" checked={target === value} onChange={() => onChange(value)} className="h-5 w-5 accent-brand-red" />
          <span>{label}</span>
        </label>
      ))}
    </fieldset>
  )
}

/**
 * Import de la ludothèque depuis MyLudo (fichier CSV). Un administrateur peut viser la ludothèque de l'association,
 * qui s'importe aussi depuis le compte BGG de l'association ; `key={cible}` repart d'un état vide à chaque changement.
 * Le compte BGG du membre, lui, se règle dans « Mon compte ».
 */
export default function LibraryImportPanel({ onImported }) {
  const { user } = useAuth()
  const [target, setTarget] = useState('me')
  const [refreshKey, setRefreshKey] = useState(0)
  const isAdmin = user?.isAdmin === true
  // Un compte qui perd le rôle d'administrateur ne garde pas la ludothèque commune comme cible.
  const effectiveTarget = isAdmin ? target : 'me'
  const imported = () => {
    setRefreshKey(k => k + 1)
    onImported?.()
  }

  return (
    <div className="flex flex-col gap-6">
      {isAdmin && <TargetPicker target={effectiveTarget} onChange={setTarget} />}
      <ImportMyLudoTab key={`myludo-${effectiveTarget}`} target={effectiveTarget} onImported={imported} />
      {effectiveTarget === 'association' && (
        <>
          <h3 className="m-0 text-2xl">Depuis le compte BGG de l’association</h3>
          <ImportBggTab key="bgg-association" target="association" onImported={imported} />
          <AssociationLibraryPanel refreshKey={refreshKey} />
        </>
      )}
    </div>
  )
}
