import { Suspense } from 'react'
import { Routes, Route, Navigate, useLocation, useSearchParams } from 'react-router-dom'
import { lazyPage } from './utils/lazyPage'
import { AuthProvider } from './context/AuthContext'
import { MyGamesProvider } from './context/MyGamesContext'
import AppShell from './components/AppShell'
import { TourProvider } from './tour/TourProvider'
import ProtectedRoute from './components/ProtectedRoute'
import HomePage from './pages/HomePage'
import LandingPage from './pages/LandingPage'
import { useAuth } from './context/AuthContext'
import RecommendationPage from './pages/RecommendationPage'
import LibraryPage from './pages/LibraryPage'
import ToBringPage from './pages/ToBringPage'
import SearchPage from './pages/SearchPage'
import GameDetailPage from './pages/GameDetailPage'
import LoginPage from './pages/LoginPage'
import RegisterPage from './pages/RegisterPage'

/* Pages chargées à la visite (un fichier chacune) : l'administration, l'aide, les pages légales, les imports et le compte
   ne pèsent pas sur le premier affichage. Accueil, recherche, ludothèque, fiche d'un jeu et connexion restent dans le fichier principal. */
const WelcomePage = lazyPage(() => import('./pages/WelcomePage'))
const ScannerPage = lazyPage(() => import('./pages/ScannerPage'))
const SessionsPage = lazyPage(() => import('./pages/SessionsPage'))
const BuildLibraryPage = lazyPage(() => import('./pages/BuildLibraryPage'))
const AdminMechanicsPage = lazyPage(() => import('./pages/AdminMechanicsPage'))
const AdminAssociationPage = lazyPage(() => import('./pages/AdminAssociationPage'))
const AdminLayout = lazyPage(() => import('./components/AdminLayout'))
const ReferenceGamesPage = lazyPage(() => import('./pages/ReferenceGamesPage'))
const AdminThemesPage = lazyPage(() => import('./pages/AdminThemesPage'))
const AdminVideosPage = lazyPage(() => import('./pages/AdminVideosPage'))
const AdminBarcodesPage = lazyPage(() => import('./pages/AdminBarcodesPage'))
const HelpPage = lazyPage(() => import('./pages/HelpPage'))
const LegalNoticePage = lazyPage(() => import('./pages/LegalNoticePage'))
const PrivacyPage = lazyPage(() => import('./pages/PrivacyPage'))
const AccountPage = lazyPage(() => import('./pages/AccountPage'))
const MembershipPage = lazyPage(() => import('./pages/MembershipPage'))
const ForgotPasswordPage = lazyPage(() => import('./pages/ForgotPasswordPage'))
const ResetPasswordPage = lazyPage(() => import('./pages/ResetPasswordPage'))
const VerifyEmailPage = lazyPage(() => import('./pages/VerifyEmailPage'))
const AdminCataloguePage = lazyPage(() => import('./pages/AdminPages'), 'AdminCataloguePage')
const AdminCommunityPage = lazyPage(() => import('./pages/AdminPages'), 'AdminCommunityPage')
const AdminExplorerPage = lazyPage(() => import('./pages/AdminPages'), 'AdminExplorerPage')
const AdminJobsPage = lazyPage(() => import('./pages/AdminPages'), 'AdminJobsPage')
const AdminMappingsPage = lazyPage(() => import('./pages/AdminPages'), 'AdminMappingsPage')
const AdminMembersPage = lazyPage(() => import('./pages/AdminPages'), 'AdminMembersPage')
const AdminOverviewPage = lazyPage(() => import('./pages/AdminPages'), 'AdminOverviewPage')

/* Accueil : le tableau de bord pour un membre connecté, la présentation de l'association pour un visiteur. */
function Home() {
  const { user, loading } = useAuth()
  if (loading) return <ProtectedRoute><HomePage /></ProtectedRoute>
  return user ? <HomePage /> : <LandingPage />
}

/* L'ancienne page Import est répartie : compte BGG dans le compte, MyLudo dans la ludothèque, parties dans Mes parties. */
const IMPORT_TARGETS = {
  bgg: '/compte#bgg',
  myludo: '/ludotheque?import=myludo',
  parties: '/parties?import=myludo',
}

function ImportRedirect() {
  const [params] = useSearchParams()
  return <Navigate to={IMPORT_TARGETS[params.get('onglet')] ?? IMPORT_TARGETS.myludo} replace />
}

