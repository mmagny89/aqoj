import { act, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import ScannerPage from './ScannerPage'
import { lookupBarcode, proposeBarcode, searchGames } from '../api'
import { loadBarcodeReader } from '../utils/barcodeReader'

vi.mock('../api', () => ({ lookupBarcode: vi.fn(), proposeBarcode: vi.fn(), searchGames: vi.fn() }))
vi.mock('../utils/barcodeReader', () => ({ loadBarcodeReader: vi.fn() }))

const CODE = '3760267990656'
const fail = (status, message, data) => Object.assign(new Error(message), { status, data })

function Fiche() {
  const { pathname, state } = useLocation()
  return <p>Fiche {pathname} {state?.notice}</p>
}

const show = () => render(
  <MemoryRouter initialEntries={['/scanner']}>
    <Routes>
      <Route path="/scanner" element={<ScannerPage />} />
      <Route path="/games/:id" element={<Fiche />} />
    </Routes>
  </MemoryRouter>,
)

const camera = (getUserMedia) => Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia } })
const stream = () => {
  const stop = vi.fn()
  return { stop, getTracks: () => [{ stop }] }
}
const activate = async () => {
  const button = screen.getByRole('button', { name: 'Activer la caméra' })
  await waitFor(() => expect(button).toBeEnabled())
  await userEvent.click(button)
}
const type = async (code) => {
  await userEvent.type(screen.getByRole('textbox', { name: /Saisir les chiffres/ }), code)
  await userEvent.click(screen.getByRole('button', { name: 'Chercher ce code' }))
}
const chooseGame = async () => {
  await userEvent.type(screen.getByRole('searchbox', { name: 'Quel est ce jeu ?' }), 'azul')
  await userEvent.click(await screen.findByRole('button', { name: /Azul/ }))
}

let detect

beforeEach(() => {
  vi.resetAllMocks()
  detect = vi.fn().mockResolvedValue([])
  loadBarcodeReader.mockResolvedValue({ detect })
  searchGames.mockResolvedValue([{ id: 7, name: 'Azul', yearPublished: 2017 }])
  vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue()
})

afterEach(() => {
  delete navigator.mediaDevices
  vi.restoreAllMocks()
})

