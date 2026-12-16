import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import GameCard from '../components/GameCard'
import { MyGamesProvider } from './MyGamesContext'
import { getGameStates, removeFromLibrary, setGameFeedback } from '../api'

vi.mock('./AuthContext', () => ({ useAuth: () => ({ user: { id: 1 } }) }))
vi.mock('../api', () => ({
  getGameStates: vi.fn(),
  setGameFeedback: vi.fn(),
  clearGameFeedback: vi.fn(),
  addToLibrary: vi.fn(),
  removeFromLibrary: vi.fn(),
}))

const azul = { id: 7, name: 'Azul', minPlayers: 2, maxPlayers: 4 }
const catan = { id: 8, name: 'Catan', minPlayers: 3, maxPlayers: 4 }

const renderCards = () => render(
  <MemoryRouter>
    <MyGamesProvider>
      <GameCard game={azul} />
      <GameCard game={catan} />
      <GameCard game={azul} />
    </MyGamesProvider>
  </MemoryRouter>,
)

describe('MyGamesProvider et GameCard', () => {
  beforeEach(() => {
    getGameStates.mockResolvedValue({ owned: [7], verdicts: { 8: 'played_liked' } })
    setGameFeedback.mockResolvedValue({})
    removeFromLibrary.mockResolvedValue(null)
  })

  it('donne à toute carte la possession et le retour du membre, sans props de la liste', async () => {
    renderCards()

    expect(await screen.findAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(2)
    expect(screen.getByRole('button', { name: 'Je l’ai' })).toHaveAttribute('aria-pressed', 'false')
    expect(screen.getByRole('button', { name: 'J’ai joué, et j’aime : Catan' })).toHaveAttribute('aria-pressed', 'true')
  })

  it('un changement sur une carte se voit sur les autres cartes du même jeu', async () => {
    renderCards()
    const [premiere] = await screen.findAllByRole('button', { name: 'Je ne l’ai plus' })

    await userEvent.click(premiere)
    expect(removeFromLibrary).toHaveBeenCalledWith(7)
    expect(await screen.findAllByRole('button', { name: 'Je l’ai' })).toHaveLength(3)

    await userEvent.click(screen.getAllByRole('button', { name: 'J’ai joué, et j’aime : Azul' })[0])
    expect(setGameFeedback).toHaveBeenCalledWith(7, 'played_liked')
    for (const bouton of screen.getAllByRole('button', { name: 'J’ai joué, et j’aime : Azul' })) {
      expect(bouton).toHaveAttribute('aria-pressed', 'true')
    }
  })
})
