import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import ToBringPage from './ToBringPage'
import { getToBring } from '../api'

vi.mock('../api', () => ({ getToBring: vi.fn() }))
vi.mock('../components/GameCard', () => ({ default: ({ game, banner }) => <article>{game.name}<p>{banner}</p></article> }))

const ouvrir = () => render(<MemoryRouter><ToBringPage /></MemoryRouter>)

describe('ToBringPage (F33)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('F33-S07 : 20 noms puis « et 5 autres »', async () => {
    const names = Array.from({ length: 20 }, (_, i) => `Membre ${String(i + 1).padStart(2, '0')}`)
    getToBring.mockResolvedValue([{ game: { id: 1, name: 'Azul' }, wishers: { names, others: 5 } }])
    ouvrir()

    expect(await screen.findByText('Azul')).toBeInTheDocument()
    expect(screen.getByText(/^Membre 01, .*Membre 20 et 5 autres ont envie d’y jouer$/)).toBeInTheDocument()
  })

  it('F33-S07 : un seul autre s’accorde au singulier, et un nom seul reste seul', async () => {
    getToBring.mockResolvedValue([
      { game: { id: 1, name: 'Azul' }, wishers: { names: ['Alice'], others: 0 } },
      { game: { id: 2, name: 'Catan' }, wishers: { names: ['Bob'], others: 1 } },
    ])
    ouvrir()

    expect(await screen.findByText('Alice a envie d’y jouer')).toBeInTheDocument()
    expect(screen.getByText('Bob et 1 autre ont envie d’y jouer')).toBeInTheDocument()
  })

  it('F33-S10 : état vide expliqué, avec un lien vers le réglage dans Mon compte', async () => {
    getToBring.mockResolvedValue([])
    ouvrir()

    const lien = await screen.findByRole('link', { name: /réglez le partage de vos propres envies/ })
    expect(lien).toHaveAttribute('href', '/compte#profil')
  })
})
