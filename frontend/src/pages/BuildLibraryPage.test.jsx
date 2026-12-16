import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import BuildLibraryPage from './BuildLibraryPage'
import { addToLibrary, getLibrarySuggestions, getReferenceGames, lookupBarcode, proposeBarcode, removeFromLibrary, searchGames } from '../api'
import { loadBarcodeReader } from '../utils/barcodeReader'

vi.mock('../api', () => ({
  getLibrarySuggestions: vi.fn(),
  searchGames: vi.fn(),
  addToLibrary: vi.fn(),
  removeFromLibrary: vi.fn(),
  getReferenceGames: vi.fn(),
  setGameFeedback: vi.fn(),
  clearGameFeedback: vi.fn(),
  lookupBarcode: vi.fn(),
  proposeBarcode: vi.fn(),
}))
vi.mock('../utils/barcodeReader', () => ({ loadBarcodeReader: vi.fn() }))

const jeu = (id, extra = {}) => ({ id, name: `Jeu ${id}`, minPlayers: 2, maxPlayers: 4, owned: false, owners: null, inAssociation: false, ...extra })
const grille = (n, extra = {}) => ({ items: Array.from({ length: n }, (_, i) => jeu(i + 1)), page: 1, hasMore: false, ownedCount: 0, ...extra })

const ouvrir = () => render(<MemoryRouter><BuildLibraryPage /></MemoryRouter>)
const compteur = () => screen.getByText(/dans ma ludothèque$/)

describe('BuildLibraryPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    addToLibrary.mockResolvedValue({ owned: true })
    removeFromLibrary.mockResolvedValue(null)
    getLibrarySuggestions.mockResolvedValue(grille(6))
    getReferenceGames.mockResolvedValue([])
  })

  // F09-S10 : cinq jeux cochés de suite, sans rechargement, compteur à jour, cartes toujours là
  it('coche cinq jeux de suite sans recharger la grille et met le compteur à jour', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')

    for (let i = 0; i < 5; i += 1) {
      await userEvent.click(screen.getAllByRole('button', { name: 'Je l’ai' })[0])
    }

    expect(await screen.findByText('5 jeux dans ma ludothèque')).toBeInTheDocument()
    expect(addToLibrary).toHaveBeenCalledTimes(5)
    expect(getLibrarySuggestions).toHaveBeenCalledTimes(1)
    expect(screen.getAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(5)
    expect(screen.getByText('Jeu 1')).toBeInTheDocument()
  })

  // F09-S09 : cocher, décocher, recocher le même jeu : le compteur reste exact
  it('garde un compteur exact quand le même jeu est coché, décoché puis recoché', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')
    const carte = () => screen.getAllByRole('listitem')[0]

    await userEvent.click(within(carte()).getByRole('button', { name: 'Je l’ai' }))
    expect(await screen.findByText('1 jeu dans ma ludothèque')).toBeInTheDocument()
    await userEvent.click(within(carte()).getByRole('button', { name: 'Je ne l’ai plus' }))
    expect(await screen.findByText('0 jeu dans ma ludothèque')).toBeInTheDocument()
    await userEvent.click(within(carte()).getByRole('button', { name: 'Je l’ai' }))

    expect(await screen.findByText('1 jeu dans ma ludothèque')).toBeInTheDocument()
  })

  // F09-S12 : échec de l'API, la carte revient à l'état précédent avec un message, le compteur ne bouge pas
  it('remet la carte dans son état et explique l’échec quand l’API refuse', async () => {
    addToLibrary.mockRejectedValue(new Error('Trop de modifications de votre ludothèque en peu de temps.'))
    ouvrir()
    await screen.findByText('Jeu 1')

    await userEvent.click(screen.getAllByRole('button', { name: 'Je l’ai' })[0])

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de modifications')
    expect(screen.getAllByRole('button', { name: 'Je l’ai' })).toHaveLength(6)
    expect(compteur()).toHaveTextContent('0 jeu dans ma ludothèque')
  })

  // F09-S11 : recherche, trois ajouts, la saisie et la liste restent
  it('permet d’ajouter trois résultats de recherche sans perdre la saisie', async () => {
    searchGames.mockResolvedValue([jeu(11), jeu(12), jeu(13, { isExpansion: true })])
    ouvrir()
    await screen.findByText('Jeu 1')

    const champ = screen.getByRole('searchbox', { name: /Nom du jeu/ })
    await userEvent.type(champ, 'azul')
    const resultats = await screen.findByRole('list', { name: 'Résultats de la recherche' })
    expect(searchGames).toHaveBeenCalledWith({ q: 'azul' })

    for (let i = 0; i < 3; i += 1) {
      await userEvent.click(within(resultats).getAllByRole('button', { name: 'Je l’ai' })[0])
    }

    expect(await screen.findByText('3 jeux dans ma ludothèque')).toBeInTheDocument()
    expect(champ).toHaveValue('azul')
    expect(screen.getByRole('list', { name: 'Résultats de la recherche' })).toBeInTheDocument()
    expect(within(resultats).getAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(3)
  })

  // F09-S01 : la page suivante s'ajoute à la grille ; F09-S08 : plus de bouton quand hasMore est faux
  it('ajoute la page suivante sans retirer les cartes déjà cochées', async () => {
    getLibrarySuggestions
      .mockResolvedValueOnce(grille(2, { hasMore: true }))
      .mockResolvedValueOnce({ items: [jeu(3), jeu(4)], page: 2, hasMore: false, ownedCount: 0 })
    ouvrir()
    await screen.findByText('Jeu 1')
    await userEvent.click(screen.getAllByRole('button', { name: 'Je l’ai' })[0])

    await userEvent.click(screen.getByRole('button', { name: 'Voir plus de jeux' }))

    expect(await screen.findByText('Jeu 4')).toBeInTheDocument()
    expect(getLibrarySuggestions).toHaveBeenLastCalledWith(2)
    expect(screen.getAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(1)
    expect(screen.queryByRole('button', { name: 'Voir plus de jeux' })).not.toBeInTheDocument()
  })

  // F09-S03 : tout est déjà possédé
  it('affiche un message quand il n’y a plus rien à cocher', async () => {
    getLibrarySuggestions.mockResolvedValue({ items: [], page: 1, hasMore: false, ownedCount: 40 })
    ouvrir()

    expect(await screen.findByText(/Tous les jeux que nous connaissons sont déjà dans votre ludothèque/)).toBeInTheDocument()
    expect(compteur()).toHaveTextContent('40 jeux dans ma ludothèque')
  })

  it('accueille un membre sans aucun jeu par un texte, pas une page vide', async () => {
    ouvrir()

    expect(await screen.findByRole('heading', { name: 'Bienvenue dans votre ludothèque' })).toBeInTheDocument()
  })
})

