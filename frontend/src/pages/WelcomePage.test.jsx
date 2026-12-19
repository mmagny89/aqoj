import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import WelcomePage from './WelcomePage'

vi.mock('../components/LikedGamesQuestionnaire', () => ({ default: () => <p>grille des repères</p> }))

describe('WelcomePage', () => {
  it('montre les jeux repères et mène à l’accueil', () => {
    render(<MemoryRouter><WelcomePage /></MemoryRouter>)
    expect(screen.getByRole('heading', { name: 'Bienvenue !' })).toBeInTheDocument()
    expect(screen.getByText('grille des repères')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Continuer vers l’accueil/ })).toHaveAttribute('href', '/')
  })
})
