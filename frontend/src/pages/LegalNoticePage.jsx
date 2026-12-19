import { ExternalIcon } from '../components/icons'
import LegalPage, { LegalSection } from '../components/LegalPage'
import { publisher, host } from '../legal'

export default function LegalNoticePage() {
  return (
    <LegalPage title="Mentions légales" updated="16 décembre 2026">
      <LegalSection title="Éditeur du site">
        <p>
          « À quoi on joue&nbsp;? » est édité par {publisher.name}, {publisher.form}, à titre non commercial.
        </p>
        <p>Siège : {publisher.address}</p>
        <p>Identification : {publisher.id}</p>
        <p>Directrice de la publication : {publisher.director}</p>
        <p>Contact : {publisher.email}</p>
      </LegalSection>

      <LegalSection title="Hébergement">
        <p>
          Le site est hébergé par {host.name}, {host.address} —{' '}
          <a href="https://www.hostinger.fr" className="text-amber-700 underline" target="_blank" rel="noopener noreferrer">
            hostinger.fr
            <ExternalIcon aria-hidden="true" width={14} height={14} className="ml-1 inline align-[-2px]" />
          </a>
          . Les données sont hébergées en Europe.
        </p>
      </LegalSection>

      <LegalSection title="Données de jeux">
        <p>
          Les fiches de jeux, les notes et les images proviennent de{' '}
          <a href="https://boardgamegeek.com" className="text-amber-700 underline" target="_blank" rel="noopener noreferrer">
            BoardGameGeek
            <ExternalIcon aria-hidden="true" width={14} height={14} className="ml-1 inline align-[-2px]" />
          </a>{' '}
          et restent la propriété de leurs auteurs et de BoardGameGeek. Ce site n'est ni affilié à BoardGameGeek ni
          soutenu par lui. Les vidéos de règles sont celles de la chaîne YouTube LudoChrono, qui en reste titulaire : elles
          sont lues depuis YouTube, sur demande, et ne sont jamais copiées sur ce site.
        </p>
      </LegalSection>

      <LegalSection title="Propriété intellectuelle">
        <p>
          Le code et les contenus propres au site sont protégés. Toute reproduction sans autorisation écrite de
          l'éditeur est interdite.
        </p>
      </LegalSection>

      <LegalSection title="Données personnelles">
        <p>La politique de confidentialité décrit les données collectées et vos droits.</p>
      </LegalSection>
    </LegalPage>
  )
}
