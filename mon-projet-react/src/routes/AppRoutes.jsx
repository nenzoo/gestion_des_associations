import { Routes, Route, Navigate } from 'react-router-dom';
import { ROLES } from '../data/authMockData';
import PublicLayout from '../layouts/PublicLayout';
import StudentLayout from '../layouts/StudentLayout';
import ManagementLayout from '../layouts/ManagementLayout';
import ProtectedStudentRoute from './ProtectedStudentRoute';
import ProtectedManagementRoute from './ProtectedManagementRoute';
import ProtectedTreasuryRoute from './ProtectedTreasuryRoute';
import ProtectedAdminRoute from './ProtectedAdminRoute';
import HomePage from '../pages/public/HomePage';
import PublicCatalogPage from '../pages/public/PublicCatalogPage';
import AnnouncementDetailPage from '../pages/public/AnnouncementDetailPage';
import LoginPage from '../pages/auth/LoginPage';
import ActivateAccountPage from '../pages/auth/ActivateAccountPage';
import MembershipRequestPage from '../pages/auth/MembershipRequestPage';
import MembershipSentPage from '../pages/auth/MembershipSentPage';
import StudentProfilePage from '../pages/student/StudentProfilePage';
import StudentSecurityPage from '../pages/student/StudentSecurityPage';
import StudentRegistrationsPage from '../pages/student/StudentRegistrationsPage';
import StudentEventsPage from '../pages/student/StudentEventsPage';
import ManagementDashboardPage from '../pages/president/ManagementDashboardPage';
import ManagementRequestsPage from '../pages/president/ManagementRequestsPage';
import ManagementMembersPage from '../pages/president/ManagementMembersPage';
import ManagementEventsPage from '../pages/president/ManagementEventsPage';
import ManagementAnnouncementsPage from '../pages/president/ManagementAnnouncementsPage';
import TreasuryPage from '../pages/treasurer/TreasuryPage';
import AdminDashboardPage from '../pages/admin/AdminDashboardPage';

function renderManagementChildRoutes({ includeTreasury = false }) {
  return (
    <>
      <Route index element={<Navigate to="dashboard" replace />} />
      <Route path="dashboard" element={<ManagementDashboardPage />} />
      <Route path="demandes" element={<ManagementRequestsPage />} />
      <Route path="membres" element={<ManagementMembersPage />} />
      <Route path="evenements" element={<ManagementEventsPage />} />
      <Route path="annonces" element={<ManagementAnnouncementsPage />} />
      {includeTreasury && (
        <Route
          path="tresorerie"
          element={
            <ProtectedTreasuryRoute mode="readonly">
              <TreasuryPage />
            </ProtectedTreasuryRoute>
          }
        />
      )}
    </>
  );
}

function AppRoutes() {
  return (
    <Routes>
      {/* Pages publiques avec Navbar et Footer */}
      <Route element={<PublicLayout />}>
        <Route path="/" element={<HomePage />} />
        <Route path="/evenements" element={<PublicCatalogPage />} />
        <Route path="/annonces/:id" element={<AnnouncementDetailPage />} />
      </Route>

      {/* Vues d'authentification et d'adhésion (avec leur propre en-tête/pied minimaliste Figma) */}
      <Route path="/connexion" element={<LoginPage />} />
      <Route path="/activer-compte" element={<ActivateAccountPage />} />
      <Route path="/adhesion" element={<MembershipRequestPage />} />
      <Route path="/adhesion/envoyee" element={<MembershipSentPage />} />
      <Route path="/inscription" element={<Navigate to="/adhesion" replace />} />

      {/* Espace étudiant protégé (statut métier ACCEPTEE requis) */}
      <Route
        path="/etudiant"
        element={
          <ProtectedStudentRoute>
            <StudentLayout />
          </ProtectedStudentRoute>
        }
      >
        <Route index element={<Navigate to="profil" replace />} />
        <Route path="profil" element={<StudentProfilePage />} />
        <Route path="securite" element={<StudentSecurityPage />} />
        <Route path="inscriptions" element={<StudentRegistrationsPage />} />
        <Route path="evenements" element={<StudentEventsPage />} />
      </Route>

      {/* Espace Présidence protégé (rôle Présidente requis) */}
      <Route
        path="/presidente"
        element={
          <ProtectedManagementRoute allowedRoles={[ROLES.PRESIDENT]}>
            <ManagementLayout />
          </ProtectedManagementRoute>
        }
      >
        {renderManagementChildRoutes({ includeTreasury: true })}
      </Route>

      <Route
        path="/president"
        element={
          <ProtectedManagementRoute allowedRoles={[ROLES.PRESIDENT]}>
            <ManagementLayout />
          </ProtectedManagementRoute>
        }
      >
        {renderManagementChildRoutes({ includeTreasury: true })}
      </Route>

      {/* Espace Secrétariat protégé (rôle Secrétaire ou Présidente) */}
      <Route
        path="/secretaire"
        element={
          <ProtectedManagementRoute
            allowedRoles={[ROLES.SECRETARY, ROLES.PRESIDENT]}
          >
            <ManagementLayout />
          </ProtectedManagementRoute>
        }
      >
        {renderManagementChildRoutes({ includeTreasury: false })}
      </Route>

      {/* Espace Trésorerie protégé (rôle Trésorier requis, mode édition) */}
      <Route
        path="/tresorier"
        element={
          <ProtectedTreasuryRoute mode="edit">
            <ManagementLayout />
          </ProtectedTreasuryRoute>
        }
      >
        <Route index element={<Navigate to="tresorerie" replace />} />
        <Route path="tresorerie" element={<TreasuryPage />} />
        <Route
          path="profil"
          element={<StudentProfilePage securityPath="/tresorier/securite" />}
        />
        <Route path="securite" element={<StudentSecurityPage />} />
        <Route path="*" element={<Navigate to="tresorerie" replace />} />
      </Route>

      {/* Espace Administration système protégé (rôle Administrateur uniquement) */}
      <Route
        path="/admin"
        element={
          <ProtectedAdminRoute>
            <AdminDashboardPage />
          </ProtectedAdminRoute>
        }
      />
      <Route
        path="/admin/*"
        element={
          <ProtectedAdminRoute>
            <Navigate to="/admin" replace />
          </ProtectedAdminRoute>
        }
      />

      {/* Redirection par défaut vers l'accueil */}
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}

export default AppRoutes;
