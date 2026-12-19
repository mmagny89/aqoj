import { Link } from 'react-router-dom'
import { useTour } from '../tour/TourContext'
import { TOURS } from '../tour/tours'

function Section({ id, title, children }) {
  return (
    <section aria-labelledby={id} className="panel flex flex-col gap-3 p-5 sm:p-6">
      <h2 id={id} className="text-2xl sm:text-3xl">{title}</h2>
      <div className="flex flex-col gap-3 leading-relaxed text-stone-700">{children}</div>
    </section>
  )
}

function Step({ n, title, desc }) {
  return (
    <li className="flex gap-3">
      <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full border-[3px] border-ink bg-brand-yellow font-display text-lg" aria-hidden="true">{n}</span>
      <div>
        <p className="font-bold text-ink">{title}</p>
        <p className="text-stone-600">{desc}</p>
      </div>
    </li>
  )
}

const GENRES = [
  ['Enfants', 'Pensés pour les plus jeunes.'],
  ['Coopératif', 'On joue ensemble contre le jeu.'],
  ['Duo', 'Faits pour deux joueurs.'],
  ['Enquête', 'Indices, déduction, mystère.'],
  ['Ambiance', 'Rires, bluff, mots, adresse : pour animer la soirée.'],
  ['Rapide', 'Une demi-heure au plus.'],
  ['Familial', 'Faciles à expliquer, pour tous les âges.'],
  ['Stratégie', 'Pour qui aime réfléchir et planifier.'],
]

const SIMILARITY = [
  ['Façons de jouer', '30 %'],
  ['Catégories', '20 %'],
  ['Mécaniques BGG', '15 %'],
  ['Complexité', '15 %'],
  ['Joueurs', '10 %'],
  ['Durée', '10 %'],
]

function Tours() {
  const { start } = useTour()
  return (
    <Section id="h-visites" title="Visites guidées">
      <p>Une courte visite par page, pour voir à quoi servent les boutons et les filtres. Elle est proposée la première fois que vous ouvrez une page ; vous pouvez la relancer ici à tout moment.</p>
      <ul className="m-0 flex list-none flex-col gap-3 p-0">
        {TOURS.map(tour => (
          <li key={tour.id} className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <p className="m-0 font-bold text-ink">{tour.title}</p>
              <p className="m-0 text-sm text-stone-600">{tour.summary}</p>
            </div>
            {tour.path && (
              <button type="button" onClick={() => start(tour.id)} className="btn btn-secondary" aria-label={`Lancer la visite : ${tour.title}`}>Lancer</button>
            )}
          </li>
        ))}
      </ul>
    </Section>
  )
}

