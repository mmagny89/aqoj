import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import MembershipPage from './MembershipPage'

const login = vi.fn()
let currentUser = { email: 'a@example.test', membershipNumber: null }
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: currentUser, login }) }))
vi.mock('../api', () => ({ attachMembership: vi.fn() }))
import { attachMembership } from '../api'

const renderPage = () => render(
  <MemoryRouter initialEntries={['/compte/adhesion']}>
    <Routes>
      <Route path="/" element={<p>accueil</p>} />
      <Route path="/compte/adhesion" element={<MembershipPage />} />
    </Routes>
  </MemoryRouter>,
)

describe('MembershipPage (F11)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    localStorage.setItem('aqoj_token', 'jeton')
    currentUser = { email: 'a@example.test', membershipNumber: null }
  })

  it('F11-S10 : préremplit l’e-mail d’adhésion, rattache puis ramène à l’accueil', async () => {
    attachMembership.mockResolvedValue({ email: 'a@example.test', membershipNumber: 'EDJ-0012' })
    renderPage()

    expect(screen.getByLabelText(/^E-mail de votre adhésion/)).toHaveValue('a@example.test')
    await userEvent.type(screen.getByLabelText(/^Numéro d'adhérent/), 'EDJ-0012')
    await userEvent.click(screen.getByRole('button', { name: 'Rattacher mon adhésion' }))

    expect(attachMembership).toHaveBeenCalledWith('EDJ-0012', 'a@example.test')
    expect(login).toHaveBeenCalledWith('jeton', { email: 'a@example.test', membershipNumber: 'EDJ-0012' })
    expect(await screen.findByText('accueil')).toBeInTheDocument()
  })

  it('F11-S10 : l’e-mail d’adhésion peut différer de celui du compte', async () => {
    attachMembership.mockResolvedValue({ membershipNumber: 'EDJ-0012' })
    renderPage()

    await userEvent.clear(screen.getByLabelText(/^E-mail de votre adhésion/))
    await userEvent.type(screen.getByLabelText(/^E-mail de votre adhésion/), 'autre@example.test')
    await userEvent.type(screen.getByLabelText(/^Numéro d'adhérent/), 'edj 12')
    await userEvent.click(screen.getByRole('button', { name: 'Rattacher mon adhésion' }))

    expect(attachMembership).toHaveBeenCalledWith('edj 12', 'autre@example.test')
  })

  it('F11-S10 : le refus reste sur la page, annoncé et lié aux deux champs', async () => {
    attachMembership.mockRejectedValue(new Error('Numéro, e-mail ou adhésion non valides. Voir avec l’association.'))
    renderPage()

    await userEvent.type(screen.getByLabelText(/^Numéro d'adhérent/), 'EDJ-0012')
    await userEvent.click(screen.getByRole('button', { name: 'Rattacher mon adhésion' }))

    const alerte = await screen.findByRole('alert')
    expect(alerte).toHaveTextContent('Numéro, e-mail ou adhésion non valides.')
    for (const champ of [screen.getByLabelText(/^Numéro d'adhérent/), screen.getByLabelText(/^E-mail de votre adhésion/)]) {
      expect(champ).toHaveAttribute('aria-describedby', alerte.id)
      expect(champ).toBeInvalid()
    }
    expect(login).not.toHaveBeenCalled()
  })

  it('affiche l’adhésion déjà rattachée au lieu du formulaire', () => {
    currentUser = { email: 'a@example.test', membershipNumber: 'EDJ-0012', membershipValidUntil: '2027-09-30' }
    renderPage()

    expect(screen.getByRole('status')).toHaveTextContent('EDJ-0012')
    expect(screen.getByRole('status')).toHaveTextContent('30 septembre 2027')
    expect(screen.queryByRole('button', { name: 'Rattacher mon adhésion' })).not.toBeInTheDocument()
  })

  it('F12-S06 : un compte à l’adhésion expirée voit le message et peut rattacher à nouveau', async () => {
    currentUser = { email: 'a@example.test', membershipNumber: 'EDJ-0012', membershipValidUntil: '2026-09-30', membershipExpired: true }
    attachMembership.mockResolvedValue({ email: 'a@example.test', membershipNumber: 'EDJ-0012', membershipExpired: false })
    renderPage()

    expect(screen.getByText(/Votre adhésion n'est plus à jour/)).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText(/^Numéro d'adhérent/), 'EDJ-0012')
    await userEvent.click(screen.getByRole('button', { name: 'Rattacher mon adhésion' }))

    expect(attachMembership).toHaveBeenCalledWith('EDJ-0012', 'a@example.test')
    expect(await screen.findByText('accueil')).toBeInTheDocument()
  })

  it('F12-S06 : une adhésion à jour affiche toujours le rattachement, sans message d’expiration', () => {
    currentUser = { email: 'a@example.test', membershipNumber: 'EDJ-0012', membershipValidUntil: '2027-09-30', membershipExpired: false }
    renderPage()

    expect(screen.queryByText(/n'est plus à jour/)).not.toBeInTheDocument()
    expect(screen.getByText('Adhésion rattachée', { selector: 'h1, h2' })).toBeInTheDocument()
  })
})
