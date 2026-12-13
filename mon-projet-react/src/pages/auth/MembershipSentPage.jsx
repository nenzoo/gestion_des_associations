import { Link, useLocation } from 'react-router-dom';
import AuthSplitShell from './AuthSplitShell';
import { MEMBERSHIP_STATUS } from '../../data/authMockData';
import { getLatestMembershipRequest } from '../../services/authService';

function MembershipSentPage() {
  const location = useLocation();
  const request = getLatestMembershipRequest({
    request: location.state?.request,
    requestId: location.state?.requestId,
    email: location.state?.email,
    status: location.state?.status,
    firstName: location.state?.firstName,
    lastName: location.state?.lastName,
    studentNumber: location.state?.studentNumber,
    reason: location.state?.reason,
  });

  if (!request) {
    return (
      <AuthSplitShell variant="membership" size="sm">
        <div className="auth-panel__header">
          <h1 className="auth-panel__title">Suivi de demande</h1>
          <p className="auth-panel__subtitle">
            Aucune demande active n’a pu être identifiée dans cette session.
            Connectez-vous ou déposez une demande d’adhésion.
          </p>
        </div>

        <div className="auth-banner auth-banner--info" role="status">
          <p className="auth-banner__text">
            Pour protéger la confidentialité des candidatures, le suivi de
            dossier nécessite une connexion ou une soumission directe depuis le
            formulaire d’adhésion.
          </p>
        </div>

        <div className="auth-actions-stack">
          <Link to="/connexion" className="auth-primary-btn">
            Se connecter
          </Link>
          <Link to="/adhesion" className="auth-ghost-btn">
            Déposer une demande d’adhésion
          </Link>
        </div>
      </AuthSplitShell>
    );
  }

  const firstName = request.firstName;
  const email = request.email;
  const status = request.status || MEMBERSHIP_STATUS.EN_ATTENTE;
  const isRefused = status === MEMBERSHIP_STATUS.REFUSEE;
  const isRevoked = status === 'REVOQUEE';
  const isDenied = isRefused || isRevoked;

  return (
    <AuthSplitShell variant="membership" size="md">
      <div className="auth-panel__header">
        <span
          className={`auth-status-badge ${
            isDenied
              ? 'auth-status-badge--refused'
              : 'auth-status-badge--pending'
          }`}
        >
          {status}
        </span>
        <h1 className="auth-panel__title">
          {isRevoked
            ? `Accès révoqué, ${firstName}`
            : isRefused
            ? `Demande non retenue, ${firstName}`
            : `Demande envoyée, ${firstName}`}
        </h1>
        <p className="auth-panel__subtitle">
          {isRevoked
            ? 'Votre accès à l’espace membre a été retiré par le bureau. Contactez l’association pour plus d’informations.'
            : isRefused
            ? 'Votre demande d’adhésion n’a pas pu être validée par le bureau.'
            : 'Votre demande d’adhésion a bien été enregistrée.'}
        </p>
      </div>

      <div className="auth-steps-box">
        <div className="auth-step-item">
          <p className="auth-step-item__title">1. Vérification par le bureau</p>
          <p className="auth-step-item__desc">
            Vérification de votre statut étudiant sous 48 h.
          </p>
        </div>

        <div className="auth-step-item">
          <p className="auth-step-item__title">2. Lien d’activation</p>
          <p className="auth-step-item__desc">
            Après acceptation, vous recevrez un lien pour définir votre mot de
            passe.
          </p>
        </div>

        <div className="auth-step-item">
          <p className="auth-step-item__title">3. Accès à ELITE</p>
          <p className="auth-step-item__desc">
            Connectez-vous pour participer aux événements et ateliers.
          </p>
        </div>
      </div>

      {isDenied ? (
        <div className="auth-banner auth-banner--error" role="status">
          <p className="auth-banner__text">
            Statut du dossier associé à {email} : {status}. Seuls les membres
            actifs peuvent accéder à l’espace étudiant.
          </p>
        </div>
      ) : (
        <div className="auth-banner auth-banner--info" role="status">
          <p className="auth-banner__text">
            Dossier enregistré pour <strong>{email}</strong>. Pensez à vérifier
            vos courriers indésirables.
          </p>
        </div>
      )}

      <div className="auth-actions-stack">
        <Link to="/evenements" className="auth-primary-btn">
          Découvrir les événements
        </Link>
        <Link to="/" className="auth-ghost-btn">
          Retour à l’accueil
        </Link>
      </div>
    </AuthSplitShell>
  );
}

export default MembershipSentPage;
