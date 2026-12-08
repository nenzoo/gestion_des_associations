import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import AuthSplitShell from './AuthSplitShell';
import { activateAccountPassword } from '../../services/authService';
import lockKeyholeIcon from '../../assets/icons/lock-keyhole.svg';
import eyeOffIcon from '../../assets/icons/eye-off.svg';
import arrowRightIcon from '../../assets/icons/arrow-right.svg';
import circleCheckGreenIcon from '../../assets/icons/circle-check-green.svg';
import infoIcon from '../../assets/icons/info.svg';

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
        'Ce lien d’activation est incomplet ou invalide. Ouvre le lien complet reçu par e-mail.'
      );
      return;
    }

    if (!cleanEmail) {
      setErrorMessage('Merci de renseigner ton adresse e-mail universitaire.');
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
    <AuthSplitShell>
      <div className="auth-intro">
        <div className="auth-intro__badge-icon">
          <img src={lockKeyholeIcon} alt="" className="auth-intro__icon" />
        </div>
        <h2 className="auth-intro__title">Active ton compte membre.</h2>
        <p className="auth-intro__subtitle">
          Définis ton mot de passe personnel pour accéder à ton espace Agora et
          t’inscrire aux événements.
        </p>
      </div>

      {!hasValidTokenParam && !successMessage && (
        <div className="auth-banner auth-banner--error" role="alert">
          <img src={infoIcon} alt="" className="auth-banner__icon" />
          <p className="auth-banner__text">
            Aucun jeton d’activation valide n’a été détecté dans cette adresse.
            Utilise le lien complet reçu après acceptation de ton adhésion.
          </p>
        </div>
      )}

      {successMessage ? (
        <>
          <div className="auth-banner auth-banner--success" role="status">
            <img
              src={circleCheckGreenIcon}
              alt=""
              className="auth-banner__icon"
            />
            <p className="auth-banner__text">{successMessage}</p>
          </div>

          <Link to="/connexion" className="auth-primary-btn">
            <img
              src={arrowRightIcon}
              alt=""
              className="auth-primary-btn__icon"
            />
            <span>Se connecter à mon espace</span>
          </Link>
        </>
      ) : (
        <form className="auth-form" onSubmit={handleSubmit} noValidate>
          <div className="auth-field">
            <label className="auth-field__label" htmlFor="activate-email">
              E-mail universitaire *
            </label>
            <div className="auth-input-wrapper">
              <input
                id="activate-email"
                type="email"
                className="auth-input"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="prenom.nom@univ-lyon2.fr"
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
                <img
                  src={eyeOffIcon}
                  alt=""
                  className="auth-password-toggle__icon"
                />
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
                <img
                  src={eyeOffIcon}
                  alt=""
                  className="auth-password-toggle__icon"
                />
              </button>
            </div>
          </div>

          {errorMessage && (
            <p className="auth-field__error" role="alert">
              {errorMessage}
            </p>
          )}

          <button
            type="submit"
            className="auth-primary-btn"
            disabled={isSubmitting || !hasValidTokenParam}
          >
            <img
              src={arrowRightIcon}
              alt=""
              className="auth-primary-btn__icon"
            />
            <span>
              {isSubmitting
                ? 'Activation en cours…'
                : 'Définir mon mot de passe'}
            </span>
          </button>

          <p className="auth-Switch-text">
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