/* Première connexion : tant que l'accueil n'est pas terminé, tout mène à /bienvenue (hors pages légales). */
const OPEN_BEFORE_WELCOME = ['/bienvenue', '/mentions-legales', '/confidentialite']

function WelcomeRedirect() {
  const { user } = useAuth()
  const { pathname } = useLocation()
  if (user?.onboarded === false && !OPEN_BEFORE_WELCOME.includes(pathname)) return <Navigate to="/bienvenue" replace />
  return null
}

function Members({ children }) {
  return <ProtectedRoute>{children}</ProtectedRoute>
}

export default function App() {
  return (
    <AuthProvider>
      <MyGamesProvider>
        <TourProvider>
        <AppShell>
          <Suspense fallback={<p role="status" className="px-4 py-12 text-center text-stone-600 sm:px-6 lg:px-10">Chargement…</p>}>
          <WelcomeRedirect />
          <Routes>
            <Route path="/" element={<Home />} />
            <Route path="/groupe" element={<Navigate to="/recommander?groupe=1" replace />} />
            <Route path="/recommander" element={<Members><RecommendationPage /></Members>} />
            <Route path="/rechercher" element={<Members><SearchPage /></Members>} />
            <Route path="/scanner" element={<Members><ScannerPage /></Members>} />
            <Route path="/games/:id" element={<Members><GameDetailPage /></Members>} />
            <Route path="/ludotheque" element={<Members><LibraryPage /></Members>} />
            <Route path="/ludotheque/construire" element={<Members><BuildLibraryPage /></Members>} />
            <Route path="/bienvenue" element={<Members><WelcomePage /></Members>} />
            <Route path="/a-emmener" element={<Members><ToBringPage /></Members>} />
            <Route path="/aide" element={<Members><HelpPage /></Members>} />
            <Route path="/mentions-legales" element={<LegalNoticePage />} />
            <Route path="/confidentialite" element={<PrivacyPage />} />
            <Route path="/compte" element={
              <ProtectedRoute><AccountPage /></ProtectedRoute>
            } />
            <Route path="/compte/adhesion" element={<ProtectedRoute><MembershipPage /></ProtectedRoute>} />
            <Route path="/connexion" element={<LoginPage />} />
            <Route path="/inscription" element={<RegisterPage />} />
            <Route path="/mot-de-passe-oublie" element={<ForgotPasswordPage />} />
            <Route path="/verifier-adresse" element={<VerifyEmailPage />} />
            <Route path="/reinitialiser-mot-de-passe" element={<ResetPasswordPage />} />
            <Route path="/animation/jeux-reperes" element={<Navigate to="/admin/jeux-reperes" replace />} />
            <Route path="/animation/mes-envois" element={<Navigate to="/" replace />} />
            <Route path="/importer" element={
              <ProtectedRoute><ImportRedirect /></ProtectedRoute>
            } />
            <Route path="/parties" element={
              <ProtectedRoute><SessionsPage /></ProtectedRoute>
            } />
            <Route path="/admin" element={<ProtectedRoute><AdminLayout /></ProtectedRoute>}>
              <Route index element={<AdminOverviewPage />} />
              <Route path="catalogue" element={<AdminCataloguePage />} />
              <Route path="explorer" element={<AdminExplorerPage />} />
              <Route path="taches" element={<AdminJobsPage />} />
              <Route path="membres" element={<AdminMembersPage />} />
              <Route path="communaute" element={<AdminCommunityPage />} />
              <Route path="mappings" element={<AdminMappingsPage />} />
              <Route path="mappings/mecaniques" element={<AdminMechanicsPage />} />
              <Route path="mappings/themes" element={<AdminThemesPage />} />
              <Route path="videos" element={<AdminVideosPage />} />
              <Route path="codes-barres" element={<AdminBarcodesPage />} />
              <Route path="association" element={<AdminAssociationPage />} />
              <Route path="jeux-reperes" element={<ReferenceGamesPage />} />
            </Route>
            {/* Anciennes adresses */}
            <Route path="/admin/mecaniques" element={<Navigate to="/admin/mappings/mecaniques" replace />} />
            <Route path="/admin/themes" element={<Navigate to="/admin/mappings/themes" replace />} />
          </Routes>
          </Suspense>
        </AppShell>
        </TourProvider>
      </MyGamesProvider>
    </AuthProvider>
  )
}
