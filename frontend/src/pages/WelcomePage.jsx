import { Link } from 'react-router-dom'
import LikedGamesQuestionnaire from '../components/LikedGamesQuestionnaire'

/* Étape d'arrivée, une seule fois : après la confirmation de l'adresse, le membre dit quels jeux repères il a aimés.
   C'est le seul écran d'inscription qui les montre ; il n'a pas de lien dans la navigation. */
export default function WelcomePage() {
  return (
    <div className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      <div>
        <h1 className="text-4xl leading-tight sm:text-5xl">Bienvenue !</h1>
        <p className="mt-1 text-lg text-stone-600">Dites-nous quels jeux vous avez aimés : vos suggestions s’en inspireront.</p>
      </div>
      <LikedGamesQuestionnaire />
      <Link to="/" className="btn btn-primary self-start">Continuer vers l’accueil</Link>
    </div>
  )
}
