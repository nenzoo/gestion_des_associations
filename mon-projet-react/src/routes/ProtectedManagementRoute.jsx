import { Navigate, useLocation } from 'react-router-dom';
import { MEMBERSHIP_STATUS, ROLES } from '../data/authMockData';
import { useAuth } from '../context/AuthContext';

/**
 * Garde de route pour l'espace gestion Présidence & Secrétariat.
 */
function ProtectedManagementRoute({
  children,
  allowedRoles = [ROLES.PRESIDENT, ROLES.SECRETARY],
}) {
  const location = useLocation();
  const { user, isLoading } = useAuth();

  if (isLoading) {
    return null;
  }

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
          firstName: user.firstName,
          lastName: user.lastName,
          status:
            user.membershipAccessStatus === 'REVOQUEE'
              ? 'REVOQUEE'
              : user.membershipStatus,
        }}
        replace
      />
    );
  }

  if (user.role === ROLES.STUDENT) {
    return <Navigate to="/etudiant/profil" replace />;
  }

  if (!allowedRoles.includes(user.role)) {
    if (user.role === ROLES.ADMIN) {
      return <Navigate to="/admin" replace />;
    }
    if (user.role === ROLES.TREASURER) {
      return <Navigate to="/tresorier/tresorerie" replace />;
    }
    if (user.role === ROLES.SECRETARY) {
      return <Navigate to="/secretaire/dashboard" replace />;
    }
    if (user.role === ROLES.PRESIDENT) {
      return <Navigate to="/president/dashboard" replace />;
    }
    return <Navigate to="/" replace />;
  }

  return children;
}

export default ProtectedManagementRoute;
