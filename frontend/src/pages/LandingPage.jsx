import { Link } from 'react-router-dom'

/** Capture d'écran recadrée, en tête d'une carte. */
function Shot({ name, alt }) {
  return (
    <img
      src={`/captures/${name}.jpg`} alt={alt} loading="lazy" width="1440" height="900"
      className="aspect-[16/10] w-full rounded-xl border-[3px] border-ink bg-paper object-cover"
    />
  )
}

const ETAPES = [
  { img: 'etape-table', alt: 'Filtres de nombre de joueurs et scénarios en un clic', titre: 'Dites qui joue', texte: 'Le nombre de joueurs, le temps dont vous disposez, l’ambiance du soir : en quelques clics.' },
  { img: 'etape-gouts', alt: 'Choix de jeux aimés pour décrire ses goûts', titre: 'Montrez vos goûts', texte: 'Cochez quelques jeux que vous avez aimés, ou importez votre ludothèque : le site comprend ce que vous aimez.' },
  { img: 'etape-jouer', alt: 'Fiche d’un jeu avec ses notes et ses caractéristiques', titre: 'Jouez', texte: 'Des idées adaptées à votre table, avec la raison de chaque proposition. Il ne reste qu’à sortir la boîte.' },
]

const FONCTIONS = [
  { img: 'idees', alt: 'Jeux proposés pour la table, avec leur nombre de joueurs et leur durée', titre: 'Des idées pour ce soir', texte: 'Pour votre table : jeux faciles à expliquer, jeux qu’aiment les autres membres, nouveautés, jeux oubliés au fond de l’étagère.' },
  { img: 'plusieurs', alt: 'Fenêtre « On joue à plusieurs ? » : choix des invités', titre: 'On joue à plusieurs ?', texte: 'Ajoutez vos invités, par leurs goûts ou parce qu’ils sont membres : le site cherche le jeu qui plaira à tout le monde.' },
  { img: 'explorer', alt: 'Recherche dans le catalogue avec les fiches de jeux', titre: 'Explorer le catalogue', texte: 'Recherche en français ou en anglais, par univers ou par style de jeu. Des fiches complètes, une vidéo de règles, des jeux proches.' },
  { img: 'ludotheque', alt: 'Ma ludothèque : styles de jeu favoris et jeux possédés', titre: 'Votre ludothèque', texte: 'Importez depuis BoardGameGeek ou MyLudo, scannez le code-barres de vos boîtes, ou cochez simplement les jeux que vous avez.' },
  { img: 'emmener', alt: 'Jeux à emmener, souhaités par d’autres membres', titre: 'À emmener à l’asso', texte: 'Les jeux de votre ludothèque que d’autres membres rêvent de jouer : de quoi remplir votre sac pour la prochaine soirée.' },
  { img: 'parties', alt: 'Liste de parties jouées, regroupées par mois', titre: 'Vos parties', texte: 'Gardez la trace de ce que vous avez joué et noté : le site s’en sert pour vous proposer mieux.' },
]

const GARANTIES = [
  { titre: 'Sans compte BGG', texte: 'Ni BoardGameGeek ni MyLudo ? Aucun souci : cochez quelques jeux que vous avez ou aimés, ou indiquez vos goûts. Sinon, importez votre ludothèque depuis l’un des deux.' },
  { titre: 'Votre vie privée d’abord', texte: 'Les autres membres ne voient que le nom affiché que vous choisissez, jamais votre e-mail. Rien n’est partagé sans votre accord, et tout se change dans Mon compte.' },
  { titre: 'Fait par l’association', texte: 'Un site de l’association Envie de jouer, pour ses adhérents : pas de publicité, pas de revente de données.' },
]