describe('BuildLibraryPage : scanner mes boîtes', () => {
  const CODE = '3760267990656'
  const fail = (status, message, data) => Object.assign(new Error(message), { status, data })
  const boites = () => screen.getByRole('list', { name: 'Boîtes scannées' })
  const saisir = async (code) => {
    await userEvent.type(screen.getByRole('textbox', { name: /Saisir les chiffres/ }), code)
    await userEvent.click(screen.getByRole('button', { name: 'Chercher ce code' }))
  }
  const scanner = async () => {
    ouvrir()
    await screen.findByText('Jeu 1')
    await userEvent.click(screen.getByRole('button', { name: 'Scanner mes boîtes' }))
  }

  beforeEach(() => {
    vi.resetAllMocks()
    addToLibrary.mockResolvedValue({ owned: true })
    getLibrarySuggestions.mockResolvedValue(grille(2))
    getReferenceGames.mockResolvedValue([])
    loadBarcodeReader.mockResolvedValue({ detect: vi.fn().mockResolvedValue([]) })
    lookupBarcode.mockImplementation(async (code) => ({ barcode: code, game: jeu(Number(code.slice(-1)) + 100) }))
  })

  afterEach(() => {
    delete navigator.mediaDevices
    vi.restoreAllMocks()
  })

  it('F28-S01 : rien n’est ajouté sans « Je l’ai » ; l’ajout met le compteur à jour', async () => {
    await scanner()
    await saisir('1111')

    expect(await screen.findByText('Jeu 101 : touchez « Je l’ai » pour l’ajouter.')).toHaveAttribute('role', 'status')
    expect(addToLibrary).not.toHaveBeenCalled()
    await userEvent.click(within(boites()).getByRole('button', { name: 'Je l’ai' }))

    expect(addToLibrary).toHaveBeenCalledWith(101)
    expect(await screen.findAllByText('1 jeu dans ma ludothèque')).toHaveLength(2)
    expect(screen.getByText('Jeu 101 : ajouté à votre ludothèque.')).toHaveAttribute('role', 'status')
    expect(screen.getByRole('textbox', { name: /Saisir les chiffres/ })).toHaveValue('')
  })

  it('F28-S01 : un jeu de la grille ajouté par le scan est coché dans la grille aussi', async () => {
    lookupBarcode.mockResolvedValue({ barcode: CODE, game: jeu(1) })
    await scanner()
    await saisir(CODE)
    await userEvent.click(await within(boites()).findByRole('button', { name: 'Je l’ai' }))

    expect(await screen.findAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(2)
  })

  it('F28-S02 et S03 : un jeu possédé est signalé, et le même code n’a qu’une entrée', async () => {
    lookupBarcode.mockResolvedValue({ barcode: CODE, game: jeu(9, { owned: true }) })
    await scanner()
    await saisir(CODE)
    await saisir(CODE)

    expect(await screen.findByText('Jeu 9 : déjà dans votre ludothèque.')).toBeInTheDocument()
    expect(within(boites()).getAllByRole('listitem')).toHaveLength(1)
    expect(within(boites()).getByRole('button', { name: 'Je ne l’ai plus' })).toBeInTheDocument()
    expect(lookupBarcode).toHaveBeenCalledTimes(1)
  })

  it('F28-S04 : un ajout refusé rend la carte à son état, avec un message', async () => {
    addToLibrary.mockRejectedValue(new Error('Trop de modifications de votre ludothèque en peu de temps.'))
    await scanner()
    await saisir('1111')
    await userEvent.click(await within(boites()).findByRole('button', { name: 'Je l’ai' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de modifications')
    expect(within(boites()).getByRole('button', { name: 'Je l’ai' })).toBeInTheDocument()
  })

  it.each([
    ['proposition acceptée', null, 7, ''],
    ['quota atteint', fail(429, 'Quota atteint.'), 7, 'Quota atteint.'],
    ['code validé entre-temps', fail(409, 'validé', { game: jeu(3) }), 3, 'Ce code vient d’être validé pour Jeu 3.'],
  ])('F28-S05 : boîte inconnue, %s, puis « Je l’ai » sans quitter la page', async (_, refus, id, notice) => {
    lookupBarcode.mockRejectedValue(fail(404, 'Boîte inconnue.', { barcode: CODE }))
    if (refus) proposeBarcode.mockRejectedValue(refus)
    else proposeBarcode.mockResolvedValue(null)
    searchGames.mockResolvedValue([jeu(7, { name: 'Azul' })])
    await scanner()
    await saisir(CODE)

    await userEvent.type(await screen.findByRole('searchbox', { name: `Quel est ce jeu ? (code ${CODE})` }), 'azul')
    await userEvent.click(await screen.findByRole('button', { name: /Azul/ }))
    await userEvent.click(await within(boites()).findByRole('button', { name: 'Je l’ai' }))

    expect(proposeBarcode).toHaveBeenCalledWith(CODE, 7)
    expect(addToLibrary).toHaveBeenCalledWith(id)
    if (notice) expect(within(boites()).getByText(notice)).toBeInTheDocument()
  })

  it('F28-S03 et S06 : la caméra reste active, lit une fois la boîte laissée devant, et se coupe à la fermeture', async () => {
    const stop = vi.fn()
    Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn().mockResolvedValue({ getTracks: () => [{ stop }] }) } })
    vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue()
    const detect = vi.fn().mockResolvedValue([{ rawValue: '1111' }])
    loadBarcodeReader.mockResolvedValue({ detect })
    await scanner()
    const activer = screen.getByRole('button', { name: 'Activer la caméra' })
    await waitFor(() => expect(activer).toBeEnabled())
    await userEvent.click(activer)

    await screen.findByText('Jeu 101')
    await waitFor(() => expect(detect.mock.calls.length).toBeGreaterThan(2))
    expect(lookupBarcode).toHaveBeenCalledTimes(1)
    detect.mockResolvedValue([{ rawValue: '2222' }])
    expect(await screen.findByText('Jeu 102')).toBeInTheDocument()
    expect(within(boites()).getAllByRole('listitem')).toHaveLength(2)
    expect(stop).not.toHaveBeenCalled()

    await userEvent.click(screen.getByRole('button', { name: 'Fermer le scanner' }))

    expect(stop).toHaveBeenCalled()
    expect(screen.getByText('Jeu 102')).toBeInTheDocument()
  })
})
