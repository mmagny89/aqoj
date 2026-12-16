/* F28 : la caméra reste ouverte, donc le même code revient à chaque image. Il n'est relu qu'après un autre code, ou
   3 secondes après sa dernière apparition : une boîte laissée devant l'objectif n'est lue qu'une fois. */
export const REPEAT_DELAY_MS = 3000

export function createRepeatFilter(delay = REPEAT_DELAY_MS) {
  let last = null
  return (code, now = Date.now()) => {
    const repeated = last !== null && last.code === code && now - last.seenAt < delay
    last = { code, seenAt: now }
    return !repeated
  }
}
