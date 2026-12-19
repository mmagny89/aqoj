import { useState } from 'react'
import { putDisplayName } from '../api'
import { useAuth } from '../context/AuthContext'
import { ErrorMessage, Field } from './forms'

/* Le nom affiché du compte, demandé à l'inscription et réglé ici : un seul nom pour toutes les fonctions qui montrent
   quelqu'un aux autres membres (invité, envies partagées, « je veux bien expliquer », signature des conseils).
   Jamais l'adresse e-mail. */
export default function DisplayNameForm() {
  const { user, updateUser } = useAuth()
  const [name, setName] = useState(user?.displayName ?? '')
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [saving, setSaving] = useState(false)

  const save = async (e) => {
    e.preventDefault()
    setError('')
    setMessage('')
    setSaving(true)
    try {
      const res = await putDisplayName(name.trim())
      setName(res.displayName)
      updateUser({ displayName: res.displayName })
      setMessage('Nom enregistré.')
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <section className="panel flex flex-col gap-3 p-5 sm:p-6" aria-labelledby="titre-nom-affiche">
      <h2 id="titre-nom-affiche" className="text-2xl">Mon nom affiché</h2>
      <p className="text-stone-600">
        Le nom que voient les autres membres quand vous êtes invité, que vous partagez vos envies, que vous vous proposez
        d’expliquer un jeu ou que vous conseillez un jeu. Jamais votre adresse e-mail.
      </p>
      <form onSubmit={save} className="flex flex-col gap-3">
        <Field label="Nom affiché" hint="(2 à 30 caractères)" required maxLength={30} autoComplete="nickname" value={name} onChange={e => setName(e.target.value)} />
        <ErrorMessage>{error}</ErrorMessage>
        {message && <p role="status" className="font-bold text-brand-green">{message}</p>}
        <div>
          <button type="submit" disabled={saving} className="btn btn-secondary">{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </form>
    </section>
  )
}
