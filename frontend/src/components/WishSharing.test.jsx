import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import WishSharing from './WishSharing'
import { deleteWishSharing, getWishSharing, putWishSharing } from '../api'

vi.mock('../api', () => ({ getWishSharing: vi.fn(), putWishSharing: vi.fn(), deleteWishSharing: vi.fn() }))

describe('WishSharing (F32)', () => {
  beforeEach(() => vi.clearAllMocks())

  // F32-S09
  it('F32-S09 : case décochée par défaut, libellée, nom pré-rempli seulement une fois cochée', async () => {
    getWishSharing.mockResolvedValue({ enabled: false, displayName: 'Pat' })
    render(<WishSharing />)

    const case_ = await screen.findByRole('checkbox', { name: 'Montrer mes envies aux autres membres' })
    expect(case_).not.toBeChecked()
    expect(screen.queryByLabelText(/Nom affiché/)).not.toBeInTheDocument()

    await userEvent.tab()
    expect(case_).toHaveFocus()
    await userEvent.keyboard(' ')
    expect(case_).toBeChecked()
    expect(screen.getByLabelText(/Nom affiché/)).toHaveValue('Pat')
  })

  // F32-S09
  it('F32-S09 : enregistre le nom, puis décocher coupe le partage', async () => {
    getWishSharing.mockResolvedValue({ enabled: false, displayName: null })
    putWishSharing.mockResolvedValue({ enabled: true, displayName: 'Alice' })
    deleteWishSharing.mockResolvedValue(null)
    render(<WishSharing />)

    await userEvent.click(await screen.findByRole('checkbox'))
    await userEvent.type(screen.getByLabelText(/Nom affiché/), '  Alice ')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))
    expect(putWishSharing).toHaveBeenCalledWith('Alice')
    expect(await screen.findByText('Partage enregistré.')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('checkbox'))
    expect(deleteWishSharing).toHaveBeenCalled()
    expect(await screen.findByText(/ne sont plus visibles/)).toBeInTheDocument()
    expect(screen.getByRole('checkbox')).not.toBeChecked()
  })

  it('F32-S09 : affiche l’erreur du serveur sur un nom refusé', async () => {
    getWishSharing.mockResolvedValue({ enabled: true, displayName: 'x' })
    putWishSharing.mockRejectedValue(new Error('Le nom affiché doit compter de 2 à 30 caractères'))
    render(<WishSharing />)

    await userEvent.click(await screen.findByRole('button', { name: 'Enregistrer' }))
    expect(await screen.findByText(/doit compter de 2 à 30/)).toBeInTheDocument()
  })
})

describe('WishSharing compact', () => {
  beforeEach(() => vi.clearAllMocks())

  it('une ligne d’état et un lien vers Mon compte, sans le formulaire', async () => {
    getWishSharing.mockResolvedValue({ enabled: true, displayName: 'Rox' })
    render(<MemoryRouter><WishSharing compact /></MemoryRouter>)
    expect(await screen.findByText('Envies visibles sous le nom « Rox »')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Régler dans Mon compte' })).toHaveAttribute('href', '/compte#profil')
    expect(screen.queryByRole('checkbox')).toBeNull()
  })
})
