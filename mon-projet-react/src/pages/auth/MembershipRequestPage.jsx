import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import AuthSplitShell from './AuthSplitShell';
import {
  getInitialMembershipForm,
  submitMembershipRequest,
} from '../../services/authService';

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

function MembershipRequestPage() {
  const navigate = useNavigate();
  const initialForm = getInitialMembershipForm();

  const [formData, setFormData] = useState(initialForm);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');

  const handleChange = (field) => (event) => {
    const value =
      event.target.type === 'checkbox'
        ? event.target.checked
        : event.target.value;
    setFormData((prev) => ({
      ...prev,
      [field]: value,
    }));
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    setErrorMessage('');

    const cleanEmail = formData.email.trim();
    const cleanStudentNumber = formData.studentNumber.trim();

    if (
      !formData.lastName.trim() ||
      !formData.firstName.trim() ||
      !cleanEmail ||
      !cleanStudentNumber
    ) {
      setErrorMessage('Merci de renseigner tous les champs obligatoires (*).');
      return;
    }

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailPattern.test(cleanEmail)) {
      setErrorMessage('Merci de saisir une adresse e-mail valide.');
      return;
    }

    if (!/^\d{8}$/.test(cleanStudentNumber)) {
      setErrorMessage(
        'Le numéro étudiant doit contenir exactement 8 chiffres.'
      );
      return;
    }

    if (!formData.acceptedTerms) {
      setErrorMessage(
        'Merci d’accepter les statuts de l’association et la politique de confidentialité.'
      );
      return;
    }

    setIsSubmitting(true);
    const result = await submitMembershipRequest(formData);
    setIsSubmitting(false);

    if (!result.ok) {
      setErrorMessage(
        result.error || 'Impossible d’enregistrer ta demande d’adhésion.'
      );
      return;
    }

    navigate('/adhesion/envoyee', {
      state: {
        request: result.request,
        requestId: result.request.id,
        email: result.request.email,
        status: result.request.status,
      },
    });
  };

  return (
    <AuthSplitShell variant="membership" size="md">
      <div className="auth-panel__header">
        <h1 className="auth-panel__title">Demande d’adhésion</h1>
        <p className="auth-panel__subtitle">
          Rejoignez ELITE au Centre d’Excellence IT d’Agadir. Le bureau vérifie
          votre statut étudiant sous 48 h.
        </p>
      </div>

      <form className="auth-form" onSubmit={handleSubmit} noValidate>
        <div className="auth-row-2">
          <div className="auth-field">
            <label className="auth-field__label" htmlFor="req-lastname">
              Nom *
            </label>
            <div className="auth-input-wrapper">
              <input
                id="req-lastname"
                type="text"
                className="auth-input"
                value={formData.lastName}
                onChange={handleChange('lastName')}
                placeholder="Bennani"
                autoComplete="family-name"
                required
              />
            </div>
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="req-firstname">
              Prénom *
            </label>
            <div className="auth-input-wrapper">
              <input
                id="req-firstname"
                type="text"
                className="auth-input"
                value={formData.firstName}
                onChange={handleChange('firstName')}
                placeholder="Salma"
                autoComplete="given-name"
                required
              />
            </div>
          </div>
        </div>

        <div className="auth-field">
          <label className="auth-field__label" htmlFor="req-email">
            E-mail universitaire *
          </label>
          <div className="auth-input-wrapper">
            <input
              id="req-email"
              type="email"
              className="auth-input"
              value={formData.email}
              onChange={handleChange('email')}
              placeholder="prenom.nom@edu.uiz.ac.ma"
              autoComplete="email"
              required
            />
          </div>
          <p className="auth-field__hint">
            Votre lien d’activation de compte sera envoyé à cette adresse après
            validation.
          </p>
        </div>

        <div className="auth-field">
          <label className="auth-field__label" htmlFor="req-student-number">
            Numéro étudiant *
          </label>
          <div className="auth-input-wrapper">
            <input
              id="req-student-number"
              type="text"
              inputMode="numeric"
              className="auth-input"
              value={formData.studentNumber}
              onChange={handleChange('studentNumber')}
              placeholder="22610482"
              required
            />
          </div>
          <p className="auth-field__hint">
            8 chiffres · Présent sur votre carte étudiante.
          </p>
        </div>

        <label className="auth-checkbox-label" htmlFor="req-consent">
          <input
            id="req-consent"
            type="checkbox"
            className="auth-checkbox-input"
            checked={formData.acceptedTerms}
            onChange={handleChange('acceptedTerms')}
          />
          <span
            className={`auth-checkbox-box ${
              formData.acceptedTerms ? 'auth-checkbox-box--checked' : ''
            }`}
          >
            {formData.acceptedTerms && <CheckMarkIcon />}
          </span>
          <span className="auth-checkbox-text">
            J’accepte les statuts d’ELITE et la politique de confidentialité.
            Mes données servent uniquement à la gestion de mon adhésion.
          </span>
        </label>

        <div className="auth-banner auth-banner--info">
          <p className="auth-banner__text">
            Cotisation annuelle : <strong>10 DH</strong>. Les modalités de
            règlement sont communiquées après acceptation de votre demande.
          </p>
        </div>

        {errorMessage && (
          <div className="auth-banner auth-banner--error" role="alert">
            <p className="auth-banner__text">{errorMessage}</p>
          </div>
        )}

        <button
          type="submit"
          className="auth-primary-btn"
          disabled={isSubmitting}
        >
          <span>
            {isSubmitting ? 'Envoi en cours…' : 'Envoyer ma demande'}
          </span>
        </button>

        <p className="auth-switch-text">
          Déjà membre ?{' '}
          <Link to="/connexion" className="auth-switch-inline-link">
            Se connecter
          </Link>
        </p>
      </form>
    </AuthSplitShell>
  );
}

export default MembershipRequestPage;
