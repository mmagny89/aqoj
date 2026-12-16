import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { attachMembership } from '../api'
import { useAuth } from '../context/AuthContext'
import { AuthCard, ErrorMessage, Field } from '../components/forms'

const fmtDate = (iso) => new Date(`${iso}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })

/* Rattachement de l'adhésion à un compte existant (F11) : même vérification que l'inscription. */
export default function MembershipPage() {
  const { user, login } = useAuth()
  const navigate = useNavigate()
  const [number, setNumber] = useState('')
  // Reprend l'e-mail du compte tant qu'on n'y a pas touché ; ne part qu'avec cette demande, jamais conservé.
  const [membershipEmail, setMembershipEmail] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError(null)
    setLoading(true)
    try {
      const updated = await attachMembership(number.trim(), (membershipEmail ?? user?.email ?? '').trim())
      login(localStorage.getItem('aqoj_token'), updated)
      navigate('/', { replace: true })
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }

  // Adhésion non renouvelée (F12) : le compte est conservé, on repasse par le formulaire pour le réactiver.
  const expired = Boolean(user?.membershipExpired)

  if (user?.membershipNumber && !expired) {
    return (
      <AuthCard title="Adhésion rattachée" footer={<Link to="/" className="inline-flex min-h-11 items-center px-1 font-bold text-brand-blue underline underline-offset-4">Retour à l'accueil</Link>}>
        <p role="status" className="leading-relaxed">
          Votre compte est rattaché à l'adhésion <strong>{user.membershipNumber}</strong>
          {user.membershipValidUntil && <>, valable jusqu'au {fmtDate(user.membershipValidUntil)}</>}.
        </p>
      </AuthCard>
    )
  }

  const errorProps = error ? { 'aria-invalid': true, 'aria-describedby': 'erreur-adhesion' } : {}

  return (
    <AuthCard title={expired ? 'Renouveler mon adhésion' : 'Rattacher mon adhésion'}>
      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        {expired && (
          <p role="status" className="font-bold leading-relaxed">
            Votre adhésion n'est plus à jour. Vos données, votre ludothèque et vos goûts sont conservés : une fois votre adhésion
            renouvelée auprès de l'association, rattachez-la ci-dessous pour retrouver l'accès.
          </p>
        )}
        <p className="leading-relaxed text-stone-700">
          L'accès est réservé aux adhérents d'Envie de jouer. Indiquez votre numéro d'adhérent et l'e-mail de votre adhésion :
          l'association confirme que l'adhésion est à jour, et on ne garde que le numéro et la date de fin.
        </p>
        <Field
          label="Numéro d'adhérent"
          hint="(par exemple EDJ-0123)"
          type="text"
          autoComplete="off"
          autoCapitalize="characters"
          required
          value={number}
          onChange={(e) => setNumber(e.target.value)}
          {...errorProps}
        />
        <Field
          label="E-mail de votre adhésion"
          hint="(modifiable)"
          type="email"
          autoComplete="off"
          required
          value={membershipEmail ?? user?.email ?? ''}
          onChange={(e) => setMembershipEmail(e.target.value)}
          {...errorProps}
        />
        <ErrorMessage id="erreur-adhesion">{error}</ErrorMessage>
        <button type="submit" disabled={loading} className="btn btn-primary w-full">
          {loading ? 'Vérification…' : 'Rattacher mon adhésion'}
        </button>
      </form>
    </AuthCard>
  )
}
