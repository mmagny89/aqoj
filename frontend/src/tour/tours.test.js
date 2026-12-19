import { describe, expect, it } from 'vitest'
import { TOURS, tourById, tourForPath } from './tours.js'

// Pages du menu (rail et barre d'onglets) : chacune a sa visite.
const PAGES_DU_MENU = ['/', '/recommander', '/rechercher', '/ludotheque', '/a-emmener', '/parties', '/compte', '/scanner']

describe('tours', () => {
  it('chaque visite a un identifiant unique, des étapes rédigées et un point de départ cohérent', () => {
    expect(new Set(TOURS.map((tour) => tour.id)).size).toBe(TOURS.length)
    for (const tour of TOURS) {
      expect(tour.path === null || tour.path.startsWith('/')).toBe(true)
      expect(tour.steps.length).toBeGreaterThanOrEqual(2)
      for (const step of tour.steps) {
        expect(step.title.length).toBeGreaterThan(3)
        expect(step.text.length).toBeGreaterThan(20)
      }
    }
  })

  it('chaque page du menu a sa visite', () => {
    for (const page of PAGES_DU_MENU) {
      expect(tourForPath(page), page).not.toBeNull()
    }
  })

  it('choisit la visite du préfixe le plus précis', () => {
    expect(tourForPath('/')?.id).toBe('accueil')
    expect(tourForPath('/ludotheque')?.id).toBe('ludotheque')
    expect(tourForPath('/ludotheque/construire')?.id).toBe('construire')
    expect(tourForPath('/games/42')?.id).toBe('fiche')
    expect(tourForPath('/compte/adhesion')?.id).toBe('compte')
    expect(tourForPath('/connexion')).toBeNull()
    expect(tourById('parties')?.path).toBe('/parties')
  })
})
