import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import GroupPage from './GroupPage'
import { getGroupMembers, getGroupRecommendation, getReferenceGames } from '../api'

vi.mock('../api', () => ({
  getReferenceGames: vi.fn(),
  getGroupRecommendation: vi.fn(),
  getGroupMembers: vi.fn(),
  setGameFeedback: vi.fn(() => Promise.resolve()),
  clearGameFeedback: vi.fn(() => Promise.resolve()),
}))

const references = Array.from({ length: 7 }, (_, i) => ({ id: i + 1, name: `Repère ${i + 1}`, image: null }))
const card = (id, name, everyone) => ({
  game: { id, name, minPlayers: 2, maxPlayers: 6, playingTime: 30, complexity: 2, audienceFamilies: [], mechanics: [] },
  fit: null,
  everyone,
  feedback: null,
})

const renderPage = async () => {
  render(<MemoryRouter><GroupPage /></MemoryRouter>)
  await screen.findByRole('button', { name: 'Aimé — Repère 1' })
}

describe('GroupPage (F24-S12)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getReferenceGames.mockResolvedValue(references)
    getGroupMembers.mockResolvedValue({ items: [] })
    getGroupRecommendation.mockResolvedValue({ players: 3, items: [card(10, 'Pour tous', true), card(11, 'Pour certains', false)] })
  })

  it('ajoute et retire des invités, huit au plus', async () => {
    const user = userEvent.setup()
    await renderPage()

    for (let i = 0; i < 7; i++) await user.click(screen.getByRole('button', { name: 'Ajouter un invité' }))
    expect(screen.getByRole('button', { name: 'Ajouter un invité' })).toBeDisabled()
    expect(screen.getByRole('button', { name: /^Invité 8/ })).toHaveFocus()

    await user.click(screen.getByRole('button', { name: 'Retirer l’invité 8' }))
    expect(screen.queryByRole('button', { name: /^Invité 8/ })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: /^Invité 7/ })).toHaveFocus()
  })

  it('limite à six jeux par invité, au clavier', async () => {
    const user = userEvent.setup()
    await renderPage()

    for (let i = 1; i <= 6; i++) {
      screen.getByRole('button', { name: `Aimé — Repère ${i}` }).focus()
      await user.keyboard('{Enter}')
    }
    expect(screen.getByRole('button', { name: 'Aimé — Repère 7' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Invité 1 · 6 jeux' })).toBeInTheDocument()
  })

  it('envoie les invités, affiche les jeux et « Recommencer » vide tout sans rien garder', async () => {
    const user = userEvent.setup()
    await renderPage()
    const submit = screen.getByRole('button', { name: 'Trouver des jeux' })

    await user.click(screen.getByRole('button', { name: 'Aimé — Repère 1' }))
    await user.click(screen.getByRole('button', { name: 'Ajouter un invité' }))
    expect(screen.getByRole('button', { name: 'Invité 2 · goûts inconnus' })).toBeInTheDocument()
    expect(screen.getByText(/ses goûts sont inconnus/)).toBeInTheDocument()
    expect(submit).toBeEnabled()
    await user.click(screen.getByRole('button', { name: 'Aimé — Repère 2' }))
    await user.click(screen.getByRole('button', { name: '1 h' }))
    await user.click(submit)

    expect(getGroupRecommendation).toHaveBeenCalledWith({ guests: [{ gameIds: [1] }, { gameIds: [2] }], maxTime: 60 })
    const list = await screen.findByRole('list', { name: 'Jeux proposés' })
    expect(within(list).getAllByText('Plaît à tout le monde')).toHaveLength(1)

    await user.click(screen.getByRole('button', { name: 'Recommencer' }))
    expect(screen.queryByRole('list', { name: 'Jeux proposés' })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Invité 1 · goûts inconnus' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /^Invité 2/ })).not.toBeInTheDocument()
    expect(localStorage.length).toBe(0)
  })

  it('choisit un membre de la plateforme comme invité, sans ses jeux', async () => {
    getGroupMembers.mockResolvedValue({ items: [{ id: 42, name: 'Camille' }, { id: 43, name: 'Noé' }] })
    const user = userEvent.setup()
    await renderPage()

    await user.click(await screen.findByRole('button', { name: 'Camille' }))
    expect(screen.getByRole('button', { name: 'Invité 1 · Camille' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Aimé — Repère 1' })).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Ajouter un invité' }))
    expect(await screen.findByRole('button', { name: 'Camille' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'Noé' }))
    await user.click(screen.getByRole('button', { name: 'Trouver des jeux' }))

    expect(getGroupRecommendation).toHaveBeenCalledWith({ guests: [{ memberId: 42 }, { memberId: 43 }] })
  })

  it('explique comment être proposable quand personne ne l’est encore', async () => {
    await renderPage()
    expect(screen.getByText('Un membre de la plateforme ?')).toBeInTheDocument()
    expect(await screen.findByText(/Aucun membre n’est encore proposable/)).toBeInTheDocument()
  })
})
