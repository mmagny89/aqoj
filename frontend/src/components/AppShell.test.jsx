import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import AppShell from './AppShell'

let currentUser = null
const logout = vi.fn()
vi.mock('../api', () => ({ searchGames: vi.fn().mockResolvedValue([]) }))
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: currentUser, logout }) }))

function Where() {
  const location = useLocation()
  return <p>route : {location.pathname}{location.search}</p>
}

const renderShell = () => render(
  <MemoryRouter initialEntries={['/']}>
    <AppShell><Routes><Route path="*" element={<Where />} /></Routes></AppShell>
  </MemoryRouter>,
)

describe('AppShell', () => {
  beforeEach(() => {
    currentUser = { email: 'membre@example.test' }
    logout.mockClear()
  })

  it('propose la navigation principale au bureau et sur téléphone', () => {
    renderShell()

    const navigations = screen.getAllByRole('navigation', { name: 'Navigation principale' })
    expect(navigations).toHaveLength(2)
    expect(within(navigations[0]).getByRole('link', { name: 'À quoi on joue\u00a0?' })).toHaveAttribute('href', '/recommander')
    expect(within(navigations[1]).getByRole('link', { name: 'Compte' })).toHaveAttribute('href', '/compte')
  })

  it('replie le rail en icônes seules, garde les noms accessibles et s’en souvient', async () => {
    const { unmount } = renderShell()
    const rail = screen.getAllByRole('navigation', { name: 'Navigation principale' })[0]
    expect(within(rail).getByText('Accueil')).not.toHaveClass('sr-only')

    await userEvent.click(screen.getByRole('button', { name: 'Réduire le menu' }))

    expect(within(rail).getByRole('link', { name: 'Accueil' })).toHaveAttribute('title', 'Accueil')
    expect(within(rail).getByText('Accueil')).toHaveClass('sr-only')
    expect(screen.getByRole('button', { name: 'Déployer le menu' })).toHaveAttribute('aria-expanded', 'false')
    expect(localStorage.getItem('aqoj_rail_replie')).toBe('1')

    unmount()
    renderShell()
    expect(screen.getByRole('button', { name: 'Déployer le menu' })).toBeInTheDocument()
  })

  it('n’offre aux visiteurs ni menu, ni recherche, ni aide : seulement la connexion', () => {
    currentUser = null
    renderShell()

    expect(screen.queryByRole('navigation', { name: 'Navigation principale' })).not.toBeInTheDocument()
    expect(screen.queryByRole('searchbox')).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Aide' })).not.toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Connexion' })).toHaveAttribute('href', '/connexion')
  })

  it('n’affiche l’administration qu’aux administrateurs', () => {
    renderShell()
    expect(screen.queryByRole('link', { name: 'Administration' })).not.toBeInTheDocument()
  })

  it('montre l’administration et le statut Admin, et se déconnecte', async () => {
    currentUser = { email: 'asso@example.test', isAdmin: true }
    renderShell()

    expect(screen.getByRole('link', { name: 'Administration' })).toHaveAttribute('href', '/admin')
    expect(screen.getByText('Admin')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Se déconnecter/ }))
    expect(logout).toHaveBeenCalled()
  })

  it('lance la recherche depuis la barre du haut', async () => {
    renderShell()

    await userEvent.type(screen.getByRole('combobox', { name: 'Chercher un jeu' }), 'catan{Enter}')

    expect(screen.getByText('route : /rechercher?q=catan')).toBeInTheDocument()
  })

  it('offre un lien d’évitement vers le contenu', () => {
    renderShell()
    expect(screen.getByRole('link', { name: 'Aller au contenu' })).toHaveAttribute('href', '#contenu')
  })

  it('n’affiche pas l’adresse e-mail dans le menu', () => {
    render(<MemoryRouter><AppShell><p>Contenu</p></AppShell></MemoryRouter>)

    expect(screen.queryByText('membre@example.test')).not.toBeInTheDocument()
    expect(screen.getAllByRole('link', { name: /Mon compte/ })[0]).toHaveAttribute('href', '/compte')
  })
})