describe('ScannerPage', () => {
  it('F26-S01 : un code connu lu par la caméra ouvre la fiche et coupe la caméra', async () => {
    const media = stream()
    camera(vi.fn().mockResolvedValue(media))
    detect.mockResolvedValueOnce([]).mockResolvedValue([{ rawValue: CODE }])
    lookupBarcode.mockResolvedValue({ game: { id: 7 } })
    show()

    await activate()

    expect(await screen.findByText('Fiche /games/7')).toBeInTheDocument()
    expect(lookupBarcode).toHaveBeenCalledWith(CODE)
    expect(media.stop).toHaveBeenCalled()
    expect(navigator.mediaDevices.getUserMedia).toHaveBeenCalledWith(expect.objectContaining({ audio: false, video: expect.objectContaining({ facingMode: { ideal: 'environment' } }) }))
  })

  it('un code partagé par deux boîtes propose les deux fiches au lieu d\u2019ouvrir la première', async () => {
    const behind = { id: 7, name: 'Behind', yearPublished: 2024 }
    const purple = { id: 8, name: 'Behind: Purple', yearPublished: 2025 }
    lookupBarcode.mockResolvedValue({ game: behind, games: [behind, purple] })
    show()

    await type(CODE)

    expect(await screen.findByRole('link', { name: /Behind: Purple/ })).toHaveAttribute('href', '/games/8')
    expect(screen.getByRole('link', { name: /^Behind \(2024\)/ })).toHaveAttribute('href', '/games/7')
    expect(screen.queryByText(/^Fiche /)).not.toBeInTheDocument()
  })

  it('F26-S01 : un code connu saisi ouvre la fiche, sans caméra', async () => {
    lookupBarcode.mockResolvedValue({ game: { id: 7 } })
    show()

    await type(CODE)

    expect(await screen.findByText('Fiche /games/7')).toBeInTheDocument()
  })

  it('F26-S02 : un code inconnu permet de choisir un jeu et le propose', async () => {
    lookupBarcode.mockRejectedValue(fail(404, 'Boîte inconnue.', { barcode: CODE }))
    proposeBarcode.mockResolvedValue(null)
    show()

    await type(CODE)
    expect(await screen.findByRole('heading', { name: 'Boîte inconnue' })).toHaveFocus()
    expect(screen.getByText(`Boîte inconnue : code ${CODE}.`)).toHaveAttribute('role', 'status')
    await chooseGame()

    expect(await screen.findByText('Fiche /games/7')).toBeInTheDocument()
    expect(proposeBarcode).toHaveBeenCalledWith(CODE, 7)
  })

  it('F26-S09 : au-delà du quota, la fiche s’ouvre avec le message', async () => {
    lookupBarcode.mockRejectedValue(fail(404, 'Boîte inconnue.', { barcode: CODE }))
    proposeBarcode.mockRejectedValue(fail(429, 'Quota atteint.'))
    show()

    await type(CODE)
    await screen.findByRole('heading', { name: 'Boîte inconnue' })
    await chooseGame()

    expect(await screen.findByText('Fiche /games/7 Quota atteint.')).toBeInTheDocument()
  })

  it('F26-S07 : un code validé entre-temps propose la fiche du jeu validé', async () => {
    lookupBarcode.mockRejectedValue(fail(404, 'Boîte inconnue.', { barcode: CODE }))
    proposeBarcode.mockRejectedValue(fail(409, 'Ce code vient d’être validé.', { game: { id: 3, name: 'Carcassonne' } }))
    show()

    await type(CODE)
    await screen.findByRole('heading', { name: 'Boîte inconnue' })
    await chooseGame()

    expect(await screen.findByRole('link', { name: 'Carcassonne' })).toHaveAttribute('href', '/games/3')
    expect(screen.queryByRole('heading', { name: 'Boîte inconnue' })).not.toBeInTheDocument()
  })

  it('F26-S04 : des lettres ou une clé fausse donnent un message', async () => {
    lookupBarcode.mockRejectedValue(fail(422, 'Ce code-barres n’est pas valide.'))
    show()

    await type('abc')
    expect(screen.getByRole('alert')).toHaveTextContent('uniquement des chiffres')
    expect(lookupBarcode).not.toHaveBeenCalled()

    await userEvent.clear(screen.getByRole('textbox', { name: /Saisir les chiffres/ }))
    await type('3760267990657')
    expect(await screen.findByText('Ce code-barres n’est pas valide.')).toHaveAttribute('role', 'alert')
  })

  it.each([
    ['refusée', 'NotAllowedError', 'est refusé'],
    ['absente', 'NotFoundError', 'Aucune caméra'],
  ])('F26-S05 : caméra %s, message et saisie utilisable', async (_, name, message) => {
    camera(vi.fn().mockRejectedValue(Object.assign(new Error(), { name })))
    lookupBarcode.mockResolvedValue({ game: { id: 7 } })
    show()

    await activate()
    expect(await screen.findByRole('alert')).toHaveTextContent(message)
    await type(CODE)

    expect(await screen.findByText('Fiche /games/7')).toBeInTheDocument()
  })

  it('F26-S05 : bibliothèque non chargée, message et saisie utilisable', async () => {
    loadBarcodeReader.mockRejectedValue(new Error('réseau'))
    show()

    expect(await screen.findByRole('alert')).toHaveTextContent('n’a pas pu être chargée')
    expect(screen.getByRole('textbox', { name: /Saisir les chiffres/ })).toBeEnabled()
    expect(screen.queryByRole('button', { name: 'Activer la caméra' })).not.toBeInTheDocument()
  })

  it.each([
    ['en quittant la page', (view) => view.unmount()],
    ['quand l’onglet est masqué', () => {
      vi.spyOn(document, 'hidden', 'get').mockReturnValue(true)
      act(() => { document.dispatchEvent(new Event('visibilitychange')) })
    }],
  ])('F26-S11 : la caméra est coupée %s', async (_, leave) => {
    const media = stream()
    camera(vi.fn().mockResolvedValue(media))
    const view = show()
    await activate()
    await screen.findByRole('button', { name: 'Couper la caméra' })

    leave(view)

    expect(media.stop).toHaveBeenCalled()
  })

  it('F26-S11 : une autorisation accordée après le départ ne laisse pas la caméra allumée', async () => {
    const media = stream()
    let grant
    camera(vi.fn(() => new Promise(resolve => { grant = resolve })))
    const view = show()
    await activate()

    view.unmount()
    await act(async () => grant(media))

    expect(media.stop).toHaveBeenCalled()
  })
})
