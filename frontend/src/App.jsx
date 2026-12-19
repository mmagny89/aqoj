import { Routes, Route, Navigate, useSearchParams } from 'react-router-dom'
import { AuthProvider } from './context/AuthContext'
import { MyGamesProvider } from './context/MyGamesContext'
import AppShell from './components/AppShell'
import ProtectedRoute from './components/ProtectedRoute'
import HomePage from './pages/HomePage'
import LandingPage from './pages/LandingPage'
import { useAuth } from './context/AuthContext'
import RecommendationPage from './pages/RecommendationPage'
import LibraryPage from './pages/LibraryPage'
import BuildLibraryPage from './pages/BuildLibraryPage'
import WelcomePage from './pages/WelcomePage'
import ToBringPage from './pages/ToBringPage'
import SessionsPage from './pages/SessionsPage'
import SearchPage from './pages/SearchPage'
import ScannerPage from './pages/ScannerPage'
import GameDetailPage from './pages/GameDetailPage'
import LoginPage from './pages/LoginPage'
import RegisterPage from './pages/RegisterPage'
import AdminMechanicsPage from './pages/AdminMechanicsPage'
import AdminAssociationPage from './pages/AdminAssociationPage'
import AdminLayout from './components/AdminLayout'
import {
  AdminCataloguePage, AdminCommunityPage, AdminExplorerPage, AdminJobsPage, AdminMappingsPage, AdminMembersPage, AdminOverviewPage,
} from './pages/AdminPages'
import ReferenceGamesPage from './pages/ReferenceGamesPage'
import AdminThemesPage from './pages/AdminThemesPage'
import AdminVideosPage from './pages/AdminVideosPage'
import AdminBarcodesPage from './pages/AdminBarcodesPage'
import HelpPage from './pages/HelpPage'
import LegalNoticePage from './pages/LegalNoticePage'
import PrivacyPage from './pages/PrivacyPage'
import AccountPage from './pages/AccountPage'
import MembershipPage from './pages/MembershipPage'
import ForgotPasswordPage from './pages/ForgotPasswordPage'
import ResetPasswordPage from './pages/ResetPasswordPage'
import VerifyEmailPage from './pages/VerifyEmailPage'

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

function Members({ children }) {
  return <ProtectedRoute>{children}</ProtectedRoute>
}

export default function App() {
  return (
    <AuthProvider>
      <MyGamesProvider>
        <AppShell>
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
        </AppShell>
      </MyGamesProvider>
    </AuthProvider>
  )
}