export default function HelpPage() {
  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8">

      <header className="flex flex-col items-center gap-3 pb-2 text-center">
        <img src="/edj-mascotte.png" alt="" width="120" height="133" className="h-28 w-auto" />
        <h1 className="text-4xl leading-tight sm:text-5xl">À quoi on joue ?</h1>
        <p className="max-w-md text-lg text-stone-700">
          Votre compagnon de soirée jeux : le bon jeu, au bon moment, pour les bonnes personnes.
        </p>
      </header>

      <Tours />

      <Section id="h-quoi" title="C'est quoi ce site ?">
        <p>
          <strong>À quoi on joue&nbsp;?</strong> est l'application de recommandation de jeux de société des adhérents d'<strong>Envie de Jouer</strong>.
          Elle importe votre collection depuis <strong>BoardGameGeek (BGG)</strong> ou depuis un export <strong>MyLudo</strong>,
          puis vous propose des jeux adaptés à votre table : dans votre ludothèque, celle de l'association ou tout le catalogue.
        </p>
        <p>
          Pas de réseau social, pas de partage public : juste l'essentiel, <em>à quoi on joue ?</em>
        </p>
      </Section>

      <Section id="h-debut" title="Par où commencer ?">
        <ol className="m-0 flex list-none flex-col gap-4 p-0">
          <Step n={1} title="Créez un compte" desc="L'inscription est réservée aux adhérents : indiquez votre numéro d'adhérent et l'e-mail de votre adhésion (l'association confirme qu'elle est à jour ; on ne garde que le numéro et la date de fin), puis confirmez votre adresse e-mail. Un code d'invitation remis par l'association ouvre l'autre voie. Un compte plus ancien est invité à rattacher son adhésion à sa première visite (Mon compte). Aucune donnée n'est partagée publiquement." />
          <Step n={2} title="Importez votre collection" desc="Dans « Mon compte », renseignez votre pseudo BoardGameGeek (l'application récupère vos jeux possédés, vos notes et vos extensions ; « Synchroniser avec BGG », dans Ma ludothèque, les reprend ensuite) ou, dans Ma ludothèque, « Importer depuis MyLudo » prend l'export CSV de MyLudo (les codes-barres des boîtes qu'il contient sont conservés pour reconnaître ces jeux ; ceux qui restent douteux sont vérifiés par un administrateur). Pas de compte ni de fichier ? Sur « Construire ma ludothèque », cochez « Je l'ai » sur les jeux que vous possédez (ceux de l'association d'abord) ou cherchez-les par leur nom." />
          <Step n={3} title="Explorez les recommandations" desc="Sur « À quoi on joue&nbsp;? », les résultats arrivent d’eux-mêmes selon vos styles favoris et votre table ; choisissez un scénario ou réglez joueurs, durée, difficulté… et la liste se met à jour. Trois onglets : votre ludothèque, l’association (toutes les ludothèques) et tout le catalogue." />
          <Step n={4} title="Dites ce que vous en pensez" desc="Enregistrez vos parties et, sur les cartes, signalez les jeux qui ne vous intéressent pas ou que vous aimeriez jouer. Cela améliore vos recommandations futures." />
        </ol>
      </Section>

      <Section id="h-scan" title="Scanner une boîte">
        <p>
          « <Link to="/scanner" className="font-bold text-brand-blue underline underline-offset-4">Scanner</Link> » (menu, ou le
          bouton à côté de la recherche) lit le code-barres d'une boîte et ouvre la fiche du jeu. La caméra ne s'ouvre que si
          vous le demandez et se coupe dès que le code est lu ; l'image reste sur votre appareil. Sans caméra, saisissez les
          chiffres inscrits sous le code-barres.
        </p>
        <p>
          « Boîte inconnue » ? Choisissez le jeu : votre proposition sera vérifiée par un administrateur avant de servir à tous
          (20 propositions par jour au plus, imports MyLudo compris).
        </p>
        <p>
          Plusieurs boîtes à la suite ? Sur « <Link to="/ludotheque/construire" className="font-bold text-brand-blue underline underline-offset-4">Construire ma ludothèque</Link> »,
          « Scanner mes boîtes » garde la caméra ouverte : touchez « Je l'ai » sur chaque jeu lu, rien n'est ajouté sans ce
          geste. La liste des boîtes scannées disparaît quand vous quittez la page.
        </p>
      </Section>

      <Section id="h-note" title="Noter un jeu">
        <p>
          Sur la fiche d'un jeu, possédé ou non, le pavé « Ma note », à gauche de la note BGG, ouvre une fenêtre où l'on règle la note en touchant une étoile (dix étoiles, sur deux rangées de
          cinq ; au survol, la note qu'un clic donnerait s'affiche). Touchez de nouveau l'étoile choisie pour passer au demi-point (6,5), une troisième fois pour revenir à la note
          entière. Au clavier, les flèches ajoutent ou retirent un demi-point, Début donne 1 et Fin 10. La note est enregistrée
          aussitôt ; « Supprimer ma note » l'efface. Elle reste privée. En enregistrant une partie, la question « Note du jeu » (facultative) vous laisse noter un jeu que vous n'avez pas encore noté, sans la confondre avec « Votre avis sur la partie » ; un jeu déjà noté n'est pas reproposé, sa note se change sur la fiche.
        </p>
        <p>
          Si vous avez importé une note (BGG ou MyLudo), elle s'affiche tant que vous n'en posez pas une vôtre ; la supprimer
          fait revenir la note importée, qui ne se supprime pas depuis la fiche.
        </p>
        <p>
          La fiche affiche aussi la <strong>note de l'association</strong> : la moyenne des notes de ses membres (saisies ou importées), avec le nombre de votes.
          Elle apparaît dès le premier vote : avec peu de votes, elle peut se rattacher à un membre précis.
        </p>
      </Section>

      <Section id="h-reco" title="Comment marchent les recommandations ?">
        <p>Elles combinent plusieurs signaux :</p>
        <ul className="m-0 flex list-disc flex-col gap-1 pl-5">
          <li><strong>Vos parties jouées</strong> : les jeux que vous avez aimés pèsent davantage.</li>
          <li><strong>Vos notes</strong> (saisies sur la fiche, ou importées de BGG ou MyLudo) : une note de 6/10 ou plus signale un jeu apprécié.</li>
          <li><strong>Votre collection</strong> : posséder un jeu est un signal positif léger.</li>
          <li><strong>Vos retours</strong> : « J'ai joué, et j'aime » et « J'aimerais jouer » comptent comme des goûts.</li>
          <li><strong>Les jeux écartés</strong> : une note BGG sous 5, une partie « Pas aimé », ou un retour « Pas intéressé ».</li>
        </ul>
        <p>
          La note BGG affichée est une <strong>note bayésienne ajustée</strong> : un jeu avec peu de votes ne peut pas
          artificiellement dépasser un jeu très joué. Le lissage utilise C = 500 votes et une moyenne globale de 6,8.
        </p>
        <p className="rounded-xl border-[3px] border-ink bg-cream p-3 font-mono text-sm">
          score = (votes × note + 500 × 6,8) / (votes + 500)
        </p>
      </Section>

      <Section id="h-table" title="Les filtres de « À quoi on joue&nbsp;? »">
        <p>
          Sur la page <Link to="/recommander" className="font-bold text-brand-blue underline underline-offset-4">À quoi on joue&nbsp;?</Link>,
          répondez à la question « qu'est-ce qu'on joue maintenant, avec ces gens et ce temps ? ». Les réglages sont dans l'adresse de la page :
          vous pouvez la partager telle quelle.
        </p>
        <ul className="m-0 flex list-disc flex-col gap-1 pl-5">
          <li><strong>Scénario</strong> : un clic règle tout (« 4 joueurs · 1 h · léger », « En famille », « Coopératif à 4 »…).</li>
          <li>
            <strong>Nombre de joueurs</strong>, à la jauge, avec trois niveaux : <em>jouable</em> (le jeu se joue à ce nombre),
            <em> conseillé</em> et <em>idéal</em> (d'après le vote de la communauté BGG sur le nombre de joueurs).
          </li>
          <li><strong>Durée maximum</strong>, à la jauge.</li>
          <li><strong>Difficulté</strong> : léger (poids BGG jusqu'à 2), moyen (2 à 3), costaud (au-delà de 3).</li>
          <li><strong>Mode de jeu</strong> : coopératif ou compétitif.</li>
          <li><strong>Joueur le plus jeune</strong> : les jeux dont l'âge minimum ne dépasse pas le sien.</li>
          <li><strong>Joué</strong> : déjà joué (noté, partie enregistrée ou retour « j'ai joué ») ou jamais joué.</li>
        </ul>
        <p>
          Un jeu dont une donnée manque (durée, difficulté, âge, vote de la communauté) <strong>n'est jamais caché</strong> : il reste dans la liste,
          avec la mention « inconnu » sur sa carte.
        </p>
      </Section>

      <Section id="h-groupe" title="On joue à plusieurs ?">
        <p>
          Sur <Link to="/recommander" className="font-bold text-brand-blue underline underline-offset-4">À quoi on joue&nbsp;?</Link>, le bouton
          « On joue à plusieurs ? » ouvre une fenêtre pour décrire jusqu'à 8 invités. Chaque invité se décrit par un
          <strong> membre de la plateforme</strong> ou par 1 à 6 <strong>jeux qu'il aime</strong> ; sans rien, ses goûts sont inconnus
          et il compte comme joueur sans orienter la liste. « Valider » applique le groupe, « Annuler » le retire.
        </p>
        <p>
          Les jeux proposés conviennent au groupe, dans votre ludothèque, celle de l'association ou le catalogue, en jeux de base et en extensions.
          « Plaît à tout le monde » signale un jeu qui convient à chacun. Les réglages de la page (durée, difficulté…) restent valables.
          Rien n'est enregistré, et les goûts, jeux et notes d'un membre choisi ne sont jamais montrés.
        </p>
        <p>
          Pour être proposable comme invité, donnez un nom affiché dans
          <Link to="/compte" className="font-bold text-brand-blue underline underline-offset-4"> Mon compte</Link> (Profil et sécurité) ;
          vous pouvez aussi y refuser d'être proposé.
        </p>
      </Section>

      <Section id="h-retours" title="Vos retours sur les propositions">
        <p>Quatre boutons sur chaque carte vous laissent affiner les propositions :</p>
        <ul className="m-0 flex list-disc flex-col gap-1 pl-5">
          <li><strong>Pas intéressé</strong> : le jeu n'est plus proposé (cochez « Afficher les jeux masqués » dans « À quoi on joue&nbsp;? » pour le revoir).</li>
          <li><strong>Déjà joué, bof</strong> : le jeu reste proposé, il compte seulement comme joué.</li>
          <li><strong>J'aimerais jouer</strong> : le jeu rejoint « Mes envies de jeu » sur l'accueil, jusqu'à ce que vous enregistriez une partie. Si d'autres membres partagent leurs envies, la page « <Link to="/a-emmener" className="font-bold text-brand-blue underline underline-offset-4">À emmener</Link> » (menu, sous Ma ludothèque) montre ceux de vos jeux qu'ils aimeraient jouer.</li>
          <li><strong>J'ai joué, et j'aime</strong> : le jeu pèse davantage dans vos goûts.</li>
        </ul>
        <p>
          Un retour s'annule pendant quelques secondes, ou en rappuyant sur le bouton. Un jeu déjà joué et bien noté coche tout seul
          « J'ai joué, et j'aime » (« bof » s'il est mal noté), sans jamais écraser votre choix. Tous vos votes se retrouvent dans
          <Link to="/compte#votes" className="font-bold text-brand-blue underline underline-offset-4"> Mon compte</Link>, où vous pouvez les modifier.
          Le lien « Pourquoi ce jeu ? » d'une carte explique la proposition.
        </p>
      </Section>

      <Section id="h-meca" title="Genres, univers et filtres avancés">
        <p>
          Chaque jeu porte au plus trois <strong>genres</strong>, calculés à partir de ses informations (âge, durée, complexité,
          catégories). Un jeu pas encore enrichi n'en affiche aucun : il reste proposé. La fiche ajoute, quand ils s'appliquent, les étiquettes <strong>Jouable en solo</strong> et <strong>Campagne</strong>.
        </p>
        <ul className="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-2">
          {GENRES.map(([label, desc]) => (
            <li key={label} className="rounded-xl border-[3px] border-ink bg-cream px-3.5 py-2.5">
              <p className="font-bold text-ink">{label}</p>
              <p className="text-sm text-stone-700">{desc}</p>
            </li>
          ))}
        </ul>
        <p>
          Les <strong>univers</strong> (fantastique, SF, histoire, nature et animaux…) regroupent les thèmes proches. Pour chercher plus
          finement, ouvrez les <strong>filtres avancés</strong> : ils proposent treize façons de jouer (placer ses ouvriers, construire
          son paquet, bluffer et déduire…), repliées tant qu'on ne les demande pas.
        </p>
      </Section>

      <Section id="h-sim" title="Le score de similarité">
        <p>
          Sur chaque fiche, cinq jeux similaires sont proposés avec un <strong>pourcentage de ressemblance</strong>,
          calculé ainsi :
        </p>
        <ul className="m-0 grid list-none grid-cols-2 gap-2 p-0 text-center sm:grid-cols-3">
          {SIMILARITY.map(([label, pct]) => (
            <li key={label} className="rounded-xl border-[3px] border-ink bg-brand-yellow px-3 py-2">
              <span className="block font-display text-2xl leading-none">{pct}</span>
              <span className="text-sm font-bold">{label}</span>
            </li>
          ))}
        </ul>
        <p className="text-sm text-stone-600">L'indice de Jaccard compare les ensembles (façons de jouer, catégories, mécaniques) ; une façon de jouer structurante (ouvriers, paquet, moteur, territoires, cartes, enchères) pèse trois fois plus. Une mesure sans donnée est écartée et les autres se partagent le total. Sous 25 %, aucun jeu n'est proposé.</p>
      </Section>

      <Section id="h-prefs" title="Vos préférences">
        <p>
          Dans votre <Link to="/ludotheque" className="font-bold text-brand-blue underline underline-offset-4">ludothèque</Link>,
          l'application calcule <strong>vos genres et univers favoris</strong> à partir de :
        </p>
        <ul className="m-0 flex list-disc flex-col gap-1 pl-5">
          <li>genres que vous avez déclarés dans « Mon compte » : ils passent avant les autres ;</li>
          <li>jeux bien notés (6/10 ou plus, sur BGG ou MyLudo) : plus la note est haute, plus le jeu compte ;</li>
          <li>parties jouées et aimées : 2 points ;</li>
          <li>jeux simplement possédés (sans note ou notés 5 ou plus) : 1 point.</li>
        </ul>
        <p>
          Ces préférences sont recalculées à chaque import BGG et à chaque partie aimée. Elles servent aussi à
          présélectionner les genres dans les recommandations.
        </p>
      </Section>

      <Section id="h-bgg" title="BoardGameGeek (BGG)">
        <p>
          <strong>BoardGameGeek</strong> est la base de données de référence des jeux de société. Ce site utilise son API
          pour récupérer les informations des jeux : mécaniques, catégories, images, notes, nombre de joueurs.
        </p>
        <p>
          Les noms des jeux sont affichés en <strong>français si BGG en connaît un</strong>. Le titre original anglais
          reste visible en sous-titre.
        </p>
        <p className="text-sm text-stone-600">Données © BoardGameGeek. Ce site n'est pas affilié à BGG.</p>
      </Section>

      <div className="flex flex-col justify-center gap-3 pt-2 sm:flex-row">
        <Link to="/recommander" className="btn btn-primary">Trouver un jeu pour ce soir</Link>
        <Link to="/ludotheque?import=myludo" className="btn btn-secondary">Importer ma collection</Link>
      </div>
    </div>
  )
}
