import GlobalSearch from './GlobalSearch'
import { useState } from 'react'
import { Link, NavLink, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import Footer from './Footer'
import { edjSite } from '../legal'
import { TourOverlay } from '../tour/TourOverlay'
import { TourPrompt } from '../tour/TourPrompt'
import {
  BagIcon, CollapseIcon, DiceIcon, ExternalIcon, HelpIcon, HomeIcon, LogoutIcon, ScanIcon, SearchIcon, ShelfIcon, SparkIcon, ToolIcon, UserIcon,
} from './icons'

/* Liens du rail (bureau). Le « À quoi on joue » est la page de recommandation. */
const MAIN_LINKS = [
  { to: '/', label: 'Accueil', Icon: HomeIcon, end: true },
  { to: '/recommander', label: 'À quoi on joue\u00a0?', Icon: SparkIcon },
  { to: '/rechercher', label: 'Explorer', Icon: SearchIcon },
  { to: '/ludotheque', label: 'Ma ludothèque', Icon: ShelfIcon },
  { to: '/a-emmener', label: 'À emmener', Icon: BagIcon },
  { to: '/parties', label: 'Mes parties', Icon: DiceIcon },
]

const RAIL_KEY = 'aqoj_rail_replie'

function Brand({ compact = false, iconOnly = false }) {
  return (
    <Link to="/" aria-label="Envie de Jouer, accueil" className="flex items-center gap-3 min-w-0">
      <img src="/edj-mascotte.png" alt="" width="60" height="60" className={compact || iconOnly ? 'h-11 w-11 object-contain' : 'h-[60px] w-[60px] object-contain'} />
      {/* Sur téléphone, la mascotte seule : la place va à la recherche. */}
      <span className={iconOnly ? 'hidden' : compact ? 'hidden min-w-0 sm:block' : 'block min-w-0'}>
        <strong className="block font-display text-[1.65rem] leading-none whitespace-nowrap">Envie de Jouer</strong>
        <span className="text-xs font-bold uppercase text-stone-500">À quoi on joue&nbsp;?</span>
      </span>
    </Link>
  )
}

/* Rail replié : l'icône seule, le libellé reste le nom accessible (`sr-only`) et s'affiche au survol (`title`). */
function RailLink({ to, label, Icon, end, collapsed = false }) {
  return (
    <NavLink
      to={to}
      end={end}
      title={collapsed ? label : undefined}
      className={({ isActive }) =>
        `flex min-h-12 items-center gap-3 rounded-xl border-[3px] font-bold transition-colors ${collapsed ? 'justify-center px-0' : 'px-3.5'} ` +
        (isActive
          ? 'border-ink bg-brand-yellow shadow-token-sm'
          : 'border-transparent text-stone-700 hover:bg-amber-200')
      }
    >
      <Icon className="shrink-0" />
      <span className={collapsed ? 'sr-only' : ''}>{label}</span>
    </NavLink>
  )
}

/* Lien vers le site de l'association : même aspect qu'un lien du rail, s'ouvre dans un nouvel onglet. */
function ExternalRailLink({ href, label, collapsed = false }) {
  return (
    <a
      href={href}
      target="_blank"
      rel="noopener noreferrer"
      title={collapsed ? label : undefined}
      className={`flex min-h-12 items-center gap-3 rounded-xl border-[3px] border-transparent font-bold text-stone-700 transition-colors hover:bg-amber-200 ${collapsed ? 'justify-center px-0' : 'px-3.5'}`}
    >
      <ExternalIcon className="shrink-0" />
      <span className={collapsed ? 'sr-only' : ''}>{label}</span>
      <span className="sr-only"> (nouvel onglet)</span>
    </a>
  )
}

function Account({ user, onLogout, collapsed = false }) {
  if (!user) {
    return <Link to="/connexion" className="btn btn-secondary w-full">Connexion</Link>
  }
  const initial = (user.email ?? '?').charAt(0).toUpperCase()
  if (collapsed) {
    return (
      <div className="flex flex-col items-center gap-1">
        <Link to="/compte" title="Mon compte" className="grid min-h-12 min-w-12 place-items-center">
          <span className="grid h-11 w-11 place-items-center rounded-full border-[3px] border-ink bg-brand-red font-display text-xl" aria-hidden="true">{initial}</span>
          <span className="sr-only">Mon compte</span>
        </Link>
        <button type="button" onClick={onLogout} title="Se déconnecter" aria-label="Se déconnecter" className="grid min-h-11 min-w-11 place-items-center rounded-lg text-stone-600 hover:bg-amber-200">
          <LogoutIcon width={20} height={20} />
        </button>
      </div>
    )
  }
  return (
    <div className="rounded-xl border-[3px] border-ink bg-cream p-3">
      <Link to="/compte" className="flex min-h-11 items-center gap-3">
        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full border-[3px] border-ink bg-brand-red font-display text-xl" aria-hidden="true">{initial}</span>
        <span className="block min-w-0">
          <strong className="block truncate">Mon compte</strong>
          {user.membershipNumber && <span className="block text-sm text-stone-600">{user.membershipNumber}</span>}
          <span className="flex flex-wrap gap-1">
            <span className={`badge ${user.role === 'vip' ? 'bg-brand-yellow' : 'bg-paper'}`}>{user.role === 'vip' ? 'VIP' : 'Membre'}</span>
            {user.isAdmin && <span className="badge bg-brand-red">Admin</span>}
          </span>
        </span>
      </Link>
      <button type="button" onClick={onLogout} className="mt-2 flex min-h-11 w-full items-center gap-2 rounded-lg px-2 text-sm font-bold text-stone-600 hover:bg-amber-200">
        <LogoutIcon width={20} height={20} /> Se déconnecter
      </button>
    </div>
  )
}

/* Rail du bureau, repliable en icônes seules ; le choix est gardé dans `localStorage` (`aqoj_rail_replie`). */
function SideRail({ user, onLogout, collapsed, onToggle }) {
  return (
    <div className="sticky top-0 z-20 hidden h-dvh shrink-0 lg:block">
    <aside
      id="rail"
      className={`flex h-full flex-col gap-6 overflow-y-auto border-r-[3px] border-ink/15 bg-paper py-6 ${collapsed ? 'w-20 px-3' : 'w-68 px-5'}`}
    >
      <div className={collapsed ? 'flex justify-center' : ''}>
        <Brand iconOnly={collapsed} />
      </div>
      <nav aria-label="Navigation principale" className="flex flex-col gap-1.5">
        {MAIN_LINKS.map(link => <RailLink key={link.to} {...link} collapsed={collapsed} />)}
      </nav>
      <div className="mt-auto flex flex-col gap-3">
        <ExternalRailLink href={edjSite.url} label="Site d’Envie de jouer" collapsed={collapsed} />
        <RailLink to="/aide" label="Aide" Icon={HelpIcon} collapsed={collapsed} />
        {/* Un animateur n'y voit que les jeux repères ; un administrateur, tout. */}
        {(user?.isAnimator || user?.isAdmin) && <RailLink to="/admin" label="Administration" Icon={ToolIcon} collapsed={collapsed} />}
        <Account user={user} onLogout={onLogout} collapsed={collapsed} />
      </div>
    </aside>
      {/* Languette de repli : à cheval sur la bordure du rail, en bas ; 44 px de zone cliquable pour un rond visible
          de 28 px. Le rail défile (overflow) : elle est sa sœur, dans un conteneur collant, pour déborder sur la bordure. */}
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={!collapsed}
        aria-controls="rail"
        aria-label={collapsed ? 'Déployer le menu' : 'Réduire le menu'}
        title={collapsed ? 'Déployer le menu' : 'Réduire le menu'}
        className="group absolute bottom-6 -right-[22px] grid h-11 w-11 cursor-pointer place-items-center"
      >
        <span className="grid h-7 w-7 place-items-center rounded-full border-2 border-ink/30 bg-paper text-stone-600 shadow-sm group-hover:border-ink group-hover:text-ink group-focus-visible:border-ink">
          <CollapseIcon width={14} height={14} className={collapsed ? 'rotate-180' : ''} />
        </span>
      </button>
    </div>
  )
}

function TopBar() {
  return (
    <header className="sticky top-0 z-30 flex items-center gap-3 border-b-[3px] border-ink/15 bg-paper/95 px-4 py-2.5 backdrop-blur lg:bg-transparent lg:px-10 lg:pt-7 lg:pb-0 lg:backdrop-blur-none lg:border-b-0">
      <div className="lg:hidden"><Brand compact /></div>
      <GlobalSearch />
      <Link to="/scanner" aria-label="Scanner une boîte" title="Scanner une boîte" className="grid h-12 w-12 shrink-0 place-items-center rounded-2xl border-[3px] border-ink bg-paper shadow-token-sm lg:h-14 lg:w-14">
        <ScanIcon />
      </Link>
    </header>
  )
}

/* Barre d'onglets du téléphone : les cinq gestes de tous les jours, à portée de pouce. */
function TabBar({ user }) {
  const tabs = [
    { to: '/', label: 'Accueil', Icon: HomeIcon, end: true },
    { to: '/recommander', label: 'À quoi', Icon: SparkIcon },
    { to: '/ludotheque', label: 'Ludothèque', Icon: ShelfIcon },
    { to: '/parties', label: 'Parties', Icon: DiceIcon },
    user
      ? { to: '/compte', label: 'Compte', Icon: UserIcon }
      : { to: '/connexion', label: 'Connexion', Icon: UserIcon },
  ]
  return (
    <nav aria-label="Navigation principale" className="fixed inset-x-0 bottom-0 z-40 flex border-t-[3px] border-ink bg-paper pb-[env(safe-area-inset-bottom)] lg:hidden">
      {tabs.map(({ to, label, Icon, end }) => (
        <NavLink
          key={to}
          to={to}
          end={end}
          className={({ isActive }) =>
            'flex min-h-16 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-bold ' +
            (isActive ? 'bg-brand-yellow text-ink' : 'text-stone-700')
          }
        >
          <Icon />
          {label}
        </NavLink>
      ))}
    </nav>
  )
}

/* Visiteur sans compte : ni menu ni recherche, seulement la marque et l'accès à la connexion. */
function GuestShell({ children }) {
  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#contenu" className="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-lg focus:bg-brand-yellow focus:px-4 focus:py-2 focus:font-bold">
        Aller au contenu
      </a>
      <header className="flex items-center justify-between gap-3 border-b-[3px] border-ink/15 bg-paper px-4 py-3 sm:px-6 lg:px-10">
        <span className="sm:hidden"><Brand iconOnly /></span>
        <span className="hidden sm:block"><Brand /></span>
        <div className="flex items-center gap-2 sm:gap-3">
          <a href={edjSite.url} target="_blank" rel="noopener noreferrer" className="btn gap-2 bg-snow" title="Site d’Envie de jouer">
            <ExternalIcon aria-hidden="true" width={18} height={18} />
            <span className="hidden sm:inline">Site d’Envie de jouer</span>
            <span className="sr-only sm:hidden">Site d’Envie de jouer</span>
            <span className="sr-only"> (nouvel onglet)</span>
          </a>
          <Link to="/connexion" className="btn btn-secondary">Connexion</Link>
        </div>
      </header>
      <main id="contenu" className="flex-1">{children}</main>
      <Footer guest />
    </div>
  )
}

export default function AppShell({ children }) {
  const { user, loading, logout } = useAuth()
  const navigate = useNavigate()
  const [railCollapsed, setRailCollapsed] = useState(() => localStorage.getItem(RAIL_KEY) === '1')
  const toggleRail = () => {
    const next = !railCollapsed
    localStorage.setItem(RAIL_KEY, next ? '1' : '0')
    setRailCollapsed(next)
  }

  if (!user && !loading) return <GuestShell>{children}</GuestShell>

  const handleLogout = () => {
    logout()
    navigate('/')
  }

  return (
    <div className="min-h-dvh lg:flex">
      <a href="#contenu" className="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-lg focus:bg-brand-yellow focus:px-4 focus:py-2 focus:font-bold">
        Aller au contenu
      </a>
      <SideRail user={user} onLogout={handleLogout} collapsed={railCollapsed} onToggle={toggleRail} />
      <div className="flex min-w-0 flex-1 flex-col">
        <TopBar />
        <main id="contenu" className="flex-1 pb-24 lg:pb-0">{children}</main>
        <Footer />
      </div>
      <TabBar user={user} />
      <TourPrompt />
      <TourOverlay />
    </div>
  )
}
