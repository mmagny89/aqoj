import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import AdminBarcodesPage from './AdminBarcodesPage'

vi.mock('../api', () => ({
  getBarcodeProposals: vi.fn(), approveBarcodeProposal: vi.fn(), rejectBarcodeProposal: vi.fn(),
  getBarcodeLinks: vi.fn(), updateBarcodeLink: vi.fn(), deleteBarcodeLink: vi.fn(), searchGames: vi.fn(),
}))
import {
  approveBarcodeProposal, deleteBarcodeLink, getBarcodeLinks, getBarcodeProposals, rejectBarcodeProposal, searchGames, updateBarcodeLink,
} from '../api'

const libre = { id: 1, code: '3760267990656', createdAt: '2026-12-16T10:00:00+00:00', author: 'membre@example.test', game: { id: 10, name: 'Azul', year: 2017 }, current: null }
const liee = { id: 2, code: '3770000010510', createdAt: '2026-12-16T11:00:00+00:00', author: null, game: { id: 11, name: 'Sagrada', year: 2017 }, current: { id: 12, name: 'Catan', year: 1995 } }
const file = (items) => ({ items, total: items.length, pageSize: 20 })
const liste = () => screen.getByRole('group', { name: 'File des propositions' })

describe('AdminBarcodesPage (F27)', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    getBarcodeProposals.mockResolvedValue(file([libre, liee]))
    getBarcodeLinks.mockResolvedValue(file([{ code: libre.code, source: 'admin', game: libre.game }]))
  })

  // F27-S01, F27-S09
  it('valide sans confirmation un code libre, puis rend le focus à la liste', async () => {
    approveBarcodeProposal.mockResolvedValue({ ok: true })
    render(<AdminBarcodesPage />)
    await userEvent.click(await screen.findByRole('button', { name: /^Valider\s*: 3760267990656/ }))
    expect(approveBarcodeProposal).toHaveBeenCalledWith(1, null)
    await waitFor(() => expect(liste()).toHaveFocus())
    expect(getBarcodeProposals).toHaveBeenCalledTimes(2)
  })

  // F27-S06 : un code déjà lié à un autre jeu : ajouter (deux boîtes, un même code) ou remplacer, après confirmation
  it('propose d\u2019ajouter ou de remplacer un lien existant', async () => {
    const confirmer = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(false)
    render(<AdminBarcodesPage />)
    const bouton = await screen.findByRole('button', { name: /^Valider\s*: 3770000010510/ })
    await userEvent.click(bouton)
    expect(approveBarcodeProposal).not.toHaveBeenCalled()
    expect(confirmer.mock.calls[0][0]).toContain('Catan')

    confirmer.mockReturnValueOnce(false).mockReturnValueOnce(true)
    await userEvent.click(bouton)
    expect(approveBarcodeProposal).toHaveBeenCalledWith(2, 'replace')

    confirmer.mockReturnValueOnce(true)
    await userEvent.click(bouton)
    expect(approveBarcodeProposal).toHaveBeenLastCalledWith(2, 'add')
    confirmer.mockRestore()
  })

  // F27-S02, F27-S03
  it('refuse une proposition et annonce la file vide', async () => {
    getBarcodeProposals.mockResolvedValueOnce(file([libre])).mockResolvedValue(file([]))
    render(<AdminBarcodesPage />)
    await userEvent.click(await screen.findByRole('button', { name: /^Refuser/ }))
    expect(rejectBarcodeProposal).toHaveBeenCalledWith(1)
    expect(await screen.findByText('Aucune proposition en attente.')).toBeInTheDocument()
  })

  // F27-S04
  it('signale une proposition déjà traitée et recharge la liste', async () => {
    getBarcodeProposals.mockResolvedValueOnce(file([libre])).mockResolvedValue(file([]))
    approveBarcodeProposal.mockRejectedValue(new Error('Cette proposition a déjà été traitée.'))
    render(<AdminBarcodesPage />)
    await userEvent.click(await screen.findByRole('button', { name: /^Valider/ }))
    expect(await screen.findByRole('alert')).toHaveTextContent('déjà été traitée')
    expect(await screen.findByText('Aucune proposition en attente.')).toBeInTheDocument()
  })

  it('cherche un lien validé, change son jeu puis le retire', async () => {
    searchGames.mockResolvedValue([{ id: 20, name: 'Azul Duel' }])
    render(<AdminBarcodesPage />)
    await userEvent.type(screen.getByRole('searchbox', { name: /Rechercher un lien/ }), 'azul')
    await userEvent.click(await screen.findByRole('button', { name: /^Changer le jeu/ }))
    await userEvent.type(screen.getByRole('searchbox', { name: 'Nouveau jeu' }), 'duel')
    await userEvent.click(await screen.findByRole('button', { name: /^Azul Duel/ }))
    await userEvent.click(screen.getByRole('button', { name: /^Enregistrer/ }))
    expect(updateBarcodeLink).toHaveBeenCalledWith(libre.code, 20, libre.game.id)
    expect(getBarcodeLinks).toHaveBeenCalledWith('azul', 0)

    await userEvent.click(await screen.findByRole('button', { name: /^Retirer le lien/ }))
    expect(deleteBarcodeLink).toHaveBeenCalledWith(libre.code, libre.game.id)
  })
})
