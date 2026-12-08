import { Navigate, useLocation } from 'react-router-dom';
import { ROLES } from '../data/authMockData';
import { useAuth } from '../context/AuthContext';

/**
 * Garde de route pour l'espace Administration système (/admin).
 * Strictement réservé au rôle ADMINISTRATEUR.
 */
function ProtectedAdminRoute({ children }) {
  const location = useLocation();
  const { user, isLoading } = useAuth();

  if (isLoading) {
    return null;
  }

  if (!user) {
    return <Navigate to="/connexion" state={{ from: location }} replace />;
  }

  const isAdmin =
    user.role === ROLES.ADMIN || user.roleCode === 'ADMINISTRATEUR';

  if (!isAdmin) {
    if (user.role === ROLES.PRESIDENT || user.roleCode === 'PRESIDENT') {
      return <Navigate to="/president/dashboard" replace />;
    }
    if (user.role === ROLES.SECRETARY || user.roleCode === 'SECRETAIRE') {
      return <Navigate to="/secretaire/dashboard" replace />;
    }
    if (user.role === ROLES.TREASURER || user.roleCode === 'TRESORIER') {
      return <Navigate to="/tresorier/tresorerie" replace />;
    }
    if (user.role === ROLES.STUDENT || user.roleCode === 'ETUDIANT') {
      return <Navigate to="/etudiant/profil" replace />;
    }
    return <Navigate to="/" replace />;
  }

  return children;
}

export default ProtectedAdminRoute;
