import { describe, expect, it } from 'vitest'
import { FAMILIES, VERBS, familyLabel, splitKeys, taxonomyLabel, verbLabel } from './verbes'

describe('verbes', () => {
  it('compte 13 verbes et 8 familles grand public, sans clé Engelstein', () => {
    expect(Object.keys(VERBS)).toHaveLength(13)
    expect(Object.keys(FAMILIES)).toHaveLength(8)
    const cles = [...Object.keys(VERBS), ...Object.keys(FAMILIES)]
    for (const ancienne of ['worker_placement', 'cooperation', 'auction', 'card_play']) {
      expect(cles).not.toContain(ancienne)
    }
  })

  it('donne le libellé courant, ou la clé brute si elle est inconnue', () => {
    expect(familyLabel('cooperatif')).toBe('Coopératif')
    expect(verbLabel('ouvriers')).toBe('Placer ses ouvriers')
    expect(taxonomyLabel('duo')).toBe('Duo')
    expect(taxonomyLabel('bluff')).toBe('Bluffer et déduire')
    expect(taxonomyLabel('inconnue')).toBe('inconnue')
  })

  it('sépare familles et verbes', () => {
    expect(splitKeys(['duo', 'moteur', 'x'])).toEqual({ families: ['duo'], verbs: ['moteur'] })
  })
})