export default function LandingPage() {
  return (
    <div className="flex flex-col gap-14 px-4 py-8 sm:px-6 lg:px-10 lg:py-12">
      <section aria-labelledby="titre-accueil" className="panel grid items-center gap-8 px-5 py-8 sm:px-10 sm:py-12 lg:grid-cols-[1.1fr_0.9fr]">
        <div className="flex flex-col items-start gap-5">
          <img src="/edj-mascotte.png" alt="" width="120" height="120" className="h-16 w-auto sm:h-20" />
          <h1 id="titre-accueil" className="text-4xl leading-tight sm:text-6xl">À quoi on joue&nbsp;?</h1>
          <p className="m-0 max-w-xl text-lg text-stone-700 sm:text-xl">
            Le site de recommandation de jeux de société de l’association <strong>Envie de jouer</strong> : trouvez le bon jeu pour votre table, en quelques clics.
          </p>
          <p role="note" className="m-0 max-w-xl rounded-2xl border-[3px] border-ink bg-brand-yellow px-4 py-3 font-bold">
            Accès réservé aux adhérents de l’association Envie de jouer.
          </p>
          <div className="flex flex-wrap items-center gap-3">
            <Link to="/connexion" className="btn btn-primary">Se connecter</Link>
            <Link to="/inscription" className="btn btn-secondary">Créer mon compte</Link>
          </div>
        </div>
        <div className="relative mx-auto w-full max-w-xl pb-6 pr-6">
          <img src="/captures/recommander-desktop.png" alt="Page À quoi on joue&nbsp;? : des jeux classés selon la table et les goûts" width="1100" height="825" className="w-full rounded-2xl border-[3px] border-ink bg-paper shadow-token" />
          <img src="/captures/accueil-mobile.png" alt="" width="520" height="1125" className="absolute bottom-0 right-0 w-[26%] rounded-2xl border-[3px] border-ink bg-paper shadow-token" />
        </div>
      </section>

      <section aria-labelledby="titre-etapes">
        <h2 id="titre-etapes" className="mb-5 text-2xl sm:text-3xl">Comment ça marche</h2>
        <ol className="m-0 grid list-none grid-cols-1 gap-5 p-0 md:grid-cols-3">
          {ETAPES.map(({ img, alt, titre, texte }, i) => (
            <li key={titre} className="token-card h-full items-start gap-3 p-5">
              <Shot name={img} alt={alt} />
              <h3 className="flex items-center gap-3 font-display text-2xl leading-tight">
                <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full border-[3px] border-ink bg-brand-yellow font-display text-xl">{i + 1}</span>
                {titre}
              </h3>
              <p className="m-0 text-stone-700">{texte}</p>
            </li>
          ))}
        </ol>
      </section>

      <section aria-labelledby="titre-fonctions">
        <h2 id="titre-fonctions" className="mb-5 text-2xl sm:text-3xl">Ce que vous y trouverez</h2>
        <ul className="m-0 grid list-none grid-cols-1 gap-5 p-0 sm:grid-cols-2 lg:grid-cols-3">
          {FONCTIONS.map(({ img, alt, titre, texte }) => (
            <li key={titre} className="token-card h-full gap-3 p-5">
              <Shot name={img} alt={alt} />
              <h3 className="font-display text-2xl leading-tight">{titre}</h3>
              <p className="m-0 text-stone-700">{texte}</p>
            </li>
          ))}
        </ul>
      </section>

      <section aria-labelledby="titre-garanties">
        <h2 id="titre-garanties" className="mb-5 text-2xl sm:text-3xl">Pensé pour vous</h2>
        <ul className="m-0 grid list-none grid-cols-1 gap-5 p-0 md:grid-cols-3">
          {GARANTIES.map(({ titre, texte }) => (
            <li key={titre} className="panel flex h-full flex-col gap-2 bg-snow p-5">
              <h3 className="font-display text-2xl leading-tight">{titre}</h3>
              <p className="m-0 text-stone-700">{texte}</p>
            </li>
          ))}
        </ul>
      </section>

      <section aria-labelledby="titre-acces" className="panel flex flex-col gap-4 p-6 sm:p-8">
        <h2 id="titre-acces" className="text-2xl sm:text-3xl">Comment y accéder&nbsp;?</h2>
        <ol className="m-0 flex list-decimal flex-col gap-2 pl-6 text-stone-700">
          <li>Adhérez à l’association <strong>Envie de jouer</strong>.</li>
          <li>Munissez-vous de votre numéro d’adhérent et de l’e-mail de votre adhésion, ou d’un code d’invitation qui en dispense, remis par l’association.</li>
          <li><Link to="/inscription" className="font-bold text-brand-blue underline underline-offset-4">Créez votre compte</Link> avec votre e-mail et un mot de passe, puis confirmez votre adresse.</li>
          <li>À la première connexion, choisissez votre nom affiché et vos goûts : c’est tout.</li>
        </ol>
        <div className="flex flex-wrap items-center gap-3">
          <Link to="/inscription" className="btn btn-primary">Je m’inscris</Link>
          <Link to="/connexion" className="btn btn-secondary">J’ai déjà un compte</Link>
        </div>
      </section>
    </div>
  )
}
