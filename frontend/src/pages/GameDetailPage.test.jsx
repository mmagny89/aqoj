import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import GameDetailPage from './GameDetailPage'

vi.mock('../api', () => ({ getGame: vi.fn(), getSimilarGames: vi.fn(), createSession: vi.fn(), addToLibrary: vi.fn(), removeFromLibrary: vi.fn(), putAssociationNote: vi.fn(), getSentRecommendations: vi.fn(() => Promise.resolve({ items: [], lastAuthorName: null })), sendRecommendation: vi.fn(), deleteRecommendation: vi.fn(), putExplain: vi.fn(), deleteExplain: vi.fn(), putGameRating: vi.fn(), deleteGameRating: vi.fn() }))
vi.mock('../context/AuthContext', () => ({ useAuth: vi.fn() }))
import { getGame, getSimilarGames, createSession, putAssociationNote, addToLibrary, removeFromLibrary } from '../api'
import { useAuth } from '../context/AuthContext'

const EN = 'Build a palace and score points with your tiles. '.repeat(10).trim()
const FR = 'Construisez un palais et marquez des points avec vos tuiles. '.repeat(10).trim()

const base = {
  id: 7, bggId: '230802', name: 'Azul', nameOriginal: 'Azul', minPlayers: 2, maxPlayers: 4, playingTime: 45, complexity: 1.8,
  yearPublished: 2017, publisherOriginal: 'Plan B Games', editionFrPublisher: 'Next Move Games', editionFrYear: 2018,
  editionFrImageUrl: 'https://cf.geekdo-images.com/boite-fr.jpg', imageUrl: 'https://cf.geekdo-images.com/origine.jpg',
  description: EN, descriptionFr: null, descriptionFrPending: false,
  audienceFamilies: [], universes: [], actionVerbs: [], expansions: [], baseGames: [], siblingExpansions: [], categories: [], mechanics: [],
}

const renderPage = (game) => {
  getGame.mockResolvedValue({ ...base, ...game })
  getSimilarGames.mockResolvedValue({ results: [], hasMore: false })
  return render(
    <MemoryRouter initialEntries={['/games/7']}>
      <Routes><Route path="/games/:id" element={<GameDetailPage />} /></Routes>
    </MemoryRouter>,
  )
}

describe('GameDetailPage : description et éditions', () => {
  beforeEach(() => vi.clearAllMocks())

  it('affiche la traduction automatique en premier, avec un accès à l’original anglais', async () => {
    renderPage({ descriptionFr: FR })

    expect(await screen.findByText('Traduction automatique')).toBeInTheDocument()
    expect(screen.getByText(FR)).toHaveAttribute('lang', 'fr')
    expect(screen.queryByText(EN)).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Lire l’original (anglais)' }))

    expect(screen.getByText(EN)).toHaveAttribute('lang', 'en')
    expect(screen.queryByText('Traduction automatique')).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Lire la traduction française' }))
    expect(screen.getByText(FR)).toBeInTheDocument()
  })

  it('garde l’anglais et le dit quand la traduction se prépare', async () => {
    renderPage({ descriptionFrPending: true })

    expect(await screen.findByText(EN)).toHaveAttribute('lang', 'en')
    expect(screen.getByRole('status')).toHaveTextContent('traduction française sera ajoutée lors d’un prochain passage de nuit')
    expect(screen.queryByRole('button', { name: /original|traduction française/ })).not.toBeInTheDocument()
  })

  it('n’ajoute rien quand la description anglaise n’a pas de traduction à attendre', async () => {
    renderPage({})

    expect(await screen.findByText(EN)).toBeInTheDocument()
    expect(screen.queryByText('Traduction automatique')).not.toBeInTheDocument()
    expect(screen.queryByRole('status')).not.toBeInTheDocument()
  })

  it('montre l’édition d’origine, l’édition française et la boîte française', async () => {
    renderPage({})

    expect(await screen.findByText('Plan B Games · 2017')).toBeInTheDocument()
    expect(screen.getByText('Next Move Games · 2018')).toBeInTheDocument()
    expect(document.querySelector('img[src="https://cf.geekdo-images.com/boite-fr.jpg"]')).not.toBeNull()
  })
})

