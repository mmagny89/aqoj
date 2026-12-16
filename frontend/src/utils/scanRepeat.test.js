import { describe, expect, it } from 'vitest'
import { createRepeatFilter } from './scanRepeat'

describe('createRepeatFilter', () => {
  it('F28-S03 : le même code lu en continu n’est accepté qu’une fois', () => {
    const accept = createRepeatFilter()
    const reads = Array.from({ length: 50 }, (_, i) => accept('111', i * 200))

    expect(reads.filter(Boolean)).toHaveLength(1)
  })

  it('F28-S03 : il est relu après 3 secondes sans être vu', () => {
    const accept = createRepeatFilter()
    accept('111', 0)

    expect(accept('111', 2999)).toBe(false)
    expect(accept('111', 5999)).toBe(true)
  })

  it('F28-S03 : il est relu dès qu’un autre code a été lu', () => {
    const accept = createRepeatFilter()

    expect([accept('111', 0), accept('222', 200), accept('111', 400)]).toEqual([true, true, true])
  })
})
