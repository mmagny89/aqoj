import { useState } from 'react'
import { PageHeader, Section } from '../components/AdminUi'
import AssociationLibraryPanel from '../components/AssociationLibraryPanel'
import ImportBggTab from '../components/ImportBggTab'
import ImportMyLudoTab from '../components/ImportMyLudoTab'

/* Ludothèque de l'association : ajout à la main, import MyLudo (CSV) ou depuis le compte BGG de l'association, retrait. */
export default function AdminAssociationPage() {
  const [refreshKey, setRefreshKey] = useState(0)
  const imported = () => setRefreshKey(k => k + 1)

  return (
    <div className="flex flex-col gap-6">
      <PageHeader title="Ludothèque de l’association" intro="Les jeux de l’association alimentent « À l’association » dans les suggestions." />
      <AssociationLibraryPanel refreshKey={refreshKey} />
      <Section id="asso-myludo" title="Importer un export MyLudo">
        <ImportMyLudoTab target="association" onImported={imported} />
      </Section>
      <Section id="asso-bgg" title="Importer depuis le compte BGG de l’association">
        <ImportBggTab target="association" onImported={imported} />
      </Section>
    </div>
  )
}
