import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import AuthSplitShell from './AuthSplitShell';
import { MEMBERSHIP_STATUS, ROLES } from '../../data/authMockData';
import { useAuth } from '../../context/AuthContext';
import { getInitialLoginForm } from '../../services/authService';

const DEV_TEST_PROFILES = [
  {
    label: 'Manon Laurent (Étudiante)',
    email: 'manon.laurent@univ-lyon2.fr',
  },
  {
    label: 'Sarah Lefèvre (Révoquée)',
    email: 'sarah.lefevre@univ-lyon2.fr',
  },
  {
    label: 'Présidente · president@uiz.ma',
    email: 'president@uiz.ma',
  },
  {
    label: 'Secrétaire · secretaire@uiz.ma',
    email: 'secretaire@uiz.ma',
  },
  {
    label: 'Trésorier · tresorier@uiz.ma',
    email: 'tresorier@uiz.ma',
  },
  {
    label: 'Admin · admin@uiz.ma',
    email: 'admin@uiz.ma',
  },
];

function EyeToggleIcon({ visible }) {
  if (visible) {
    return (
      <svg
        width="18"
        height="18"
        viewBox="0 0 24 24"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
      >
        <path
          d="M2 12C3.8 8.3 7.6 6 12 6C16.4 6 20.2 8.3 22 12C20.2 15.7 16.4 18 12 18C7.6 18 3.8 15.7 2 12Z"
          stroke="currentColor"
          strokeWidth="1.8"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
        <circle
          cx="12"
          cy="12"
          r="3"
          stroke="currentColor"
          strokeWidth="1.8"
        />
      </svg>
    );
  }

  return (
    <svg
      width="18"
      height="18"
      viewBox="0 0 24 24"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M3 3L21 21M10.58 10.58A2 2 0 0 0 13.42 13.42M9.88 5.09A10.94 10.94 0 0 1 12 4.9C16.5 4.9 20.3 7.4 22 11.2C21.3 12.7 20.3 14.1 19.1 15.1M6.61 6.61C4.62 7.86 3.04 9.69 2 11.9C3.7 15.7 7.5 18.2 12 18.2C13.55 18.2 15.03 17.88 16.36 17.3"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function CheckMarkIcon() {
  return (
    <svg
      width="12"
      height="12"
      viewBox="0 0 14 14"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M2.5 7.2L5.5 10.2L11.5 3.8"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function getDefaultRouteForRole(role) {
  if (role === ROLES.ADMIN) {
    return '/admin';
  }
  if (role === ROLES.TREASURER) {
    return '/tresorier/tresorerie';
  }
  if (role === ROLES.PRESIDENT) {
    return '/president/dashboard';
  }
  if (role === ROLES.SECRETARY) {
    return '/secretaire/dashboard';
  }
  if (role === ROLES.STUDENT) {
    return '/etudiant/profil';
  }
  return '/';
}

function LoginPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const { login } = useAuth();
  const initialForm = getInitialLoginForm();

  const [email, setEmail] = useState(initialForm.email);
  const [password, setPassword] = useState(initialForm.password);
  const [rememberMe, setRememberMe] = useState(initialForm.rememberMe);
  const [showPassword, setShowPassword] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [feedbackMessage, setFeedbackMessage] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    setErrorMessage('');
    setFeedbackMessage('');
    setIsSubmitting(true);

    const result = await login({ email, password, rememberMe });
    setIsSubmitting(false);

    if (!result.ok) {
      if (result.code === 'MEMBERSHIP_REVOKED') {
        navigate('/adhesion/envoyee', {
          replace: true,
          state: {
            email: email.trim().toLowerCase(),
            status: 'REVOQUEE',
            reason: result.data?.motif_revocation || '',
          },
        });
        return;
      }

      setErrorMessage(result.error);
      return;
    }

    if (
      result.user.role !== ROLES.ADMIN &&
      (result.user.membershipStatus !== MEMBERSHIP_STATUS.ACCEPTEE ||
        result.user.membershipAccessStatus === 'REVOQUEE')
    ) {
      navigate('/adhesion/envoyee', {
        replace: true,
        state: {
          email: result.user.email,
          firstName: result.user.firstName,
          lastName: result.user.lastName,
          status:
            result.user.membershipAccessStatus === 'REVOQUEE'
              ? 'REVOQUEE'
              : result.user.membershipStatus,
        },
      });
      return;
    }

    const defaultDestination = getDefaultRouteForRole(result.user.role);
    const requestedPath = location.state?.from?.pathname;

    let destination = defaultDestination;
    if (requestedPath) {
      const isAdminPath = requestedPath.startsWith('/admin');
      const isStudentPath = requestedPath.startsWith('/etudiant');
      const isPresidentPath =
        requestedPath.startsWith('/presidente') ||
        requestedPath.startsWith('/president');
      const isSecretaryPath = requestedPath.startsWith('/secretaire');
      const isTreasurerPath = requestedPath.startsWith('/tresorier');

      if (
        (result.user.role === ROLES.ADMIN && isAdminPath) ||
        (result.user.role === ROLES.STUDENT && isStudentPath) ||
        (result.user.role === ROLES.PRESIDENT && isPresidentPath) ||
        (result.user.role === ROLES.SECRETARY && isSecretaryPath) ||
        (result.user.role === ROLES.TREASURER && isTreasurerPath)
      ) {
        destination = requestedPath;
      }
    }

    navigate(destination, { replace: true });
  };

  return (
    <AuthSplitShell variant="login" size="sm">
      <div className="auth-panel__header">
        <h1 className="auth-panel__title">Connexion</h1>
        <p className="auth-panel__subtitle">
          Accédez à votre espace ELITE.
        </p>
      </div>

      <form className="auth-form" onSubmit={handleSubmit} noValidate>
        <div className="auth-field">
          <label className="auth-field__label" htmlFor="login-email">
            E-mail de connexion
          </label>
          <div
            className={`auth-input-wrapper ${
              errorMessage ? 'auth-input-wrapper--error' : ''
            }`}
          >
            <input
              id="login-email"
              type="email"
              className="auth-input"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="prenom.nom@edu.uiz.ac.ma ou fonction@uiz.ma"
              autoComplete="email"
              required
            />
          </div>
          <p className="auth-field__hint">
            Étudiants : adresse personnelle · Responsables : adresse @uiz.ma.
          </p>
        </div>

        <div className="auth-field">
          <label className="auth-field__label" htmlFor="login-password">
            Mot de passe
          </label>
          <div className="auth-input-wrapper">
            <input
              id="login-password"
              type={showPassword ? 'text' : 'password'}
              className="auth-input"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="••••••••••••"
              autoComplete="current-password"
              required
            />
            <button
              type="button"
              className="auth-password-toggle"
              onClick={() => setShowPassword((prev) => !prev)}
              aria-label={
                showPassword
                  ? 'Masquer le mot de passe'
                  : 'Afficher le mot de passe'
              }
            >
              <EyeToggleIcon visible={showPassword} />
            </button>
          </div>
        </div>

        <div className="auth-options-row">
          <label className="auth-checkbox-label" htmlFor="login-remember">
            <input
              id="login-remember"
              type="checkbox"
              className="auth-checkbox-input"
              checked={rememberMe}
              onChange={(e) => setRememberMe(e.target.checked)}
            />
            <span
              className={`auth-checkbox-box ${
                rememberMe ? 'auth-checkbox-box--checked' : ''
              }`}
            >
              {rememberMe && <CheckMarkIcon />}
            </span>
            <span className="auth-checkbox-text">Rester connecté</span>
          </label>

          <button
            type="button"
            className="auth-forgot-link"
            onClick={() =>
              setFeedbackMessage(
                'Les liens d’activation et de récupération sont envoyés exclusivement sur votre adresse e-mail personnelle. Contactez l’administration ELITE en cas de besoin.'
              )
            }
          >
            Mot de passe oublié ?
          </button>
        </div>

        {errorMessage && (
          <div className="auth-banner auth-banner--error" role="alert">
            <p className="auth-banner__text">{errorMessage}</p>
          </div>
        )}

        {feedbackMessage && (
          <div className="auth-banner auth-banner--info" role="status">
            <p className="auth-banner__text">{feedbackMessage}</p>
          </div>
        )}

        <button
          type="submit"
          className="auth-primary-btn"
          disabled={isSubmitting}
        >
          <span>{isSubmitting ? 'Connexion en cours…' : 'Se connecter'}</span>
        </button>

        <p className="auth-switch-text">
          Pas encore membre ?{' '}
          <Link to="/adhesion" className="auth-switch-inline-link">
            Demander une adhésion
          </Link>
        </p>
      </form>

      {import.meta.env.DEV && (
        <details className="auth-dev-drawer">
          <summary className="auth-dev-drawer__summary">
            Comptes locaux de test (développement)
          </summary>
          <div className="auth-demo-profiles__list">
            {DEV_TEST_PROFILES.map((profile) => {
              const isSelected =
                email.trim().toLowerCase() === profile.email.toLowerCase();
              return (
                <button
                  key={profile.email}
                  type="button"
                  className={`auth-demo-profiles__btn ${
                    isSelected ? 'auth-demo-profiles__btn--active' : ''
                  }`}
                  onClick={() => {
                    setEmail(profile.email);
                    setErrorMessage('');
                    setFeedbackMessage('');
                  }}
                >
                  {profile.label}
                </button>
              );
            })}
          </div>
        </details>
      )}
    </AuthSplitShell>
  );
}

export default LoginPage;
