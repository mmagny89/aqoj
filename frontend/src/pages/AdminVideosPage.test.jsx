import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import AdminVideosPage from './AdminVideosPage'

vi.mock('../api', () => ({ getAdminVideos: vi.fn(), attachRuleVideo: vi.fn(), ignoreRuleVideo: vi.fn(), detachRuleVideo: vi.fn(), searchGames: vi.fn() }))
import { attachRuleVideo, detachRuleVideo, getAdminVideos, ignoreRuleVideo, searchGames } from '../api'

const file = () => ({
  pending: [{
    id: 5, youtubeId: 'yt5', title: 'Ludochrono - Azul', publishedAt: '2026-01-10 10:00:00',
    candidates: [{ id: 1, name: 'Azul', currentVideo: null }, { id: 2, name: 'Azul Duel', currentVideo: 'Ancienne vidéo' }],
  }],
  pendingTotal: 1,
  autoTotal: 1,
  auto: [{ id: 9, youtubeId: 'yt9', title: 'Ludochrono - Sagrada', game: { id: 3, name: 'Sagrada' } }],
})

describe('AdminVideosPage (F17)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getAdminVideos.mockImplementation(async (q, tab) => ({ ...file(), pending: tab === 'pending' ? file().pending : [], auto: tab === 'auto' ? file().auto : [] }))
    attachRuleVideo.mockResolvedValue({ ok: true })
    ignoreRuleVideo.mockResolvedValue({ ok: true })
    detachRuleVideo.mockResolvedValue({ ok: true })
  })

  // F17-S06
  it('rattache une vidéo en attente au jeu choisi', async () => {
    render(<AdminVideosPage />)
    await userEvent.click(await screen.findByRole('button', { name: /Rattacher à ce jeu\s*:\s*Azul$/ }))
    expect(attachRuleVideo).toHaveBeenCalledWith(5, 1, false)
  })

  // F17-S09 : le remplacement demande confirmation
  it('demande confirmation avant de remplacer une vidéo existante', async () => {
    const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true)
    render(<AdminVideosPage />)
    const bouton = await screen.findByRole('button', { name: /Rattacher à ce jeu\s*:\s*Azul Duel/ })

    await userEvent.click(bouton)
    expect(attachRuleVideo).not.toHaveBeenCalled()
    await userEvent.click(bouton)
    expect(confirmSpy).toHaveBeenCalledTimes(2)
    expect(attachRuleVideo).toHaveBeenCalledWith(5, 2, true)
    confirmSpy.mockRestore()
  })

  it('ignore une vidéo en attente et détache une vidéo automatique', async () => {
    render(<AdminVideosPage />)
    await userEvent.click(await screen.findByRole('button', { name: /Ignorer/ }))
    expect(ignoreRuleVideo).toHaveBeenCalledWith(5)
    await userEvent.click(screen.getByRole('tab', { name: /Rattachées automatiquement/ }))
    await userEvent.click(await screen.findByRole('button', { name: /Détacher/ }))
    expect(detachRuleVideo).toHaveBeenCalledWith(9)
  })

  it('range les files en onglets avec leur total', async () => {
    render(<AdminVideosPage />)
    expect(await screen.findByRole('tab', { name: 'À arbitrer (1)', selected: true })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Détacher/ })).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('tab', { name: 'Rattachées automatiquement (1)' }))
    expect(screen.queryByRole('button', { name: /Ignorer/ })).not.toBeInTheDocument()
  })

  it('envoie la recherche au serveur après un court délai', async () => {
    render(<AdminVideosPage />)
    await userEvent.type(await screen.findByRole('searchbox', { name: /Rechercher/ }), 'azul')
    await waitFor(() => expect(getAdminVideos).toHaveBeenLastCalledWith('azul', 'pending', 0))
  })

  it('affiche l’erreur du serveur', async () => {
    attachRuleVideo.mockRejectedValue(new Error('Vidéo ou jeu introuvable.'))
    render(<AdminVideosPage />)
    await userEvent.click(await screen.findByRole('button', { name: /Rattacher à ce jeu\s*:\s*Azul$/ }))
    expect(await screen.findByText('Vidéo ou jeu introuvable.')).toBeInTheDocument()
  })

  it('rattache à un jeu cherché dans le catalogue, avec confirmation si le jeu a déjà une vidéo', async () => {
    searchGames.mockResolvedValue([{ id: 40, name: 'Azul Duel' }])
    attachRuleVideo.mockRejectedValueOnce(Object.assign(new Error('Ce jeu a déjà une vidéo'), { status: 409, data: { current: { id: 9, title: 'Ancienne' } } }))
    const confirmer = vi.spyOn(window, 'confirm').mockReturnValue(true)
    render(<AdminVideosPage />)

    await userEvent.click((await screen.findAllByText(/^Chercher un autre jeu/))[0])
    await userEvent.type(screen.getAllByRole('searchbox', { name: /Jeu de la vidéo/ })[0], 'duel')
    await userEvent.click(await screen.findByRole('button', { name: /^Azul Duel/ }))

    await waitFor(() => expect(attachRuleVideo).toHaveBeenLastCalledWith(5, 40, true))
    expect(attachRuleVideo).toHaveBeenCalledWith(5, 40, false)
    expect(confirmer.mock.calls[0][0]).toContain('Ancienne')
    confirmer.mockRestore()
  })
})
