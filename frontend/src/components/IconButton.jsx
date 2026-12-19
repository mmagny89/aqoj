import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'

const ALIGN = {
  center: 'left-1/2 -translate-x-1/2',
  start: 'left-0',
  end: 'right-0',
}

/* Bouton (ou lien) réduit à son icône, avec infobulle `role="tooltip"` au survol et au focus (Échap la ferme).
   Le nom accessible est `label` (`aria-label`) ; `help` complète l'infobulle et part en `aria-describedby`.
   `to` rend un lien interne, `href` un lien externe ; sinon un bouton. Cible de 44 px. `align` donne la position
   de départ de l'infobulle ; si elle déborde de l'écran (téléphone), elle est décalée pour y rester. */
export default function IconButton({
  label, help, Icon, to, href, onClick, align = 'center', className = 'btn bg-paper shadow-token-sm', wrapperClassName = '', type = 'button', children, ...rest
}) {
  const [shown, setShown] = useState(false)
  const tipId = useId()
  const tipRef = useRef(null)

  // Garde l'infobulle dans l'écran, ou dans la boîte `[data-tip-bounds]` qui l'entoure (une carte coupe ce qui dépasse) :
  // largeur et décalage mesurés à l'affichage, avant que le navigateur ne peigne.
  useLayoutEffect(() => {
    const tip = tipRef.current
    if (!shown || !tip) return
    const margin = 8
    const box = tip.closest('[data-tip-bounds]')?.getBoundingClientRect()
    const minX = Math.max(box ? box.left : 0, 0) + margin
    const maxX = Math.min(box ? box.right : Infinity, document.documentElement.clientWidth) - margin
    tip.style.maxWidth = `${Math.max(maxX - minX, 0)}px`
    const { left, right } = tip.getBoundingClientRect()
    const dx = left < minX ? minX - left : right > maxX ? maxX - right : 0
    tip.style.transform = `translateX(${dx}px)`
  }, [shown])

  useEffect(() => {
    if (!shown) return undefined
    const onKey = (e) => { if (e.key === 'Escape') setShown(false) }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [shown])

  const show = () => setShown(true)
  const hide = () => setShown(false)
  const common = {
    'aria-label': label,
    'aria-describedby': shown && help ? tipId : undefined,
    onMouseEnter: show,
    onMouseLeave: hide,
    onFocus: show,
    onBlur: hide,
    className: `${className} min-h-11 min-w-11 px-2.5`,
    ...rest,
  }
  const content = (
    <>
      <Icon aria-hidden="true" className="h-6 w-6 shrink-0" />
      {children}
    </>
  )

  let control
  if (to) control = <Link to={to} onClick={onClick} {...common}>{content}</Link>
  else if (href) control = <a href={href} target="_blank" rel="noopener noreferrer" onClick={onClick} {...common}>{content}</a>
  else control = <button type={type} onClick={onClick} {...common}>{content}</button>

  return (
    <span className={`relative inline-flex ${wrapperClassName}`}>
      {control}
      {shown && (
        <span
          ref={tipRef}
          id={tipId}
          role="tooltip"
          className={`pointer-events-none absolute bottom-full z-30 mb-2 w-max max-w-56 rounded-xl border-[3px] border-ink bg-paper px-2.5 py-1.5 text-xs leading-snug shadow-token-sm ${ALIGN[align]}`}
        >
          <strong className="block">{label}</strong>
          {help}
        </span>
      )}
    </span>
  )
}
