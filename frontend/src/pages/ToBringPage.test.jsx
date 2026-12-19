import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import ToBringPage from './ToBringPage'
import { getToBring, getWishSharing } from '../api'

vi.mock('../api', () => ({ getToBring: vi.fn(), getWishSharing: vi.fn(), putWishSharing: vi.fn(), deleteWishSharing: vi.fn() }))
vi.mock('../components/GameCard', () => ({ default: ({ game }) => <article>{game.name}</article> }))

const ouvrir = () => render(<MemoryRouter><ToBringPage /></MemoryRouter>)

describe('ToBringPage (F33)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getWishSharing.mockResolvedValue({ enabled: true, displayName: 'Moi' })
  })

  it('F33-S07 : 20 noms puis « et 5 autres »', async () => {
    const names = Array.from({ length: 20 }, (_, i) => `Membre ${String(i + 1).padStart(2, '0')}`)
    getToBring.mockResolvedValue([{ game: { id: 1, name: 'Azul' }, wishers: { names, others: 5 } }])
    ouvrir()

    expect(await screen.findByText('Azul')).toBeInTheDocument()
    expect(screen.getByText(/Souhaité par Membre 01, .*Membre 20 et 5 autres$/)).toBeInTheDocument()
  })

  it('F33-S07 : un seul autre s’accorde au singulier, et un nom seul reste seul', async () => {
    getToBring.mockResolvedValue([
      { game: { id: 1, name: 'Azul' }, wishers: { names: ['Alice'], others: 0 } },
      { game: { id: 2, name: 'Catan' }, wishers: { names: ['Bob'], others: 1 } },
    ])
    ouvrir()

    expect(await screen.findByText('Souhaité par Alice')).toBeInTheDocument()
    expect(screen.getByText('Souhaité par Bob et 1 autre')).toBeInTheDocument()
  })

  it('F33-S10 : état vide expliqué, avec un lien vers le réglage dans Mon compte', async () => {
    getToBring.mockResolvedValue([])
    ouvrir()

    const lien = await screen.findByRole('link', { name: /réglez le partage de vos propres envies/ })
    expect(lien).toHaveAttribute('href', '/compte#profil')
    expect(screen.queryByRole('checkbox')).toBeNull()
  })

  it('F33-S10 : invite à partager (sans l’exiger) quand le réglage est coupé', async () => {
    getToBring.mockResolvedValue([])
    getWishSharing.mockResolvedValue({ enabled: false, displayName: null })
    ouvrir()

    expect(await screen.findByText('Vos envies ne sont pas partagées')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Régler' })).toHaveAttribute('href', '/compte#profil')
  })

  it('F33-S10 : quand je partage déjà, une ligne d’état avec mon nom', async () => {
    getToBring.mockResolvedValue([])
    ouvrir()

    expect(await screen.findByText('Vos envies sont visibles sous le nom « Moi »')).toBeInTheDocument()
    expect(screen.queryByText('Vos envies ne sont pas partagées')).toBeNull()
  })
})