describe('GameDetailPage : éditions identiques et sondage des joueurs', () => {
  it('ne répète pas une édition française identique à l’origine', async () => {
    renderPage({ publisherOriginal: 'Unexpected', yearPublished: 2026, editionFrPublisher: 'Unexpected', editionFrYear: 2026 })
    expect(await screen.findByText(/Édition d'origine et française/)).toBeInTheDocument()
    expect(screen.queryByText(/^Édition française/)).not.toBeInTheDocument()
  })

  it('affiche « Idéal à » et « Conseillé à » sous le nombre de joueurs', async () => {
    renderPage({ minPlayers: 2, maxPlayers: 5, bestPlayers: [3], recommendedPlayers: [2, 3, 4] })
    expect(await screen.findByText('Idéal à 3 · Conseillé à 2 à 4')).toBeInTheDocument()
  })
})

describe('GameDetailPage : extensions et fiche technique', () => {
  beforeEach(() => vi.clearAllMocks())

  const ext = (id, name, extra) => ({ id, name, isExpansion: true, yearPublished: 2020, ratingBgg: 7, usersRated: 500, owned: false, inAssociation: false, withMember: false, ...extra })

  it('dit pour chaque extension si on l’a, si l’association l’a ou si un membre peut la prêter', async () => {
    renderPage({ expansions: [
      ext(11, 'Ext Perso', { owned: true }),
      ext(12, 'Ext Asso', { inAssociation: true }),
      ext(13, 'Ext Membre', { withMember: true }),
      ext(14, 'Ext Rien', {}),
    ] })

    expect(await screen.findByRole('heading', { name: /Extensions/ })).toBeInTheDocument()
    expect(screen.getByText('✓ Vous l’avez')).toBeInTheDocument()
    expect(screen.getByText('À l’association')).toBeInTheDocument()
    expect(screen.getByText('Chez un membre')).toBeInTheDocument()
    expect(screen.getByText('Ext Rien')).toBeInTheDocument()
  })

  it('liste toutes les extensions, même confidentielles, sans les replier', async () => {
    renderPage({ expansions: [
      ext(21, 'Ext Connue', {}),
      ext(22, 'Ext Confidentielle', { usersRated: 12 }),
      ext(23, 'Ext Confidentielle 2', { usersRated: 8 }),
    ] })

    expect(await screen.findByRole('heading', { name: /Extensions/ })).toHaveTextContent('(3)')
    expect(screen.getByText('Ext Confidentielle')).toBeInTheDocument()
    expect(screen.getByText('Ext Confidentielle 2')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /peu de votes/ })).not.toBeInTheDocument()
  })

  // F03-S01 : « Coopératif » visible, aucune clé ni libellé Engelstein, aucun verbe d'action
  it('affiche familles grand public et univers, mécaniques précises repliées, aucun verbe', async () => {
    renderPage({
      audienceFamilies: ['cooperatif', 'duo'],
      universes: [{ key: 'fantastique', label: 'Fantastique', emoji: '🧙' }],
      actionVerbs: ['ouvriers', 'moteur'],
      mechanics: ['Worker Placement', 'Dice Rolling', 'Hand Management'],
    })

    expect(await screen.findByRole('heading', { name: 'Fiche technique' })).toBeInTheDocument()
    expect(screen.getByText('Coopératif')).toBeInTheDocument()
    expect(screen.getByText('Duo')).toBeInTheDocument()
    expect(screen.getByText('Fantastique')).toBeInTheDocument()
    expect(screen.queryByText(/Coopération|placer ses ouvriers|construire un moteur/i)).not.toBeInTheDocument()
    const detail = screen.getByText('Mécaniques précises (BGG)').closest('details')
    expect(detail).not.toHaveAttribute('open')
    expect(detail).toHaveTextContent('Hand Management')
  })

  it('affiche les étiquettes solo et campagne de la fiche', async () => {
    renderPage({ audienceFamilies: [], universes: [], isSolo: true, isCampaign: true, mechanics: [] })

    expect(await screen.findByText('Jouable en solo')).toBeInTheDocument()
    expect(screen.getByText('Campagne')).toBeInTheDocument()
  })

  it('n’affiche aucune étiquette de format pour un jeu ni solo ni en campagne', async () => {
    renderPage({ audienceFamilies: ['duo'], universes: [], isSolo: false, isCampaign: false, mechanics: [] })

    await screen.findByText('Duo')
    expect(screen.queryByText(/Jouable en solo|Campagne/)).not.toBeInTheDocument()
  })

  it('n’affiche aucun libellé de période historique ni « inconnu » pour un jeu sans famille', async () => {
    renderPage({ audienceFamilies: [], universes: [], categories: ['Korean War'], mechanics: [] })

    await screen.findByRole('heading', { name: 'Azul' })
    expect(screen.queryByText(/Guerre de Corée|Korean|inconnu|à classer/i)).not.toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Fiche technique' })).not.toBeInTheDocument()
  })

  it('enregistre une partie depuis le bloc, et affiche l’erreur sans alerte du navigateur', async () => {
    createSession.mockRejectedValueOnce(new Error('Trop de parties.')).mockResolvedValueOnce({})
    renderPage({})

    await userEvent.click(await screen.findByRole('button', { name: 'Noter une partie' }))
    await userEvent.click(screen.getByRole('button', { name: '3' }))
    await userEvent.click(screen.getByRole('button', { name: /Aimé/ }))
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer la partie' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de parties.')
    expect(createSession).toHaveBeenCalledWith({ gameId: 7, playersCount: 3, rating: 5, note: null })

    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer la partie' }))

    expect((await screen.findAllByRole('status'))[0]).toHaveTextContent('Partie enregistrée')
  })
})

