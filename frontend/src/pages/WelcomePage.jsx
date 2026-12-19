import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { completeOnboarding, deleteWishSharing, getGroupProfile, getWishSharing, putDisplayName, putGroupProfile, putWishSharing } from '../api'
import { useAuth } from '../context/AuthContext'
import { ErrorMessage, Field } from '../components/forms'
import TasteGames from '../components/TasteGames'

/* Accueil de première connexion, en deux écrans. 1. Le profil : nom affiché (obligatoire), être proposé comme invité,
   montrer ses envies de jeu. 2. Les goûts, par les jeux repères. Les deux choix de visibilité partent sur « non » : rien
   n'est montré aux autres membres sans un oui. Tout se change ensuite dans Mon compte. */
function ChoiceGroup({ legend, help, value, onChange, yes, no }) {
  return (
    <fieldset className="flex flex-col gap-1">
      <legend className="font-bold">{legend}</legend>
      <p className="m-0 text-stone-600">{help}</p>
      {[[true, yes], [false, no]].map(([v, label]) => (
        <label key={String(v)} className="flex min-h-11 cursor-pointer items-center gap-3">
          <input type="radio" className="size-5" name={legend} checked={value === v} onChange={() => onChange(v)} />
          {label}
        </label>
      ))}
    </fieldset>
  )
}

export default function WelcomePage() {
  const { user, updateUser } = useAuth()
  const navigate = useNavigate()
  const [step, setStep] = useState(1)
  const [name, setName] = useState(user?.displayName ?? '')
  const [listed, setListed] = useState(false)
  const [sharing, setSharing] = useState(false)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    // Un accueil repris à moitié (page rechargée) retrouve les réglages déjà posés.
    getGroupProfile().then(p => { if (user?.displayName) setListed(!p?.refused) }).catch(() => {})
    getWishSharing().then(s => setSharing(Boolean(s?.enabled))).catch(() => {})
  }, [user?.displayName])

  const saveProfile = async (event) => {
    event.preventDefault()
    setError('')
    setSaving(true)
    try {
      const res = await putDisplayName(name.trim())
      updateUser({ displayName: res.displayName })
      await putGroupProfile({ refused: !listed })
      if (sharing) await putWishSharing()
      else await deleteWishSharing()
      setStep(2)
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  const finish = async () => {
    setError('')
    setSaving(true)
    try {
      const res = await completeOnboarding()
      updateUser({ onboarded: true, ...(res?.user ?? {}) })
      navigate('/', { replace: true })
    } catch (err) {
      setError(err.message)
      setSaving(false)
    }
  }

  return (
    <div className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      <div>
        <h1 className="text-4xl leading-tight sm:text-5xl">Bienvenue !</h1>
        <p className="mt-1 text-lg text-stone-600">Étape {step} sur 2. Vous pourrez tout modifier quand vous voulez dans Mon compte.</p>
      </div>
      {step === 1 && (
        <form onSubmit={saveProfile} className="panel flex flex-col gap-5 p-5 sm:p-6" aria-labelledby="titre-profil-accueil">
          <h2 id="titre-profil-accueil" className="text-2xl">Votre profil</h2>
          <Field label="Nom affiché" hint="(2 à 30 caractères, visible des autres membres, jamais votre e-mail)" required maxLength={30} autoComplete="nickname" value={name} onChange={e => setName(e.target.value)} />
          <ChoiceGroup
            legend="Être référencé sur le site"
            help="Les autres membres pourront vous choisir comme invité dans « On joue à plusieurs ? », sous votre nom affiché seulement."
            value={listed}
            onChange={setListed}
            yes="Oui, je peux être proposé comme invité"
            no="Non, je ne veux pas être proposé"
          />
          <ChoiceGroup
            legend="Partager mes envies de jeu"
            help="Les jeux auxquels vous voulez jouer, vus par les membres qui les ont dans leur ludothèque, sous votre nom affiché."
            value={sharing}
            onChange={setSharing}
            yes="Oui, montrer mes envies"
            no="Non, les garder pour moi"
          />
          <ErrorMessage>{error}</ErrorMessage>
          <div><button type="submit" disabled={saving} className="btn btn-primary">{saving ? 'Enregistrement…' : 'Continuer'}</button></div>
        </form>
      )}
      {step === 2 && (
        <section className="panel flex flex-col gap-4 p-5 sm:p-6" aria-labelledby="titre-gouts-accueil">
          <div>
            <h2 id="titre-gouts-accueil" className="text-2xl">Quels jeux avez-vous aimés ?</h2>
            <p className="mt-1 text-stone-700">Parmi ces jeux connus, cochez ceux que vous avez aimés : vos suggestions s’en inspireront.</p>
          </div>
          <TasteGames labelledBy="titre-gouts-accueil" submitLabel="Enregistrer et terminer" onSaved={finish} />
          <ErrorMessage>{error}</ErrorMessage>
          <div><button type="button" disabled={saving} onClick={finish} className="btn btn-secondary">Passer cette étape</button></div>
        </section>
      )}
    </div>
  )
}
