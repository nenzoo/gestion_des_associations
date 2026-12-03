import { Navigate, useLocation } from 'react-router-dom';
import { ROLES } from '../data/authMockData';
import { getCurrentUser } from '../services/authService';
import { requireTreasuryReadAccess } from '../services/treasuryService';

/**
 * Garde de route pour l'espace Trésorerie :
 * - Délègue le contrôle d'accès, la cohérence session/annuaire et la révocation
 *   à `requireTreasuryReadAccess()` de `treasuryService.js`.
 * - mode="edit" (/tresorier/*) : réservé au Trésorier ; redirige la Présidente vers /president/tresorerie.
 * - mode="readonly" (/president/tresorerie, /presidente/tresorerie) : réservé à la Présidente ;
 *   redirige le Trésorier vers /tresorier/tresorerie.
 */
function ProtectedTreasuryRoute({ children, mode = 'edit' }) {
  const location = useLocation();
  const access = requireTreasuryReadAccess();

  if (!access.ok) {
    if (
      access.code === 'UNAUTHENTICATED' ||
      access.code === 'SESSION_DIRECTORY_MISMATCH'
    ) {
      return <Navigate to="/connexion" state={{ from: location }} replace />;
    }

    const user = getCurrentUser();

    if (access.code === 'INACTIVE_OR_REVOKED_MEMBER') {
      return (
        <Navigate
          to="/adhesion/envoyee"
          state={{
            from: location,
            email: user?.email,
            status:
              user?.membershipAccessStatus === 'REVOQUEE'
                ? 'REVOQUEE'
                : user?.membershipStatus,
          }}
          replace
        />
      );
    }

    // FORBIDDEN_ROLE : redirection vers la route autorisée correspondant au rôle
    if (user?.role === ROLES.SECRETARY) {
      return <Navigate to="/secretaire/dashboard" replace />;
    }
    if (user?.role === ROLES.STUDENT) {
      return <Navigate to="/etudiant/profil" replace />;
    }
    return <Navigate to="/" replace />;
  }

  // Présidente (lecture seule) tentant d'accéder à la route d'édition du Trésorier
  if (mode === 'edit' && !access.canEdit) {
    return <Navigate to="/president/tresorerie" replace />;
  }

  // Trésorier (édition) tentant d'accéder à la route présidentielle lecture seule
  if (mode === 'readonly' && access.canEdit) {
    return <Navigate to="/tresorier/tresorerie" replace />;
  }

  return children;
}

export default ProtectedTreasuryRoute;
