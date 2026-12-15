import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import SentRecommendationsPage from './SentRecommendationsPage'

let currentUser = { email: 'a@example.test', isAnimator: true }
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: currentUser }) }))
vi.mock('../api', () => ({ getSentRecommendations: vi.fn(), deleteRecommendation: vi.fn() }))
import { deleteRecommendation, getSentRecommendations } from '../api'

const renderPage = () => render(
  <MemoryRouter initialEntries={['/animation/mes-envois']}>
    <Routes>
      <Route path="/" element={<p>accueil</p>} />
      <Route path="/animation/mes-envois" element={<SentRecommendationsPage />} />
    </Routes>
  </MemoryRouter>,
)

describe('SentRecommendationsPage (F22)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    currentUser = { email: 'a@example.test', isAnimator: true }
    getSentRecommendations.mockResolvedValue({
      lastAuthorName: 'Camille',
      items: [
        { id: 1, game: { id: 5, name: 'Azul' }, authorName: 'Camille', note: 'Beau', createdAt: '2026-12-10T10:00:00+00:00', target: 'all' },
        { id: 2, game: { id: 6, name: 'Catan' }, authorName: 'Camille', note: null, createdAt: '2026-12-11T10:00:00+00:00', target: 'member' },
      ],
    })
  })

  // F22-S09 / S14 : liste sans identité de destinataire, retrait au clavier
  it('F22-S09 : liste « tous » ou « un membre » et retire un envoi', async () => {
    deleteRecommendation.mockResolvedValue(null)
    renderPage()
    expect(await screen.findByText(/Tous les membres · signé « Camille »/)).toBeInTheDocument()
    expect(screen.getByText(/Un membre · signé/)).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Retirer l’envoi pour Azul' }))

    expect(deleteRecommendation).toHaveBeenCalledWith(1)
    expect(screen.queryByText('Azul')).toBeNull()
    expect(screen.getByText('Catan')).toBeInTheDocument()
  })

  it('renvoie un membre simple à l’accueil sans appeler l’API', () => {
    currentUser = { email: 'm@example.test' }
    renderPage()
    expect(screen.getByText('accueil')).toBeInTheDocument()
    expect(getSentRecommendations).not.toHaveBeenCalled()
  })
})
