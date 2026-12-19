import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import WishSharing from './WishSharing'
import { deleteWishSharing, getWishSharing, putWishSharing } from '../api'

vi.mock('../api', () => ({ getWishSharing: vi.fn(), putWishSharing: vi.fn(), deleteWishSharing: vi.fn() }))

describe('WishSharing (F32)', () => {
  beforeEach(() => vi.clearAllMocks())

  // F32-S09
  it('F32-S09 : case décochée par défaut, libellée, sans champ de nom', async () => {
    getWishSharing.mockResolvedValue({ enabled: false, displayName: 'Pat' })
    render(<WishSharing />)

    const case_ = await screen.findByRole('checkbox', { name: 'Montrer mes envies aux autres membres' })
    expect(case_).not.toBeChecked()
    expect(screen.queryByLabelText(/Nom affiché/)).not.toBeInTheDocument()
    expect(screen.getByText(/« Pat »/)).toBeInTheDocument()

    await userEvent.tab()
    expect(case_).toHaveFocus()
  })

  // F32-S09
  it('F32-S09 : cocher active le partage sous le nom du compte, décocher le coupe', async () => {
    getWishSharing.mockResolvedValue({ enabled: false, displayName: 'Alice' })
    putWishSharing.mockResolvedValue({ enabled: true, displayName: 'Alice' })
    deleteWishSharing.mockResolvedValue(null)
    render(<WishSharing />)

    await userEvent.click(await screen.findByRole('checkbox'))
    expect(putWishSharing).toHaveBeenCalledWith()
    expect(await screen.findByText('Vos envies sont visibles des autres membres.')).toBeInTheDocument()
    expect(screen.getByRole('checkbox')).toBeChecked()

    await userEvent.click(screen.getByRole('checkbox'))
    expect(deleteWishSharing).toHaveBeenCalled()
    expect(await screen.findByText(/ne sont plus visibles/)).toBeInTheDocument()
    expect(screen.getByRole('checkbox')).not.toBeChecked()
  })

  it('F32-S09 : affiche l’erreur du serveur (nom du compte absent) et ne coche pas', async () => {
    getWishSharing.mockResolvedValue({ enabled: false, displayName: null })
    putWishSharing.mockRejectedValue(new Error('Renseignez d’abord votre nom affiché dans Mon compte.'))
    render(<WishSharing />)

    await userEvent.click(await screen.findByRole('checkbox'))
    expect(await screen.findByText(/nom affiché dans Mon compte/)).toBeInTheDocument()
    expect(screen.getByRole('checkbox')).not.toBeChecked()
  })
})
