import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { TourOverlay } from './TourOverlay.jsx'
import { TourPrompt } from './TourPrompt.jsx'
import { TourProvider } from './TourProvider.jsx'

function monter(chemin) {
  return render(
    <MemoryRouter initialEntries={[chemin]}>
      <TourProvider>
        <TourPrompt />
        <TourOverlay />
      </TourProvider>
    </MemoryRouter>,
  )
}

describe('visites guidées', () => {
  beforeEach(() => {
    window.localStorage.clear()
    vi.useFakeTimers({ shouldAdvanceTime: true })
  })
  afterEach(() => vi.useRealTimers())

  it('propose la visite de la page, puis la lance', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime })
    monter('/parties')
    expect(screen.queryByText('Nouveau ici ?')).not.toBeInTheDocument()
    await act(async () => { vi.advanceTimersByTime(2000) })
    expect(screen.getByRole('heading', { name: /Nouveau ici/ })).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Lancer la visite' }))
    expect(screen.getByRole('dialog')).toHaveTextContent('Mes parties · étape 1 sur')
    await user.click(screen.getByRole('button', { name: 'Suivant' }))
    expect(screen.getByRole('dialog')).toHaveTextContent('étape 2 sur')
    await user.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(JSON.parse(window.localStorage.getItem('aqoj_visites_vues'))).toContain('parties')
  })

  it('« Non merci » n’en propose plus aucune', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime })
    monter('/parties')
    await act(async () => { vi.advanceTimersByTime(2000) })
    await user.click(screen.getByRole('button', { name: 'Non merci' }))
    expect(screen.queryByRole('button', { name: 'Lancer la visite' })).not.toBeInTheDocument()
    expect(JSON.parse(window.localStorage.getItem('aqoj_visites_vues'))).toContain('compte')
  })

  it('« Plus tard » masque la proposition sans la marquer vue', async () => {
    const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime })
    monter('/parties')
    await act(async () => { vi.advanceTimersByTime(2000) })
    await user.click(screen.getByRole('button', { name: 'Plus tard' }))
    expect(screen.queryByRole('button', { name: 'Lancer la visite' })).not.toBeInTheDocument()
    expect(window.localStorage.getItem('aqoj_visites_vues')).toBeNull()
  })

  it('ne propose rien sur une page sans visite', async () => {
    monter('/connexion')
    await act(async () => { vi.advanceTimersByTime(2000) })
    expect(screen.queryByRole('heading', { name: /Nouveau ici/ })).not.toBeInTheDocument()
  })
})
