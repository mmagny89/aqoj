import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import WelcomePage from './WelcomePage'

const updateUser = vi.fn()
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: { id: 1, displayName: '' }, updateUser }) }))
vi.mock('../components/TasteGames', () => ({ default: () => <p>grille des repères</p> }))
vi.mock('../api', () => ({
  completeOnboarding: vi.fn(),
  deleteWishSharing: vi.fn(),
  getGroupProfile: vi.fn(),
  getWishSharing: vi.fn(),
  putDisplayName: vi.fn(),
  putGroupProfile: vi.fn(),
  putWishSharing: vi.fn(),
}))
import { completeOnboarding, deleteWishSharing, getGroupProfile, getWishSharing, putDisplayName, putGroupProfile } from '../api'

describe('WelcomePage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getGroupProfile.mockResolvedValue({ refused: false })
    getWishSharing.mockResolvedValue({ enabled: false })
    putDisplayName.mockResolvedValue({ displayName: 'Camille' })
    putGroupProfile.mockResolvedValue({})
    deleteWishSharing.mockResolvedValue(null)
    completeOnboarding.mockResolvedValue({ user: { onboarded: true } })
  })

  it('demande d’abord le nom, puis montre les jeux repères', async () => {
    render(<MemoryRouter><WelcomePage /></MemoryRouter>)
    expect(screen.getByRole('heading', { name: 'Bienvenue !' })).toBeInTheDocument()

    await userEvent.type(screen.getByLabelText(/Nom affiché/), 'Camille')
    await userEvent.click(screen.getByRole('button', { name: 'Continuer' }))

    expect(putDisplayName).toHaveBeenCalledWith('Camille')
    // Les deux choix de visibilité partent sur « non » : rien n'est montré sans un oui.
    await waitFor(() => expect(deleteWishSharing).toHaveBeenCalled())
    expect(putGroupProfile).toHaveBeenCalledWith({ refused: true })
    expect(await screen.findByText('grille des repères')).toBeInTheDocument()
    expect(updateUser).toHaveBeenCalledWith({ displayName: 'Camille' })
  })
})
