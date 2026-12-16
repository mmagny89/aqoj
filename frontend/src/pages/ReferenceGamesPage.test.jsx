import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import ReferenceGamesPage from './ReferenceGamesPage'

let currentUser = { email: 'a@example.test', isAnimator: true }
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: currentUser }) }))
vi.mock('../api', () => ({ getReferenceGames: vi.fn(), putReferenceGames: vi.fn(), searchGames: vi.fn() }))
import { getReferenceGames, putReferenceGames, searchGames } from '../api'

const jeu = (id, name) => ({ id, name, image: null, families: [], owned: false, liked: false })

const renderPage = () => render(
  <MemoryRouter initialEntries={['/animation/jeux-reperes']}>
    <Routes>
      <Route path="/" element={<p>accueil</p>} />
      <Route path="/animation/jeux-reperes" element={<ReferenceGamesPage />} />
    </Routes>
  </MemoryRouter>,
)

const noms = () => screen.getAllByRole('listitem').map(li => li.querySelector('strong')?.textContent)

describe('ReferenceGamesPage (F19)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    currentUser = { email: 'a@example.test', isAnimator: true }
    getReferenceGames.mockResolvedValue([jeu(1, 'Azul'), jeu(2, 'Catan'), jeu(3, 'Dixit')])
  })

  it('F19-S12 : ordre au clavier (boutons), retrait, puis enregistrement de la nouvelle liste', async () => {
    putReferenceGames.mockResolvedValue({ gameIds: [3, 1] })
    renderPage()
    await screen.findByText('Catan')

    await userEvent.click(screen.getByRole('button', { name: 'Monter Dixit' }))
    await userEvent.click(screen.getByRole('button', { name: 'Monter Dixit' }))
    await userEvent.click(screen.getByRole('button', { name: 'Retirer Catan' }))
    expect(noms()).toEqual(['Dixit', 'Azul'])

    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer la liste' }))

    expect(putReferenceGames).toHaveBeenCalledWith([3, 1])
    expect(await screen.findByText('Liste enregistrée.')).toBeInTheDocument()
  })

  it('F19-S12 : ajoute un jeu de base trouvé, jamais une extension ni un jeu déjà choisi', async () => {
    searchGames.mockResolvedValue([
      { id: 9, name: 'Wingspan', isExpansion: false },
      { id: 10, name: 'Wingspan Asie', isExpansion: true },
      { id: 1, name: 'Azul', isExpansion: false },
    ])
    renderPage()
    await screen.findByText('Catan')

    await userEvent.type(screen.getByLabelText('Ajouter un jeu'), 'Win')
    expect(await screen.findByRole('button', { name: /Ajouter Wingspan$/ })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Wingspan Asie/ })).toBeNull()
    expect(screen.queryByRole('button', { name: /Ajouter Azul/ })).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: /Ajouter Wingspan$/ }))

    expect(noms()).toEqual(['Azul', 'Catan', 'Dixit', 'Wingspan'])
  })

  it('F19-S12 : le refus du serveur est annoncé', async () => {
    putReferenceGames.mockRejectedValue(new Error('Trop de modifications en peu de temps.'))
    renderPage()
    await screen.findByText('Catan')
    await userEvent.click(screen.getByRole('button', { name: 'Retirer Azul' }))
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer la liste' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de modifications')
  })

  it('F19-S12 : un membre simple est renvoyé à l’accueil', () => {
    currentUser = { email: 'm@example.test' }
    renderPage()

    expect(screen.getByText('accueil')).toBeInTheDocument()
    expect(getReferenceGames).not.toHaveBeenCalled()
  })
})