describe('GameDetailPage : note du jeu en déclarant une partie', () => {
  beforeEach(() => vi.clearAllMocks())

  // F31-S06
  it('propose la note d’un jeu non noté et l’envoie avec la partie', async () => {
    createSession.mockResolvedValue({})
    renderPage({ myRating: null })

    await userEvent.click(await screen.findByRole('button', { name: 'Noter une partie' }))
    const dialog = screen.getByRole('dialog')
    await userEvent.click(within(dialog).getByRole('radio', { name: '8 sur 10' }))
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enregistrer la partie' }))

    expect(createSession).toHaveBeenCalledWith({ gameId: 7, playersCount: 4, rating: null, gameRating: 8, note: null })
  })

  // F31-S06
  it('dit la note d’un jeu déjà noté, sans champ, et n’envoie pas gameRating', async () => {
    createSession.mockResolvedValue({})
    renderPage({ myRating: 7, myRatingSource: 'member' })

    await userEvent.click(await screen.findByRole('button', { name: 'Noter une partie' }))
    const dialog = screen.getByRole('dialog')
    expect(within(dialog).getByText(/Vous l’avez noté 7 sur 10/)).toBeInTheDocument()
    expect(within(dialog).queryByRole('radiogroup')).not.toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enregistrer la partie' }))

    expect(createSession.mock.calls[0][0]).not.toHaveProperty('gameRating')
  })

  // F31-S08
  it('n’envoie qu’une partie sur un double clic', async () => {
    createSession.mockImplementation(() => new Promise((r) => setTimeout(() => r({}), 50)))
    renderPage({ myRating: null })

    await userEvent.click(await screen.findByRole('button', { name: 'Noter une partie' }))
    await userEvent.dblClick(within(screen.getByRole('dialog')).getByRole('button', { name: 'Enregistrer la partie' }))

    await waitFor(() => expect(createSession).toHaveBeenCalledTimes(1))
  })
})

