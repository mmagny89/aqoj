import ImportMyLudoTab from './ImportMyLudoTab'

/**
 * Import de la ludothèque depuis MyLudo (fichier CSV). Le compte BGG du membre se règle dans « Mon compte » ;
 * la ludothèque de l'association se gère dans l'administration (`/admin/association`).
 */
export default function LibraryImportPanel({ onImported }) {
  return <ImportMyLudoTab target="me" onImported={onImported} />
}
