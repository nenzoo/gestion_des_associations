import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import AuthSplitShell from './AuthSplitShell';
import { MEMBERSHIP_STATUS, ROLES } from '../../data/authMockData';
import { useAuth } from '../../context/AuthContext';
import { getInitialLoginForm } from '../../services/authService';
import logInIcon from '../../assets/icons/log-in.svg';
import eyeOffIcon from '../../assets/icons/eye-off.svg';
import checkIcon from '../../assets/icons/check.svg';
import arrowRightIcon from '../../assets/icons/arrow-right.svg';
import circleCheckGreenIcon from '../../assets/icons/circle-check-green.svg';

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
    label: 'Emma Martin (Présidente · president@uiz.ma)',
    email: 'president@uiz.ma',
  },
  {
    label: 'Léa Moreau (Secrétaire · secretaire@uiz.ma)',
    email: 'secretaire@uiz.ma',
  },
  {
    label: 'Adam Benali (Trésorier · tresorier@uiz.ma)',
    email: 'tresorier@uiz.ma',
  },
  {
    label: 'Admin système (admin@uiz.ma)',
    email: 'admin@uiz.ma',
  },
];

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
    <AuthSplitShell>
      {/* Présentation du formulaire (2:58422 & 2:58459) */}
      <div className="auth-intro">
        <div className="auth-intro__badge-icon">
          <img src={logInIcon} alt="" className="auth-intro__icon" />
        </div>
        <h2 className="auth-intro__title">Heureux de te revoir.</h2>
        <p className="auth-intro__subtitle">
          Connecte-toi à ton espace ELITE, le point de départ de ta vie
          associative.
        </p>
      </div>

      {/* Sélecteur de profils de développement local uniquement */}
      {import.meta.env.DEV && (
        <div className="auth-demo-profiles">
          <span className="auth-demo-profiles__title">
            COMPTES LOCAUX DE TEST (DÉVELOPPEMENT)
          </span>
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
        </div>
      )}

      <form className="auth-form" onSubmit={handleSubmit} noValidate>
        {/* Champ · E-mail universitaire (2:58427 & 2:58464) */}
        <div className="auth-field">
          <label className="auth-field__label" htmlFor="login-email">
            E-mail de connexion
          </label>
          <div
            className={`auth-input-wrapper auth-input-wrapper--active ${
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
              required
            />
          </div>
          <p className="auth-field__hint">
            Étudiants : adresse personnelle · Responsables ELITE : adresse
            institutionnelle (@uiz.ma).
          </p>
        </div>

        {/* Champ · Mot de passe (2:58431 & 2:58468) */}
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
              <img
                src={eyeOffIcon}
                alt=""
                className="auth-password-toggle__icon"
              />
            </button>
          </div>
        </div>

        {/* Options de connexion (2:58436 & 2:58473) */}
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
              {rememberMe && (
                <img src={checkIcon} alt="" className="auth-checkbox-icon" />
              )}
            </span>
            <span className="auth-checkbox-text">
              Rester connecté sur cet appareil
            </span>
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
          <p className="auth-field__error" role="alert">
            {errorMessage}
          </p>
        )}

        {feedbackMessage && (
          <div className="auth-banner auth-banner--success" role="status">
            <img
              src={circleCheckGreenIcon}
              alt=""
              className="auth-banner__icon"
            />
            <p className="auth-banner__text">{feedbackMessage}</p>
          </div>
        )}

        {/* Bouton · Se connecter (2:58442 & 2:58479) */}
        <button
          type="submit"
          className="auth-primary-btn"
          disabled={isSubmitting}
        >
          <img src={arrowRightIcon} alt="" className="auth-primary-btn__icon" />
          <span>{isSubmitting ? 'Connexion en cours…' : 'Se connecter'}</span>
        </button>

        {/* Liens bas de carte (2:58445 & 2:58446) */}
        <p className="auth-Switch-text">
          Pas encore membre ?{' '}
          <Link to="/adhesion" className="auth-switch-inline-link">
            Adhérer à l’association
          </Link>
        </p>

        <p className="auth-meta-note">
          Connexion sécurisée · Ton rôle détermine ton espace.
        </p>
      </form>
    </AuthSplitShell>
  );
}

export default LoginPage;
