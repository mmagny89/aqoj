import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { getRegistrationConfig, register as apiRegister } from '../api'
import { AuthCard, ErrorMessage, Field, PasswordField } from '../components/forms'
import ResendVerification from '../components/ResendVerification'

const linkButton = 'inline-flex min-h-11 items-center px-1 font-bold text-brand-blue underline underline-offset-4'

export default function RegisterPage() {
  const [displayName, setDisplayName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  // Numéro d'adhérent et e-mail d'adhésion : celui-ci reprend l'e-mail du compte tant qu'on n'y a pas touché.
  const [membershipNumber, setMembershipNumber] = useState('')
  const [membershipEmail, setMembershipEmail] = useState(null)
  // Un lien d'invitation (`/inscription?code=XXXX`) renseigne le code d'avance et ouvre la voie du code.
  const [params] = useSearchParams()
  const [code, setCode] = useState(() => params.get('code') ?? '')
  const [viaCode, setViaCode] = useState(() => Boolean(params.get('code')))
  const [sent, setSent] = useState(false)
  // `adhesion` (par défaut, le plus fermé), `code` ou `libre` (développement).
  const [mode, setMode] = useState('adhesion')
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    getRegistrationConfig().then(config => { if (config?.mode) setMode(config.mode) }).catch(() => {})
  }, [])

  // Voie d'entrée : le numéro d'adhérent, sauf si le mode n'admet que le code ou si on a choisi le code.
  const withMembership = mode === 'adhesion' && !viaCode
  const withCode = mode === 'code' || mode === 'libre' || viaCode
  const codeRequired = mode === 'code' || viaCode

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError(null)

    setLoading(true)
    try {
      // Pas de session : l'adresse doit d'abord être confirmée par le lien envoyé.
      const extras = withMembership
        ? { membershipNumber: membershipNumber.trim(), membershipEmail: (membershipEmail ?? email).trim() }
        : { code: code.trim() }
      await apiRegister(email, password, { ...extras, displayName: displayName.trim() })
      setSent(true)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }

  if (sent) {
    return (
      <AuthCard
        title="Vérifiez vos e-mails"
        footer={<Link to="/connexion" className="inline-flex min-h-11 items-center px-1 font-bold text-brand-blue underline underline-offset-4">Retour à la connexion</Link>}
      >
        <p role="status" className="leading-relaxed">
          Compte créé. Un e-mail de confirmation vient de partir pour <strong className="break-all">{email}</strong> :
          ouvrez le lien qu'il contient pour activer votre compte. Il est valable sept jours.
        </p>
        <ResendVerification email={email} />
      </AuthCard>
    )
  }

  // Le message d'erreur est lié aux champs concernés : un lecteur d'écran l'annonce avec eux.
  const errorProps = error ? { 'aria-invalid': true, 'aria-describedby': 'erreur-inscription' } : {}

  return (
    <AuthCard
      title="Créer un compte"
      footer={<>Déjà un compte ? <Link to="/connexion" className="inline-flex min-h-11 items-center px-1 font-bold text-brand-blue underline underline-offset-4">Se connecter</Link></>}
    >
      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        {withMembership && (
          <p className="leading-relaxed text-stone-700">
            Réservé aux adhérents d'Envie de jouer : indiquez votre numéro d'adhérent et l'e-mail de votre adhésion.
          </p>
        )}
        <Field label="Nom affiché" hint="(2 à 30 caractères, visible des autres membres)" required maxLength={30} autoComplete="nickname" value={displayName} onChange={(e) => setDisplayName(e.target.value)} />
        <Field label="E-mail" type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
        <PasswordField label="Mot de passe" hint="(8 caractères minimum)" autoComplete="new-password" required minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} />
        {withMembership && (
          <>
            <Field
              label="Numéro d'adhérent"
              hint="(par exemple EDJ-0123)"
              type="text"
              autoComplete="off"
              autoCapitalize="characters"
              required
              value={membershipNumber}
              onChange={(e) => setMembershipNumber(e.target.value)}
              {...errorProps}
            />
            <Field
              label="E-mail de votre adhésion"
              hint="(modifiable)"
              type="email"
              autoComplete="off"
              required
              value={membershipEmail ?? email}
              onChange={(e) => setMembershipEmail(e.target.value)}
              {...errorProps}
            />
          </>
        )}
        {withCode && (
          <Field
            label="Code d'invitation"
            hint={codeRequired ? '(donné par l\'association)' : '(facultatif)'}
            type="text"
            autoComplete="off"
            autoCapitalize="characters"
            required={codeRequired}
            value={code}
            onChange={(e) => setCode(e.target.value)}
            {...(codeRequired ? errorProps : {})}
          />
        )}
        <ErrorMessage id="erreur-inscription">{error}</ErrorMessage>
        <button type="submit" disabled={loading} className="btn btn-primary w-full">
          {loading ? 'Création…' : 'Créer mon compte'}
        </button>
      </form>
      {mode === 'adhesion' && (
        <p>
          {viaCode
            ? <button type="button" onClick={() => { setViaCode(false); setError(null) }} className={linkButton}>Je suis adhérent : utiliser mon numéro</button>
            : <button type="button" onClick={() => { setViaCode(true); setError(null) }} className={linkButton}>J'ai un code d'invitation</button>}
        </p>
      )}
    </AuthCard>
  )
}
