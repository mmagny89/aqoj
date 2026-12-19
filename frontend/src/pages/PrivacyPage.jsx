import { Link } from 'react-router-dom'
import LegalPage, { LegalSection } from '../components/LegalPage'
import { publisher, host, mailer } from '../legal'

export default function PrivacyPage() {
  return (
    <LegalPage title="Politique de confidentialité" updated="19 décembre 2026">
      <LegalSection title="Qui est responsable">
        <p>
          {publisher.name}, {publisher.form}, éditrice du site (siège : {publisher.address}). Contact pour toute question
          ou demande : {publisher.email}.
        </p>
      </LegalSection>

      <LegalSection title="Les données que nous gardons">
        <ul className="list-disc pl-5 space-y-1">
          <li>Votre adresse e-mail et votre mot de passe (conservé uniquement sous forme chiffrée, irréversible).</li>
          <li>Le code d'invitation utilisé pour vous inscrire, le cas échéant.</li>
          <li>
            Votre numéro d'adhérent à l'association, vérifié à l'inscription, et la date de fin de votre saison d'adhésion.
            L'e-mail de votre adhésion ne sert qu'à cette vérification : il n'est ni enregistré ni écrit dans nos journaux.
            Chaque nuit, nous redemandons à l'association si les adhésions arrivées à échéance sont renouvelées, à partir du seul
            numéro d'adhérent ; sans renouvellement, votre accès est fermé 7 jours après la fin de la saison et votre compte est
            marqué « adhésion expirée ». Vos données, votre ludothèque et vos goûts sont conservés tels quels, et le
            rattachement d'une adhésion à jour rouvre l'accès.
          </li>
          <li>Votre nom d'utilisateur BoardGameGeek, si vous importez votre collection.</li>
          <li>Votre ludothèque : les jeux que vous possédez et vos notes personnelles, y compris les parties importées de MyLudo.</li>
          <li>
            Votre note sur un jeu, si vous en posez une depuis sa fiche ou en déclarant une partie (de 1 à 10, jeu possédé ou non) : elle ne sert qu'à vos
            suggestions et à l'export de vos données, aucun autre membre ne la voit, et vous la supprimez à tout moment ; elle
            est aussi supprimée avec votre compte.
          </li>
          <li>Vos parties jouées : jeu, nombre de joueurs, note, commentaire, date.</li>
          <li>
            Votre volontariat pour expliquer un jeu, si vous le proposez : pour chaque jeu de votre ludothèque, la case « Je veux bien
            expliquer ce jeu » est décochée par défaut. En la cochant, vous consentez à ce que le nom que vous saisissez (jamais
            déduit de votre e-mail ni de votre compte BoardGameGeek) soit affiché sur la fiche de ce jeu aux autres membres dont
            l'accès est actif. Rien d'autre n'est montré : ni votre e-mail, ni la liste de vos jeux, et aucune page ne liste les
            volontaires par membre. Vous retirez ce consentement en un clic, en décochant la case ; il disparaît aussi quand vous
            retirez le jeu de votre ludothèque et quand vous supprimez votre compte.
          </li>
          <li>
            Les recommandations signées que vous recevez d'un animateur de l'association : le jeu, le nom dont il signe et son
            mot, sans autre donnée sur lui. Elles ne sont visibles que de vous (ou de tous les membres, si l'animateur les
            adresse à tous), et sont supprimées au bout de 60 jours ou avec votre compte. L'adresse e-mail saisie par
            l'animateur ne sert qu'à retrouver votre compte : elle n'est ni enregistrée ni écrite dans nos journaux, et
            l'animateur ne sait pas si elle correspond à un compte. Si vous êtes animateur, vos envois (jeu, signature, mot,
            date) sont conservés 60 jours et vous ne voyez jamais qui les a reçus.
          </li>
          <li>
            Le partage de vos envies de jeu, si vous l'activez : la case « Montrer mes envies aux autres membres » est décochée par
            défaut. En la cochant, vous consentez à ce que le nom que vous saisissez (jamais déduit de votre e-mail ni de votre
            compte BoardGameGeek) soit affiché aux autres membres dont l'accès est actif, à côté des jeux de leur propre ludothèque
            que vous aimeriez jouer. Rien d'autre n'est montré : ni votre e-mail, ni la liste de vos envies sur des jeux qu'ils
            n'ont pas. Vous retirez ce consentement en un clic, en décochant la case : vos envies restent chez vous, seule leur
            visibilité disparaît. Le partage est supprimé avec votre compte.
          </li>
          <li>Vos préférences, calculées à partir de votre ludothèque pour les recommandations.</li>
          <li>Vos retours sur les propositions (« pas intéressé », « déjà joué, bof », « j’aimerais jouer », « j’ai joué, et j’aime ») : le jeu concerné et votre choix, pour affiner vos suggestions ; vous pouvez les annuler, et ils disparaissent avec votre compte.</li>
          <li>
            Les jeux que vous cochez « Je l'ai aimé » dans le questionnaire de « Construire ma ludothèque » : ce sont des données de
            goût, enregistrées comme vos retours sur les propositions, qui servent à vos suggestions ; vous les décochez à tout moment
            et elles sont supprimées avec votre compte.
          </li>
          <li>
            Un nom affiché, facultatif, que vous saisissez dans « Mon compte ». Tant que vous n'en donnez pas, personne ne peut vous
            choisir comme invité dans « On joue à plusieurs ? ». Si vous en donnez un, les autres membres voient ce nom (jamais votre
            adresse e-mail) dans la liste des invités possibles, et le serveur s'appuie sur vos goûts, sans jamais les afficher, pour
            la recherche en cours ; vous pouvez refuser d'y figurer par une case du même écran, et effacer le nom à tout moment.
          </li>
          <li>Vos goûts, si vous les indiquez, et la table (nombre de joueurs, durée) que vous choisissez sur l'accueil.</li>
          <li>
            Sur « Scanner une boîte » et « Scanner mes boîtes », la caméra ne s'ouvre qu'à votre demande et l'image est lue par votre navigateur : aucune
            image n'est envoyée ni conservée, seuls les chiffres du code-barres parviennent à notre serveur. Si la boîte est
            inconnue et que vous choisissez un jeu, le code et ce jeu sont gardés comme proposition à vérifier, avec votre compte
            pour auteur, dans les mêmes conditions que pour l'import MyLudo (voir ci-dessous).
          </li>
        </ul>
        <p>
          Elles servent à faire fonctionner votre compte et à vous recommander des jeux, rien d'autre. Elles ne sont ni
          vendues, ni utilisées pour de la publicité. Le fichier CSV de MyLudo que vous déposez n'est pas conservé : seuls
          les jeux que vous confirmez entrent dans votre ludothèque. Les codes-barres des boîtes que porte ce fichier sont, eux,
          conservés avec le jeu pour que d'autres puissent le reconnaître. Quand un code ne peut pas être confirmé
          automatiquement, il est gardé comme proposition à vérifier, avec votre compte pour auteur ; les administrateurs
          voient alors votre adresse e-mail à côté de la proposition. Elle disparaît avec la proposition dès que celle-ci est
          validée ou refusée, et la suppression de votre compte efface ce nom. Vos parties comptent, sans votre nom, dans les totaux
          « joué par les autres membres » de l'accueil, qui n'apparaissent qu'à partir de deux joueurs distincts.
        </p>
        <p>
          Les administrateurs et administratrices du site voient la liste des membres (adresse e-mail, nom d'utilisateur
          BoardGameGeek, numéro de membre, libellé de l'invitation) pour gérer les comptes et les invitations. Les
          descriptions de jeux sont traduites par un outil installé sur notre propre serveur : aucune donnée ne le quitte.
          Les invités que vous décrivez ou choisissez dans « On joue à plusieurs ? » ne servent qu'à la recherche en cours : ni eux ni
          leurs jeux ne sont conservés.
        </p>
      </LegalSection>

      <LegalSection title="Cookies et traceurs">
        <p>
          Le site n'utilise aucun cookie ni outil de mesure d'audience. Une fois connecté·e, un jeton de session est
          enregistré dans le stockage de votre navigateur : il est strictement nécessaire au fonctionnement du service,
          reste valable 8 heures, renouvelées tant que vous l'utilisez, dans la limite de 30 jours, et disparaît à la
          déconnexion.
        </p>
      </LegalSection>

      <LegalSection title="Services tiers">
        <ul className="list-disc pl-5 space-y-1">
          <li>
            <strong>Le site de l'association {publisher.name}</strong> : à votre inscription, ou quand vous rattachez votre
            adhésion à un compte existant, notre serveur lui envoie, de serveur à serveur et par un appel signé, le numéro
            d'adhérent et l'e-mail d'adhésion que vous avez saisis, pour vérifier que votre adhésion est à jour. Il répond
            seulement « à jour jusqu'au… » ou « non » : rien d'autre n'est échangé, et rien n'est demandé pendant
            que vous utilisez le site (hormis la revérification nocturne, au seul numéro d'adhérent, pour les adhésions échues ou proches de l'échéance). Si cette vérification est impossible, votre compte n'est pas créé.
          </li>
          <li>
            <strong>BoardGameGeek</strong> : notre serveur lui envoie votre nom d'utilisateur BoardGameGeek, à votre
            demande, pour lire votre collection publique. Il fournit aussi les images des jeux : votre navigateur les
            charge directement chez lui, ce qui lui révèle votre adresse IP.
          </li>
          <li>
            <strong>YouTube (Google)</strong> : la vidéo de règle d'une fiche n'est chargée qu'au moment où vous cliquez sur
            « Voir la règle en vidéo ». Avant ce clic, votre navigateur ne contacte pas YouTube. Après le clic, YouTube reçoit
            votre adresse IP et lit la vidéo en mode « sans cookie » (youtube-nocookie.com). Notre serveur, lui, interroge
            YouTube de son côté, périodiquement (une fois par semaine) et sans aucune donnée vous concernant, pour tenir à jour la liste des
            vidéos de la chaîne LudoChrono.
          </li>
          <li>
            <strong>{mailer.name}</strong> (sous-traitant) : il envoie nos e-mails de service (confirmation d'adresse,
            réinitialisation du mot de passe, alertes de sécurité). Il reçoit votre adresse e-mail et le contenu du
            message, uniquement pour l'envoi.
          </li>
          <li>
            <strong>{host.name}</strong> (hébergeur, en Europe) : il héberge le site et la base de données. Comme sur
            tout serveur web, les requêtes (adresse IP, page demandée, date) sont enregistrées dans les journaux
            techniques du serveur, pour la sécurité et le dépannage.
          </li>
        </ul>
      </LegalSection>

      <LegalSection title="Combien de temps">
        <p>
          Vos données restent tant que votre compte existe, y compris votre numéro d'adhérent et la date de fin de saison. Si vous le supprimez, elles sont effacées immédiatement et
          définitivement. Pour limiter les tentatives abusives, un petit calcul anti-robot (ALTCHA) est demandé sur les pages de connexion, d'inscription et de « mot de passe oublié » : il s'effectue dans votre navigateur, sans service tiers ni cookie, et le serveur ne garde qu'une empreinte du défi pendant 5 minutes ; votre adresse IP est retenue 15 minutes à la connexion et
          une heure à l'inscription ; une vérification d'adhésion refusée garde, 10 minutes (une heure pour un même numéro), votre adresse IP et une empreinte du numéro saisi, sans l'e-mail d'adhésion ; lorsque vous cochez ou retirez des jeux de votre ludothèque, ou que vous proposez d'expliquer un jeu, le numéro de votre compte est retenu une heure pour plafonner le nombre de modifications, et un jour quand vous proposez le jeu d'un code-barres. Les jetons de confirmation et de réinitialisation sont supprimés au bout de 7 jours,
          les journaux des tâches automatiques au bout de 90 jours. Les journaux techniques du serveur (accès au site, adresse IP comprise) sont plafonnés en taille : les plus anciennes lignes
          sont écrasées au fil du trafic, et l'ensemble est supprimé à chaque mise à jour du site.
        </p>
      </LegalSection>

      <LegalSection title="Vos droits">
        <p>
          Vous pouvez à tout moment obtenir une copie de vos données et supprimer votre compte depuis{' '}
          <Link to="/compte" className="text-amber-700 underline">la page Mon compte</Link>. Pour rectifier une
          information, vous opposer à un traitement ou saisir l'éditrice, écrivez à {publisher.email}. En l'absence de
          réponse satisfaisante, vous pouvez saisir la CNIL (cnil.fr).
        </p>
      </LegalSection>
    </LegalPage>
  )
}
