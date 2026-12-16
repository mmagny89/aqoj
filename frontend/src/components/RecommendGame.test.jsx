import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import RecommendGame from './RecommendGame'
import { deleteRecommendation, getSentRecommendations, sendRecommendation } from '../api'

vi.mock('../api', () => ({ getSentRecommendations: vi.fn(), sendRecommendation: vi.fn(), deleteRecommendation: vi.fn() }))

const renderDialog = (props = {}) => {
  const onClose = vi.fn()
  const onSaved = vi.fn()
  render(<RecommendGame gameId={7} open onClose={onClose} onSaved={onSaved} {...props} />)
  return { onClose, onSaved }
}

describe('RecommendGame (F22)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getSentRecommendations.mockResolvedValue({ items: [], lastAuthorName: 'Camille' })
    sendRecommendation.mockResolvedValue(null)
    deleteRecommendation.mockResolvedValue(null)
  })

  it('conseille le jeu à tous, sans destinataire, avec la signature pré-remplie', async () => {
    const { onClose, onSaved } = renderDialog()
    expect(await screen.findByLabelText(/Signature/)).toHaveValue('Camille')
    expect(screen.queryByLabelText(/e-mail/)).not.toBeInTheDocument()

    await userEvent.type(screen.getByLabelText(/Votre mot/), 'À essayer')
    expect(screen.getByLabelText(/Votre mot/).closest('div')).toHaveTextContent('9/280')
    await userEvent.click(screen.getByRole('button', { name: 'Conseiller' }))

    expect(sendRecommendation).toHaveBeenCalledWith({ gameId: 7, authorName: 'Camille', note: 'À essayer' })
    expect(onSaved).toHaveBeenCalled()
    expect(onClose).toHaveBeenCalled()
  })

  it('modifie ou retire le conseil en cours', async () => {
    const current = { id: 3, authorName: 'Dana', note: 'Un régal', canRemove: true }
    const { onSaved } = renderDialog({ current })
    expect(screen.getByRole('dialog', { name: 'Modifier le conseil de l’asso' })).toBeInTheDocument()
    expect(screen.getByLabelText(/Votre mot/)).toHaveValue('Un régal')

    await userEvent.click(screen.getByRole('button', { name: 'Retirer le conseil' }))

    expect(deleteRecommendation).toHaveBeenCalledWith(3)
    expect(onSaved).toHaveBeenCalled()
  })

  it('n’offre pas le retrait d’un conseil d’un autre animateur', () => {
    renderDialog({ current: { id: 3, authorName: 'Dana', note: null, canRemove: false } })
    expect(screen.queryByRole('button', { name: 'Retirer le conseil' })).not.toBeInTheDocument()
  })

  it('affiche l’erreur du serveur', async () => {
    sendRecommendation.mockRejectedValue(new Error('La signature doit compter de 2 à 30 caractères, sans adresse e-mail ni lien.'))
    const { onClose } = renderDialog()
    await screen.findByDisplayValue('Camille')
    await userEvent.click(screen.getByRole('button', { name: 'Conseiller' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('La signature doit compter')
    expect(onClose).not.toHaveBeenCalled()
  })
})