describe('GameDetailPage : « Je l’ai »', () => {
  beforeEach(() => vi.clearAllMocks())

  // F08-S11
  it('propose « Je ne l’ai plus » pour un jeu possédé, et rien quand la possession est inconnue', async () => {
    const { unmount } = renderPage({ owned: true })
    expect(await screen.findByRole('button', { name: 'Je ne l’ai plus' })).toHaveAttribute('aria-pressed', 'true')
    unmount()

    renderPage({})
    await screen.findByRole('heading', { name: 'Azul' })
    expect(screen.queryByRole('button', { name: /Je l’ai|Je ne l’ai plus/ })).not.toBeInTheDocument()
  })
})

describe('GameDetailPage : « Ma note » (F30)', () => {
  beforeEach(() => vi.clearAllMocks())

  // F30-S05
  it('F30-S05 : un anonyme ne voit aucun sélecteur de note', async () => {
    useAuth.mockReturnValue({ user: null })
    renderPage({})
    await screen.findByRole('heading', { name: 'Azul' })
    expect(screen.queryByRole('radiogroup')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Noter ce jeu|Ma note/ })).not.toBeInTheDocument()
  })

  // F30-S06
  it('F30-S06 : un membre voit sa note importée, jeu non possédé compris', async () => {
    useAuth.mockReturnValue({ user: { id: 1 } })
    renderPage({ owned: false, myRating: 7.5, myRatingSource: 'import' })
    const pave = await screen.findByRole('button', { name: 'Ma note : 7,5 sur 10. Modifier' })
    expect(screen.queryByRole('radiogroup')).not.toBeInTheDocument()
    await userEvent.click(pave)
    expect(screen.getByText('Ma note : 7,5 sur 10')).toBeInTheDocument()
    expect(screen.getByRole('radiogroup', { name: 'Ma note sur 10' })).toBeInTheDocument()
  })
})

describe('GameDetailPage : résumé en 30 secondes', () => {
  beforeEach(() => vi.clearAllMocks())

  // F14-S09 (rendu du bloc ; la lecture à 390 px reste à vérifier dans un navigateur)
  it('affiche le résumé sous le titre, en texte seul', async () => {
    renderPage({ summary: { text: 'Familial. 2 à 4 joueurs. Ça plaira si vous avez aimé Carcassonne.', similarTo: { id: 3, name: 'Carcassonne' } } })

    const resume = await screen.findByText(/Ça plaira si vous avez aimé Carcassonne/)
    expect(resume.tagName).toBe('P')
    expect(screen.queryByRole('link', { name: /Carcassonne/ })).not.toBeInTheDocument()
  })

  it('ne rend aucun bloc sans résumé', async () => {
    renderPage({ summary: null })

    await screen.findByRole('heading', { level: 1, name: 'Azul' })
    expect(screen.queryByText(/joueurs\./)).not.toBeInTheDocument()
  })
})

