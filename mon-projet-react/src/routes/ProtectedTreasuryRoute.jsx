import { Navigate, useLocation } from 'react-router-dom';
import { MEMBERSHIP_STATUS, ROLES } from '../data/authMockData';
import { useAuth } from '../context/AuthContext';

/**
 * Garde de route pour l'espace Trésorerie (session validée côté serveur via Sanctum).
 * - mode="edit" (/tresorier/*) : réservé au Trésorier actif.
 * - mode="readonly" (/president/tresorerie, /presidente/tresorerie) : réservé à la Présidente active.
 */
function ProtectedTreasuryRoute({ children, mode = 'edit' }) {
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

  const isTreasurer =
    user.roleCode === 'TRESORIER' || user.role === ROLES.TREASURER;
  const isPresident =
    user.roleCode === 'PRESIDENT' || user.role === ROLES.PRESIDENT;

  if (!isTreasurer && !isPresident) {
    if (user.role === ROLES.ADMIN) {
      return <Navigate to="/admin" replace />;
    }
    if (user.role === ROLES.SECRETARY) {
      return <Navigate to="/secretaire/dashboard" replace />;
    }
    if (user.role === ROLES.STUDENT) {
      return <Navigate to="/etudiant/profil" replace />;
    }
    return <Navigate to="/" replace />;
  }

  if (mode === 'edit' && !isTreasurer) {
    return <Navigate to="/president/tresorerie" replace />;
  }

  if (mode === 'readonly' && isTreasurer) {
    return <Navigate to="/tresorier/tresorerie" replace />;
  }

  return children;
}

export default ProtectedTreasuryRoute;
