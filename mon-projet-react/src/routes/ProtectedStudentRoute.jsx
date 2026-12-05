import { Navigate, useLocation } from 'react-router-dom';
import { MEMBERSHIP_STATUS, ROLES } from '../data/authMockData';
import { getCurrentUser } from '../services/authService';

/**
 * Garde de route pour l'espace étudiant (/etudiant/*).
 * Règle métier validée :
 * - Non connecté -> redirection vers /connexion
 * - Statut EN_ATTENTE, REFUSEE ou REVOQUEE (hors Administrateur) -> redirection vers /adhesion/envoyee
 * - Rôle différent de ROLES.STUDENT (Présidente, Secrétaire, Trésorier, Administrateur)
 *   -> redirection vers l'espace correspondant au rôle
 * - Rôle ROLES.STUDENT au statut ACCEPTEE et actif -> accès autorisé à StudentLayout
 */
function ProtectedStudentRoute({ children }) {
  const location = useLocation();
  const user = getCurrentUser();

  if (!user) {
    return <Navigate to="/connexion" state={{ from: location }} replace />;
  }

  if (
    user.role !== ROLES.ADMIN &&
    (user.membershipStatus !== MEMBERSHIP_STATUS.ACCEPTEE ||
      user.membershipAccessStatus === 'REVOQUEE')
  ) {
    return (
      <Navigate
        to="/adhesion/envoyee"
        state={{
          from: location,
          email: user.email,
          status:
            user.membershipAccessStatus === 'REVOQUEE'
              ? 'REVOQUEE'
              : user.membershipStatus,
        }}
        replace
      />
    );
  }

  if (user.role !== ROLES.STUDENT) {
    if (user.role === ROLES.TREASURER) {
      return <Navigate to="/tresorier/tresorerie" replace />;
    }
    if (user.role === ROLES.PRESIDENT) {
      return <Navigate to="/president/dashboard" replace />;
    }
    if (user.role === ROLES.SECRETARY) {
      return <Navigate to="/secretaire/dashboard" replace />;
    }
    return <Navigate to="/" replace />;
  }

  return children;
}

export default ProtectedStudentRoute;