describe('GameDetailPage : bon à savoir', () => {
  beforeEach(() => { vi.clearAllMocks(); useAuth.mockReturnValue({ user: { id: 1, isAnimator: false, isAdmin: false } }) })

  // F15-S05 : le HTML reste du texte
  it('affiche le mot échappé, avec sa mention', async () => {
    renderPage({ associationNote: '<b>Top</b> à six' })

    expect(await screen.findByText('<b>Top</b> à six')).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Bon à savoir' })).toBeInTheDocument()
    expect(document.querySelector('section[aria-label] b')).toBeNull()
  })

  // F15-S06 : sans mot, ni bloc ni mention pour un membre
  it('ne rend ni bloc ni mention sans mot', async () => {
    renderPage({ associationNote: null })

    await screen.findByRole('heading', { level: 1, name: 'Azul' })
    expect(screen.queryByText(/bon à savoir/i)).not.toBeInTheDocument()
  })

  // F15-S08 : formulaire absent pour un membre, même avec un mot
  it('ne propose aucun formulaire à un membre ordinaire', async () => {
    renderPage({ associationNote: 'Un mot' })

    await screen.findByText('Un mot')
    expect(screen.queryByRole('button', { name: /bon à savoir/i })).not.toBeInTheDocument()
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument()
  })

  // F15-S08 + S01 + S06 : animateur, enregistre puis supprime
  it('laisse un animateur enregistrer puis supprimer le mot', async () => {
    useAuth.mockReturnValue({ user: { id: 2, isAnimator: true, isAdmin: false } })
    putAssociationNote.mockResolvedValueOnce({ associationNote: 'Notre coup de cœur' }).mockResolvedValueOnce({ associationNote: null })
    renderPage({ associationNote: null })

    await userEvent.click(await screen.findByRole('button', { name: 'Bon à savoir' }))
    const dialog = screen.getByRole('dialog', { name: 'Bon à savoir' })
    await userEvent.type(within(dialog).getByRole('textbox', { name: /Bon à savoir/ }), 'Notre coup de cœur')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enregistrer' }))

    expect(putAssociationNote).toHaveBeenLastCalledWith(7, 'Notre coup de cœur')
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument())
    expect(screen.getByText('Notre coup de cœur')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Bon à savoir' }))
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Supprimer' }))

    expect(putAssociationNote).toHaveBeenLastCalledWith(7, null)
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument())
    expect(screen.queryByText('Notre coup de cœur')).not.toBeInTheDocument()
  })

  it('présente les actions en boutons icônes, chacune en fenêtre fermée par Échap', async () => {
    useAuth.mockReturnValue({ user: { id: 2, isAnimator: true, isAdmin: false } })
    renderPage({ associationNote: null })

    const toolbar = await screen.findByRole('toolbar', { name: 'Actions sur ce jeu' })
    const conseiller = within(toolbar).getByRole('button', { name: 'Conseiller ce jeu' })
    await userEvent.hover(conseiller)
    expect(screen.getByRole('tooltip')).toHaveTextContent('visible de tous les membres')

    await userEvent.click(conseiller)
    expect(screen.getByRole('dialog', { name: 'Conseiller ce jeu' })).toHaveAttribute('aria-modal', 'true')
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(conseiller).toHaveFocus()
  })

  it('n’affiche les actions d’animation ni au membre ni sans le jeu', async () => {
    renderPage({ owned: false })

    const toolbar = await screen.findByRole('toolbar', { name: 'Actions sur ce jeu' })
    expect(within(toolbar).getByRole('button', { name: 'Noter une partie' })).toBeInTheDocument()
    expect(within(toolbar).queryByRole('button', { name: 'Conseiller ce jeu' })).not.toBeInTheDocument()
    expect(within(toolbar).queryByRole('button', { name: 'Je veux bien expliquer' })).not.toBeInTheDocument()
  })

  it('affiche le conseil de l’asso, le même pour tous, après le nom et ses notes, les éditions et le résumé', async () => {
    renderPage({
      publisherOriginal: 'Plan B', yearPublished: 2017, editionFrPublisher: 'Next Move', editionFrYear: 2018,
      summary: { text: 'Un jeu de tuiles.' }, ratingBgg: 7.8,
      associationRecommendation: { id: 3, authorName: 'Camille', note: 'Parfait pour débuter', canRemove: false },
    })

    const conseil = await screen.findByRole('complementary', { name: 'Conseil de l’asso' })
    expect(conseil).toHaveTextContent('Parfait pour débuter')
    expect(conseil).not.toHaveTextContent('Camille')
    const texte = document.body.textContent
    const ordre = ['Azul', 'note BGG', 'Plan B · 2017', 'Next Move · 2018', 'Un jeu de tuiles.', 'Envie de Jouer vous conseille'].map(t => texte.indexOf(t))
    expect(ordre.every(i => i >= 0)).toBe(true)
    expect([...ordre].sort((x, y) => x - y)).toEqual(ordre)
  })

  it('n’offre pas le formulaire sur une extension', async () => {
    useAuth.mockReturnValue({ user: { id: 2, isAnimator: true, isAdmin: false } })
    renderPage({ isExpansion: true, associationNote: null })

    await screen.findByRole('heading', { level: 1, name: 'Azul' })
    expect(screen.queryByRole('button', { name: /bon à savoir/i })).not.toBeInTheDocument()
  })
})

