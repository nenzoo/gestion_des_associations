import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import AuthSplitShell from './AuthSplitShell';
import { activateAccountPassword } from '../../services/authService';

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

function ActivateAccountPage() {
  const [searchParams] = useSearchParams();
  const tokenFromUrl = (searchParams.get('token') || '').trim();
  const emailFromUrl = (searchParams.get('email') || '').trim();

  const [email, setEmail] = useState(emailFromUrl);
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmation, setShowConfirmation] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [successMessage, setSuccessMessage] = useState('');

  const hasValidTokenParam = Boolean(tokenFromUrl);

  const handleSubmit = async (event) => {
    event.preventDefault();
    setErrorMessage('');
    setSuccessMessage('');

    const cleanEmail = email.trim().toLowerCase();
    if (!hasValidTokenParam) {
      setErrorMessage(
        'Ce lien d’activation est incomplet ou invalide. Ouvrez le lien complet reçu par e-mail.'
      );
      return;
    }

    if (!cleanEmail) {
      setErrorMessage('Merci de renseigner votre adresse e-mail.');
      return;
    }

    const hasMinLength = password.length >= 12;
    const hasUppercase = /[A-ZÀ-ÖØ-Þ]/.test(password);
    const hasDigit = /\d/.test(password);

    if (!hasMinLength || !hasUppercase || !hasDigit) {
      setErrorMessage('12 caractères minimum, une majuscule et un chiffre.');
      return;
    }

    if (password !== passwordConfirmation) {
      setErrorMessage('Les mots de passe ne correspondent pas.');
      return;
    }

    setIsSubmitting(true);
    const result = await activateAccountPassword({
      email: cleanEmail,
      token: tokenFromUrl,
      password,
      passwordConfirmation,
    });
    setIsSubmitting(false);

    if (!result.ok) {
      setErrorMessage(result.error);
      return;
    }

    setSuccessMessage(result.message);
    setPassword('');
    setPasswordConfirmation('');
  };

  return (
    <AuthSplitShell variant="login" size="sm">
      <div className="auth-panel__header">
        <h1 className="auth-panel__title">Activation du compte</h1>
        <p className="auth-panel__subtitle">
          Définissez votre mot de passe pour accéder à votre espace ELITE.
        </p>
      </div>

      {!hasValidTokenParam && !successMessage && (
        <div className="auth-banner auth-banner--error" role="alert">
          <p className="auth-banner__text">
            Aucun jeton d’activation valide n’a été détecté dans cette adresse.
            Utilisez le lien complet reçu par e-mail.
          </p>
        </div>
      )}

      {successMessage ? (
        <div className="auth-actions-stack">
          <div className="auth-banner auth-banner--info" role="status">
            <p className="auth-banner__text">{successMessage}</p>
          </div>

          <Link to="/connexion" className="auth-primary-btn">
            Se connecter à mon espace
          </Link>
        </div>
      ) : (
        <form className="auth-form" onSubmit={handleSubmit} noValidate>
          <div className="auth-field">
            <label className="auth-field__label" htmlFor="activate-email">
              E-mail *
            </label>
            <div className="auth-input-wrapper">
              <input
                id="activate-email"
                type="email"
                className="auth-input"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="prenom.nom@edu.uiz.ac.ma"
                readOnly={Boolean(emailFromUrl)}
                required
              />
            </div>
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="activate-password">
              Nouveau mot de passe *
            </label>
            <div className="auth-input-wrapper">
              <input
                id="activate-password"
                type={showPassword ? 'text' : 'password'}
                className="auth-input"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder="••••••••••••"
                autoComplete="new-password"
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
            <p className="auth-field__hint">
              12 caractères minimum, une majuscule et un chiffre.
            </p>
          </div>

          <div className="auth-field">
            <label
              className="auth-field__label"
              htmlFor="activate-password-confirmation"
            >
              Confirmer le mot de passe *
            </label>
            <div className="auth-input-wrapper">
              <input
                id="activate-password-confirmation"
                type={showConfirmation ? 'text' : 'password'}
                className="auth-input"
                value={passwordConfirmation}
                onChange={(e) => setPasswordConfirmation(e.target.value)}
                placeholder="••••••••••••"
                autoComplete="new-password"
                required
              />
              <button
                type="button"
                className="auth-password-toggle"
                onClick={() => setShowConfirmation((prev) => !prev)}
                aria-label={
                  showConfirmation
                    ? 'Masquer la confirmation'
                    : 'Afficher la confirmation'
                }
              >
                <EyeToggleIcon visible={showConfirmation} />
              </button>
            </div>
          </div>

          {errorMessage && (
            <div className="auth-banner auth-banner--error" role="alert">
              <p className="auth-banner__text">{errorMessage}</p>
            </div>
          )}

          <button
            type="submit"
            className="auth-primary-btn"
            disabled={isSubmitting || !hasValidTokenParam}
          >
            <span>
              {isSubmitting
                ? 'Activation en cours…'
                : 'Définir mon mot de passe'}
            </span>
          </button>

          <p className="auth-switch-text">
            Compte déjà activé ?{' '}
            <Link to="/connexion" className="auth-switch-inline-link">
              Se connecter
            </Link>
          </p>
        </form>
      )}
    </AuthSplitShell>
  );
}

export default ActivateAccountPage;
