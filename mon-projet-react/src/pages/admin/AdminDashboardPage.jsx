import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import {
  changePresidentApi,
  createInitialPresidentApi,
  deactivateBoardAccountApi,
  fetchBoardAccessList,
  fetchInitialPresidentStatus,
  fetchPresidentCandidates,
  reactivateBoardAccountApi,
} from '../../services/adminApiService';
import sparklesIcon from '../../assets/icons/sparkles.svg';
import './AdminDashboardPage.css';

const INITIAL_PRESIDENT_FORM = {
  prenom: '',
  nom: '',
  email: '',
  telephone: '',
  numero_etudiant: '',
};

function AdminDashboardPage() {
  const navigate = useNavigate();
  const { user, logout } = useAuth();

  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [presidentStatus, setPresidentStatus] = useState({
    initialized: false,
    pendingActivation: false,
    president: null,
  });
  const [boardAccounts, setBoardAccounts] = useState([]);
  const [boardCounts, setBoardCounts] = useState({
    active: 0,
    disabled: 0,
    former: 0,
    total: 0,
  });
  const [reloadKey, setReloadKey] = useState(0);

  // Formulaire de création initiale de la Présidente
  const [formData, setFormData] = useState(INITIAL_PRESIDENT_FORM);
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [isCreating, setIsCreating] = useState(false);

  // Modale de changement de présidence
  const [changePresidentOpen, setChangePresidentOpen] = useState(false);
  const [candidatesLoading, setCandidatesLoading] = useState(false);
  const [presidentCandidates, setPresidentCandidates] = useState([]);
  const [selectedCandidateId, setSelectedCandidateId] = useState('');
  const [changePresidentError, setChangePresidentError] = useState('');
  const [isChangingPresident, setIsChangingPresident] = useState(false);

  // Actions d'accès bureau & modale de confirmation de désactivation
  const [confirmDeactivateAccount, setConfirmDeactivateAccount] =
    useState(null);
  const [actionAccountId, setActionAccountId] = useState(null);
  const [actionError, setActionError] = useState('');
  const [feedbackMessage, setFeedbackMessage] = useState('');
  const [isLoggingOut, setIsLoggingOut] = useState(false);

  useEffect(() => {
    let active = true;
    Promise.all([fetchInitialPresidentStatus(), fetchBoardAccessList()]).then(
      ([presResult, accessResult]) => {
        if (!active) {
          return;
        }
        const errors = [];
        if (presResult.ok) {
          setPresidentStatus({
            initialized: presResult.initialized,
            pendingActivation: presResult.pendingActivation,
            president: presResult.president,
          });
        } else {
          errors.push(
            presResult.error ||
              'Impossible de charger l’état du compte Présidente.'
          );
        }

        if (accessResult.ok) {
          setBoardAccounts(accessResult.accounts);
          setBoardCounts(accessResult.counts);
        } else {
          errors.push(
            accessResult.error ||
              'Impossible de charger les comptes du bureau.'
          );
        }

        setLoadError(errors.join(' '));
        setIsLoading(false);
      }
    );

    return () => {
      active = false;
    };
  }, [reloadKey]);

  const handleFieldChange = (field, value) => {
    setFormData((prev) => ({
      ...prev,
      [field]: value,
    }));
    if (fieldErrors[field]) {
      setFieldErrors((prev) => {
        const next = { ...prev };
        delete next[field];
        return next;
      });
    }
    if (formError) {
      setFormError('');
    }
  };

  const handleCreateInitialPresident = async (event) => {
    event.preventDefault();
    if (isCreating) {
      return;
    }

    setFormError('');
    setFieldErrors({});
    setFeedbackMessage('');
    setIsCreating(true);

    const result = await createInitialPresidentApi(formData);
    setIsCreating(false);

    if (!result.ok) {
      if (result.fieldErrors && Object.keys(result.fieldErrors).length > 0) {
        setFieldErrors(result.fieldErrors);
      }
      setFormError(
        result.error || 'Impossible de créer le compte initial de la Présidente.'
      );
      return;
    }

    setFormData(INITIAL_PRESIDENT_FORM);
    setFeedbackMessage(result.message);
    setPresidentStatus({
      initialized: true,
      pendingActivation: result.pendingActivation,
      president: result.president,
    });
    setReloadKey((k) => k + 1);
  };

  const handleConfirmDeactivate = async () => {
    if (!confirmDeactivateAccount || actionAccountId !== null) {
      return;
    }

    const target = confirmDeactivateAccount;
    setActionError('');
    setFeedbackMessage('');
    setActionAccountId(target.id);

    const result = await deactivateBoardAccountApi(target.id);
    setActionAccountId(null);

    if (!result.ok) {
      setActionError(result.error || 'Impossible de désactiver ce compte.');
      setConfirmDeactivateAccount(null);
      return;
    }

    setConfirmDeactivateAccount(null);
    setFeedbackMessage(result.message);
    setReloadKey((k) => k + 1);
  };

  const handleReactivate = async (account) => {
    if (!account || actionAccountId !== null) {
      return;
    }

    setActionError('');
    setFeedbackMessage('');
    setActionAccountId(account.id);

    const result = await reactivateBoardAccountApi(account.id);
    setActionAccountId(null);

    if (!result.ok) {
      setActionError(result.error || 'Impossible de réactiver ce compte.');
      return;
    }

    setFeedbackMessage(result.message);
    setReloadKey((k) => k + 1);
  };

  const handleOpenChangePresidentModal = async () => {
    setChangePresidentOpen(true);
    setChangePresidentError('');
    setSelectedCandidateId('');
    setCandidatesLoading(true);
    const result = await fetchPresidentCandidates();
    setCandidatesLoading(false);
    if (!result.ok) {
      setPresidentCandidates([]);
      setChangePresidentError(
        result.error ||
          'Impossible de charger la liste des membres éligibles.'
      );
      return;
    }
    setPresidentCandidates(result.candidates);
    if (result.candidates.length > 0) {
      setSelectedCandidateId(String(result.candidates[0].id));
    }
  };

  const handleCloseChangePresidentModal = () => {
    if (isChangingPresident) {
      return;
    }
    setChangePresidentOpen(false);
    setChangePresidentError('');
    setSelectedCandidateId('');
  };

  const handleConfirmChangePresident = async (event) => {
    event.preventDefault();
    if (isChangingPresident) {
      return;
    }
    if (!selectedCandidateId) {
      setChangePresidentError(
        'Veuillez sélectionner un membre étudiant actif.'
      );
      return;
    }

    setChangePresidentError('');
    setFeedbackMessage('');
    setActionError('');
    setIsChangingPresident(true);

    const result = await changePresidentApi(selectedCandidateId);
    setIsChangingPresident(false);

    if (!result.ok) {
      setChangePresidentError(
        result.error || 'Impossible d’effectuer le changement de présidence.'
      );
      return;
    }

    setChangePresidentOpen(false);
    setSelectedCandidateId('');
    setFeedbackMessage(result.message);
    setReloadKey((k) => k + 1);
  };

  const handleLogout = async () => {
    if (isLoggingOut) {
      return;
    }
    setIsLoggingOut(true);
    await logout();
    navigate('/connexion', { replace: true });
  };

  const president = presidentStatus.president;

  return (
    <div className="admin-shell">
      <header className="admin-topbar">
        <div className="admin-topbar__inner">
          <Link to="/admin" className="admin-topbar__brand">
            <span className="admin-topbar__logo-symbol">
              <img
                src={sparklesIcon}
                alt=""
                className="admin-topbar__logo-icon"
              />
            </span>
            <span className="admin-topbar__logo-text">ELITE</span>
            <span className="admin-topbar__badge">Administration</span>
          </Link>

          <div className="admin-topbar__actions">
            {user && (
              <span className="admin-topbar__identity">
                {user.firstName} {user.lastName} · {user.email}
                {user.personalEmail && user.personalEmail !== user.email
                  ? ` (perso : ${user.personalEmail})`
                  : ''}
              </span>
            )}
            <button
              type="button"
              className="admin-logout-btn"
              onClick={handleLogout}
              disabled={isLoggingOut}
            >
              {isLoggingOut ? 'Déconnexion…' : 'Se déconnecter'}
            </button>
          </div>
        </div>
      </header>

      <main className="admin-main">
        <section className="admin-header">
          <p className="admin-header__eyebrow">ADMINISTRATION SYSTÈME</p>
          <h1 className="admin-header__title">
            Initialisation et accès du bureau
          </h1>
          <p className="admin-header__subtitle">
            Créez le compte initial de la Présidente et contrôlez l’état
            d’activation des comptes du bureau (Présidente, Secrétaire,
            Trésorier).
          </p>
        </section>

        {feedbackMessage && (
          <div className="admin-banner admin-banner--success" role="status">
            <span>{feedbackMessage}</span>
            <button
              type="button"
              className="admin-banner__close"
              onClick={() => setFeedbackMessage('')}
              aria-label="Fermer la notification"
            >
              ✕
            </button>
          </div>
        )}

        {(loadError || actionError) && (
          <div className="admin-banner admin-banner--error" role="alert">
            <span>{actionError || loadError}</span>
            <button
              type="button"
              className="admin-banner__close"
              onClick={() => {
                setActionError('');
                setLoadError('');
              }}
              aria-label="Fermer le message d’erreur"
            >
              ✕
            </button>
          </div>
        )}

        {/* Section A : Création initiale de la Présidente */}
        <section
          className="admin-card"
          aria-labelledby="admin-president-section-title"
        >
          <div className="admin-card__head">
            <div>
              <h2
                id="admin-president-section-title"
                className="admin-card__title"
              >
                Compte initial de la Présidente
              </h2>
              <p className="admin-card__desc">
                Un seul compte Présidente initial peut être créé. Un lien
                d’activation sécurisé est envoyé par e-mail pour définir le mot
                de passe.
              </p>
            </div>
            {!isLoading && presidentStatus.initialized && (
              <div className="admin-badges-row">
                {presidentStatus.pendingActivation && (
                  <span className="admin-status-pill admin-status-pill--pending">
                    En attente d’activation
                  </span>
                )}
                {president && (
                  <span
                    className={`admin-status-pill ${
                      president.isActive
                        ? 'admin-status-pill--active'
                        : 'admin-status-pill--disabled'
                    }`}
                  >
                    {president.isActive ? 'Compte actif' : 'Compte désactivé'}
                  </span>
                )}
              </div>
            )}
          </div>

          {isLoading ? (
            <p className="admin-empty" role="status">
              Chargement de l’état d’initialisation…
            </p>
          ) : !presidentStatus.initialized ? (
            <form
              className="admin-form"
              onSubmit={handleCreateInitialPresident}
              noValidate
            >
              <div className="admin-form__grid">
                <div className="admin-form__field">
                  <label
                    htmlFor="admin-pres-prenom"
                    className="admin-form__label"
                  >
                    Prénom *
                  </label>
                  <input
                    id="admin-pres-prenom"
                    type="text"
                    className="admin-form__input"
                    value={formData.prenom}
                    onChange={(e) =>
                      handleFieldChange('prenom', e.target.value)
                    }
                    placeholder="Ex. Emma"
                    required
                  />
                  {fieldErrors.prenom && (
                    <p className="admin-form__error" role="alert">
                      {fieldErrors.prenom}
                    </p>
                  )}
                </div>

                <div className="admin-form__field">
                  <label
                    htmlFor="admin-pres-nom"
                    className="admin-form__label"
                  >
                    Nom *
                  </label>
                  <input
                    id="admin-pres-nom"
                    type="text"
                    className="admin-form__input"
                    value={formData.nom}
                    onChange={(e) => handleFieldChange('nom', e.target.value)}
                    placeholder="Ex. Martin"
                    required
                  />
                  {fieldErrors.nom && (
                    <p className="admin-form__error" role="alert">
                      {fieldErrors.nom}
                    </p>
                  )}
                </div>

                <div className="admin-form__field admin-form__field--full">
                  <label
                    htmlFor="admin-pres-email"
                    className="admin-form__label"
                  >
                    Adresse e-mail personnelle *
                  </label>
                  <input
                    id="admin-pres-email"
                    type="email"
                    className="admin-form__input"
                    value={formData.email}
                    onChange={(e) => handleFieldChange('email', e.target.value)}
                    placeholder="Ex. prenom.nom@edu.uiz.ac.ma"
                    required
                  />
                  {fieldErrors.email && (
                    <p className="admin-form__error" role="alert">
                      {fieldErrors.email}
                    </p>
                  )}
                </div>

                <div className="admin-form__field">
                  <label
                    htmlFor="admin-pres-telephone"
                    className="admin-form__label"
                  >
                    Téléphone (optionnel)
                  </label>
                  <input
                    id="admin-pres-telephone"
                    type="tel"
                    className="admin-form__input"
                    value={formData.telephone}
                    onChange={(e) =>
                      handleFieldChange('telephone', e.target.value)
                    }
                    placeholder="Ex. 06 12 34 56 78"
                  />
                  {fieldErrors.telephone && (
                    <p className="admin-form__error" role="alert">
                      {fieldErrors.telephone}
                    </p>
                  )}
                </div>

                <div className="admin-form__field">
                  <label
                    htmlFor="admin-pres-numero"
                    className="admin-form__label"
                  >
                    Numéro étudiant (optionnel)
                  </label>
                  <input
                    id="admin-pres-numero"
                    type="text"
                    className="admin-form__input"
                    value={formData.numero_etudiant}
                    onChange={(e) =>
                      handleFieldChange('numero_etudiant', e.target.value)
                    }
                    placeholder="Ex. 22510101"
                  />
                  {fieldErrors.numero_etudiant && (
                    <p className="admin-form__error" role="alert">
                      {fieldErrors.numero_etudiant}
                    </p>
                  )}
                </div>
              </div>

              {formError && (
                <p className="admin-form__error" role="alert">
                  {formError}
                </p>
              )}

              <div className="admin-form__footer">
                <p className="admin-form__note">
                  Rôle attribué automatiquement : <strong>Présidente</strong> ·
                  Identifiant de connexion : <strong>president@uiz.ma</strong>{' '}
                  (lien d’activation envoyé à l’adresse personnelle).
                </p>
                <button
                  type="submit"
                  className="admin-btn admin-btn--primary"
                  disabled={isCreating}
                >
                  {isCreating
                    ? 'Création en cours…'
                    : 'Créer le compte Présidente'}
                </button>
              </div>
            </form>
          ) : (
            <>
              {presidentStatus.pendingActivation && (
                <div
                  className="admin-banner admin-banner--pending"
                  role="status"
                >
                  <span>
                    Compte créé et en attente d’activation. La Présidente doit
                    utiliser le lien reçu par e-mail pour définir son mot de
                    passe.
                  </span>
                </div>
              )}

              {president && (
                <>
                  <div className="admin-president-summary">
                    <div className="admin-president-summary__item">
                      <span className="admin-president-summary__label">
                        Identité
                      </span>
                      <span className="admin-president-summary__value">
                        {president.fullName}
                      </span>
                    </div>
                    <div className="admin-president-summary__item">
                      <span className="admin-president-summary__label">
                        Identifiant de connexion (institutionnel)
                      </span>
                      <span className="admin-president-summary__value">
                        {president.email}
                      </span>
                    </div>
                    <div className="admin-president-summary__item">
                      <span className="admin-president-summary__label">
                        E-mail personnel
                      </span>
                      <span className="admin-president-summary__value">
                        {president.personalEmail || 'Non renseigné'}
                      </span>
                    </div>
                    <div className="admin-president-summary__item">
                      <span className="admin-president-summary__label">
                        Rôle
                      </span>
                      <span className="admin-president-summary__value">
                        {president.roleLabel}
                      </span>
                    </div>
                    <div className="admin-president-summary__item">
                      <span className="admin-president-summary__label">
                        État
                      </span>
                      <span className="admin-president-summary__value">
                        {presidentStatus.pendingActivation
                          ? 'En attente d’activation'
                          : president.isFormerPresident
                          ? 'Mandat terminé'
                          : president.isActive
                          ? 'Actif'
                          : 'Désactivé'}
                      </span>
                    </div>
                  </div>

                  <div className="admin-form__footer">
                    <p className="admin-form__note">
                      Pour transférer la présidence, sélectionnez un membre
                      étudiant actif déjà activé. L’ancienne présidente perdra
                      définitivement son accès administratif tout en conservant
                      son historique.
                    </p>
                    <button
                      type="button"
                      className="admin-btn admin-btn--primary"
                      onClick={handleOpenChangePresidentModal}
                      disabled={actionAccountId !== null || isChangingPresident}
                    >
                      Changer de présidente
                    </button>
                  </div>
                </>
              )}
            </>
          )}
        </section>

        {/* Section B : Gestion des accès du bureau */}
        <section
          className="admin-card"
          aria-labelledby="admin-access-section-title"
        >
          <div className="admin-card__head">
            <div>
              <h2 id="admin-access-section-title" className="admin-card__title">
                Gestion des accès du bureau
              </h2>
              <p className="admin-card__desc">
                Désactivez ou réactivez les accès des comptes Présidente,
                Secrétaire et Trésorier sans modifier leur rôle ni l’historique
                associatif.
              </p>
            </div>
            {!isLoading && (
              <span className="admin-topbar__badge">
                {boardCounts.active} actif{boardCounts.active > 1 ? 's' : ''} ·{' '}
                {boardCounts.disabled} désactivé
                {boardCounts.disabled > 1 ? 's' : ''}
                {boardCounts.former > 0
                  ? ` · ${boardCounts.former} mandat${boardCounts.former > 1 ? 's' : ''} terminé${boardCounts.former > 1 ? 's' : ''}`
                  : ''}
              </span>
            )}
          </div>

          {isLoading ? (
            <p className="admin-empty" role="status">
              Chargement des comptes du bureau…
            </p>
          ) : boardAccounts.length === 0 ? (
            <p className="admin-empty">
              Aucun compte du bureau n’est encore enregistré.
            </p>
          ) : (
            <div className="admin-access-list">
              {boardAccounts.map((account) => {
                const isBusy = actionAccountId === account.id;
                return (
                  <article key={account.id} className="admin-access-row">
                    <div className="admin-access-row__info">
                      <h3 className="admin-access-row__name">
                        {account.fullName}
                      </h3>
                      <p className="admin-access-row__meta">
                        {account.roleLabel} · Connexion :{' '}
                        <strong>{account.email}</strong>
                      </p>
                      {account.personalEmail &&
                        account.personalEmail !== account.email && (
                          <p className="admin-access-row__meta">
                            E-mail personnel : {account.personalEmail}
                          </p>
                        )}
                    </div>

                    <div className="admin-access-row__controls">
                      {account.pendingActivation && (
                        <span className="admin-status-pill admin-status-pill--pending">
                          En attente d’activation
                        </span>
                      )}
                      {account.isFormerPresident ? (
                        <>
                          <span className="admin-status-pill admin-status-pill--former">
                            Mandat terminé
                          </span>
                          <span className="admin-access-row__meta">
                            Non réactivable
                          </span>
                        </>
                      ) : (
                        <>
                          <span
                            className={`admin-status-pill ${
                              account.isActive
                                ? 'admin-status-pill--active'
                                : 'admin-status-pill--disabled'
                            }`}
                          >
                            {account.isActive ? 'Actif' : 'Désactivé'}
                          </span>

                          {account.isActive ? (
                            <button
                              type="button"
                              className="admin-btn admin-btn--danger"
                              disabled={actionAccountId !== null}
                              onClick={() =>
                                setConfirmDeactivateAccount(account)
                              }
                            >
                              {isBusy ? 'Traitement…' : 'Désactiver'}
                            </button>
                          ) : (
                            <button
                              type="button"
                              className="admin-btn admin-btn--success"
                              disabled={actionAccountId !== null}
                              onClick={() => handleReactivate(account)}
                            >
                              {isBusy ? 'Traitement…' : 'Réactiver'}
                            </button>
                          )}
                        </>
                      )}
                    </div>
                  </article>
                );
              })}
            </div>
          )}
        </section>
      </main>

      {/* Modale de changement de présidence */}
      {changePresidentOpen && (
        <div
          className="admin-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="admin-change-president-modal-title"
        >
          <form
            className="admin-modal"
            onSubmit={handleConfirmChangePresident}
            noValidate
          >
            <h2
              id="admin-change-president-modal-title"
              className="admin-modal__title"
            >
              Changer de présidente ?
            </h2>
            {president && (
              <p className="admin-modal__identity">
                Présidente actuelle : {president.fullName} ({president.email})
              </p>
            )}
            <p className="admin-modal__desc">
              L’ancienne présidente perdra définitivement son accès
              administratif (fin de mandat). Son compte et son historique seront
              conservés. Le secrétaire et le trésorier ne sont pas modifiés.
            </p>

            {candidatesLoading ? (
              <p className="admin-empty" role="status">
                Chargement des membres éligibles…
              </p>
            ) : presidentCandidates.length === 0 ? (
              <p className="admin-empty">
                Aucun membre étudiant actif et activé n’est disponible pour
                reprendre la présidence.
              </p>
            ) : (
              <div className="admin-form__field">
                <label
                  htmlFor="admin-new-president-select"
                  className="admin-form__label"
                >
                  Nouvelle présidente (membre étudiant actif) *
                </label>
                <select
                  id="admin-new-president-select"
                  className="admin-form__input"
                  value={selectedCandidateId}
                  onChange={(e) => {
                    setSelectedCandidateId(e.target.value);
                    if (changePresidentError) {
                      setChangePresidentError('');
                    }
                  }}
                  required
                >
                  {presidentCandidates.map((cand) => (
                    <option key={cand.id} value={String(cand.id)}>
                      {cand.fullName} · {cand.email}
                      {cand.studentNumber ? ` (${cand.studentNumber})` : ''}
                    </option>
                  ))}
                </select>
              </div>
            )}

            {changePresidentError && (
              <p className="admin-form__error" role="alert">
                {changePresidentError}
              </p>
            )}

            <div className="admin-modal__actions">
              <button
                type="button"
                className="admin-btn admin-btn--outline"
                disabled={isChangingPresident}
                onClick={handleCloseChangePresidentModal}
              >
                Annuler
              </button>
              <button
                type="submit"
                className="admin-btn admin-btn--danger-solid"
                disabled={
                  isChangingPresident ||
                  candidatesLoading ||
                  presidentCandidates.length === 0
                }
              >
                {isChangingPresident
                  ? 'Transfert en cours…'
                  : 'Confirmer le changement'}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Modale de confirmation avant désactivation */}
      {confirmDeactivateAccount && (
        <div
          className="admin-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="admin-deactivate-modal-title"
        >
          <div className="admin-modal">
            <h2 id="admin-deactivate-modal-title" className="admin-modal__title">
              Désactiver ce compte du bureau ?
            </h2>
            <p className="admin-modal__identity">
              {confirmDeactivateAccount.fullName} ·{' '}
              {confirmDeactivateAccount.roleLabel}
            </p>
            <p className="admin-modal__desc">
              Les sessions actives de ce compte seront immédiatement invalidées
              et toute nouvelle connexion sera bloquée jusqu’à sa réactivation.
              Son rôle et ses données seront conservés.
            </p>

            <div className="admin-modal__actions">
              <button
                type="button"
                className="admin-btn admin-btn--outline"
                disabled={actionAccountId !== null}
                onClick={() => setConfirmDeactivateAccount(null)}
              >
                Annuler
              </button>
              <button
                type="button"
                className="admin-btn admin-btn--danger-solid"
                disabled={actionAccountId !== null}
                onClick={handleConfirmDeactivate}
              >
                {actionAccountId !== null
                  ? 'Désactivation…'
                  : 'Confirmer la désactivation'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

export default AdminDashboardPage;