describe('GameDetailPage : vidéo de règle (F17)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useAuth.mockReturnValue({ user: { id: 1 } })
  })

  // F17-S01
  it('propose la vidéo quand le jeu en a une, sans cadre avant le clic', async () => {
    const { container } = renderPage({ ruleVideo: { youtubeId: 'yt7', title: 'Ludochrono - Azul' } })

    expect(await screen.findByRole('button', { name: /Voir la règle en vidéo/ })).toBeInTheDocument()
    expect(container.querySelector('iframe')).toBeNull()
  })

  // F17-S04
  it('n’affiche aucun bouton sans vidéo', async () => {
    renderPage({ ruleVideo: null })

    await screen.findByRole('heading', { name: 'Azul' })
    expect(screen.queryByRole('button', { name: /règle en vidéo/ })).not.toBeInTheDocument()
  })
})

describe('GameDetailPage : qui peut m’expliquer (F18)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useAuth.mockReturnValue({ user: { id: 1 } })
    addToLibrary.mockResolvedValue({})
    removeFromLibrary.mockResolvedValue(null)
  })

  // F18-S01
  it('montre les volontaires aux autres membres, sans case pour un jeu non possédé', async () => {
    renderPage({ owned: false, explainers: { names: ['Alice'], others: 0 }, explain: null })

    expect(await screen.findByText('Alice')).toBeInTheDocument()
    expect(screen.queryByRole('checkbox', { name: /expliquer ce jeu/ })).not.toBeInTheDocument()
  })

  // F18-S04 : « Je ne l'ai plus » fait disparaître la case ; « Je l'ai » la fait apparaître, décochée
  it('suit la possession : la case disparaît avec « Je ne l’ai plus »', async () => {
    renderPage({ owned: true, explainers: { names: [], others: 0 }, explain: { volunteer: true, displayName: 'Alice' } })

    await userEvent.click(await screen.findByRole('button', { name: 'Je veux bien expliquer' }))
    expect(await screen.findByRole('checkbox', { name: /expliquer ce jeu/ })).toBeChecked()
    await userEvent.keyboard('{Escape}')

    await userEvent.click(screen.getByRole('button', { name: 'Je ne l’ai plus' }))
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Je veux bien expliquer' })).not.toBeInTheDocument())
    expect(screen.queryByRole('checkbox', { name: /expliquer ce jeu/ })).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Je l’ai' }))
    await userEvent.click(await screen.findByRole('button', { name: 'Je veux bien expliquer' }))
    expect(await screen.findByRole('checkbox', { name: /expliquer ce jeu/ })).not.toBeChecked()
  })
})

describe('GameDetailPage : passer d’un jeu à un autre', () => {
  beforeEach(() => { useAuth.mockReturnValue({ user: { isAdmin: false } }) })

  it('affiche « Chargement du jeu… » au lieu de l’ancien jeu, et repart d’un état vierge', async () => {
    window.scrollTo = vi.fn()
    getGame.mockImplementation(id => String(id) === '7' ? Promise.resolve({ ...base }) : new Promise(() => {}))
    getSimilarGames.mockResolvedValue([{ ...base, id: 8, name: 'Calico', similarity: 70 }])
    render(
      <MemoryRouter initialEntries={['/games/7']}>
        <Routes><Route path="/games/:id" element={<GameDetailPage />} /></Routes>
      </MemoryRouter>,
    )
    await userEvent.click(await screen.findByRole('link', { name: /Calico/ }))

    expect(screen.getByRole('status')).toHaveTextContent('Chargement du jeu…')
    expect(screen.queryByRole('heading', { level: 1, name: 'Azul' })).not.toBeInTheDocument()
    expect(window.scrollTo).toHaveBeenCalledWith(0, 0)
  })
})
