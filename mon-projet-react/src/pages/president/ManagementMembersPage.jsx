import { useEffect, useState } from 'react';
import { ROLES } from '../../data/authMockData';
import { useAuth } from '../../context/AuthContext';
import {
  DASHBOARD_REFERENCE_METRICS,
  MEMBER_BADGE_STATUS,
} from '../../data/managementMockData';
import {
  fetchAssociationMembers,
  revokeAssociationMemberApi,
  reactivateAssociationMemberApi,
  buildMembersCsv,
} from '../../services/membershipApiService';
import {
  assignBureauRoleApi,
  fetchBureauOverview,
} from '../../services/bureauApiService';
import downloadIcon from '../../assets/icons/download.svg';
import './ManagementPages.css';

function SearchFieldIcon() {
  return (
    <svg
      width="17"
      height="17"
      viewBox="0 0 17 17"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M14.875 14.875L11.7938 11.7938M13.4583 7.79167C13.4583 10.9213 10.9213 13.4583 7.79167 13.4583C4.66205 13.4583 2.125 10.9213 2.125 7.79167C2.125 4.66205 4.66205 2.125 7.79167 2.125C10.9213 2.125 13.4583 4.66205 13.4583 7.79167Z"
        stroke="currentColor"
        strokeWidth="1.7"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function TriangleAlertModalIcon() {
  return (
    <svg
      width="23"
      height="23"
      viewBox="0 0 24 24"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M12 9V13M12 17H12.01M10.29 3.86L1.82 18C1.64537 18.3024 1.55296 18.6453 1.55199 18.9945C1.55101 19.3437 1.64149 19.6871 1.81442 19.9905C1.98736 20.2939 2.23672 20.5467 2.53771 20.7239C2.83869 20.901 3.18082 20.9962 3.53 21H20.47C20.8192 20.9962 21.1613 20.901 21.4623 20.7239C21.7633 20.5467 22.0126 20.2939 22.1856 19.9905C22.3585 19.6871 22.449 19.3437 22.448 18.9945C22.447 18.6453 22.3546 18.3024 22.18 18L13.71 3.86C13.5317 3.56611 13.2807 3.32312 12.9812 3.15448C12.6817 2.98585 12.3437 2.89725 12 2.89725C11.6563 2.89725 11.3183 2.98585 11.0188 3.15448C10.7193 3.32312 10.4683 3.56611 10.29 3.86Z"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function CloseModalIcon() {
  return (
    <svg
      width="18"
      height="18"
      viewBox="0 0 18 18"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M13.5 4.5L4.5 13.5M4.5 4.5L13.5 13.5"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function getMemberDisplayStatus(member) {
  if (member.isFormerPresident) {
    return {
      label: 'Ancien président',
      className: 'management-status-badge management-status-badge--former',
      actionNote: 'Mandat terminé',
    };
  }
  if (member.isBoardAccount && member.compteActif === false) {
    return {
      label: 'Compte désactivé',
      className: 'management-status-badge management-status-badge--refused',
      actionNote: 'Compte du bureau (désactivé)',
    };
  }
  if (member.badgeLabel === MEMBER_BADGE_STATUS.REVOQUEE) {
    return {
      label: MEMBER_BADGE_STATUS.REVOQUEE,
      className: 'management-status-badge management-status-badge--refused',
      actionNote: '',
    };
  }
  return {
    label: member.badgeLabel || MEMBER_BADGE_STATUS.ACTIVE,
    className: 'management-status-badge management-status-badge--accepted',
    actionNote: member.isBoardAccount ? 'Compte du bureau' : '',
  };
}

function formatMembersPaginationInfo({
  visibleCount,
  statusFilter,
  searchQuery,
  activeCount,
  revokedCount,
  totalDirectoryCount,
}) {
  if (searchQuery.trim()) {
    return visibleCount <= 1
      ? `${visibleCount} membre trouvé`
      : `${visibleCount} membres trouvés`;
  }
  if (statusFilter === MEMBER_BADGE_STATUS.ACTIVE) {
    return visibleCount === 0
      ? `0 sur ${activeCount} membres actifs`
      : `1–${visibleCount} sur ${activeCount} membres actifs`;
  }
  if (statusFilter === MEMBER_BADGE_STATUS.REVOQUEE) {
    return visibleCount <= 1
      ? `${visibleCount} sur ${revokedCount} membre révoqué`
      : `1–${visibleCount} sur ${revokedCount} membres révoqués`;
  }
  return visibleCount === 0
    ? `0 sur ${totalDirectoryCount} membres`
    : `1–${visibleCount} sur ${totalDirectoryCount} membres`;
}

function ManagementMembersPage() {
  const { user } = useAuth();
  const isPresident =
    user?.role === ROLES.PRESIDENT || user?.roleCode === 'PRESIDENT';

  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('ALL');
  const [reloadKey, setReloadKey] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [view, setView] = useState({
    members: [],
    activeCount: 0,
    revokedCount: 0,
    totalDirectoryCount: 0,
    academicYearLabel: DASHBOARD_REFERENCE_METRICS.academicYearLabel,
  });

  // Gestion du bureau (strictement réservée à la Présidente)
  const [bureauState, setBureauState] = useState({
    loading: true,
    error: '',
    secretaire: null,
    tresorier: null,
    institutionalEmails: {},
    candidats: [],
  });
  const [bureauModalRole, setBureauModalRole] = useState(null); // 'SECRETAIRE' | 'TRESORIER' | null
  const [selectedBureauCandidateId, setSelectedBureauCandidateId] =
    useState('');
  const [bureauModalError, setBureauModalError] = useState('');
  const [isAssigningBureau, setIsAssigningBureau] = useState(false);

  // État du dialogue de révocation (Figma 2:62015)
  const [revokeModalMember, setRevokeModalMember] = useState(null);
  const [revocationReason, setRevocationReason] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [modalError, setModalError] = useState('');
  const [feedbackMessage, setFeedbackMessage] = useState('');

  useEffect(() => {
    if (!isPresident) {
      return undefined;
    }
    let active = true;
    fetchBureauOverview().then((res) => {
      if (!active) {
        return;
      }
      if (!res.ok) {
        setBureauState((prev) => ({
          ...prev,
          loading: false,
          error:
            res.error || 'Impossible de charger la gestion du bureau.',
        }));
        return;
      }
      setBureauState({
        loading: false,
        error: '',
        secretaire: res.secretaire,
        tresorier: res.tresorier,
        institutionalEmails: res.institutionalEmails || {},
        candidats: res.candidats,
      });
    });

    return () => {
      active = false;
    };
  }, [isPresident, reloadKey]);

  useEffect(() => {
    let active = true;

    fetchAssociationMembers({
      search: searchQuery,
      statusFilter,
    }).then((result) => {
      if (!active) {
        return;
      }
      if (!result.ok) {
        setLoadError(
          result.error || 'Impossible de charger l’annuaire des membres.'
        );
        setIsLoading(false);
        return;
      }
      setLoadError('');
      setView({
        members: result.members,
        activeCount: result.activeCount,
        revokedCount: result.revokedCount,
        totalDirectoryCount: result.totalDirectoryCount,
        academicYearLabel: DASHBOARD_REFERENCE_METRICS.academicYearLabel,
      });
      setIsLoading(false);
    });

    return () => {
      active = false;
    };
  }, [searchQuery, statusFilter, reloadKey]);

  const handleExportCsv = () => {
    const csvContent = buildMembersCsv(view.members);
    if (!csvContent) {
      return;
    }
    const filename = 'elite-membres-2026-2027.csv';
    const blob = new Blob([csvContent], {
      type: 'text/csv;charset=utf-8;',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.setAttribute('download', filename);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
    const linesCount = Math.max(0, csvContent.trim().split('\n').length - 1);
    setFeedbackMessage(
      `Liste exportée (${filename} · ${linesCount} membres).`
    );
  };

  const handleOpenRevokeModal = (member) => {
    setModalError('');
    setRevocationReason('');
    setRevokeModalMember(member);
  };

  const handleCloseRevokeModal = () => {
    setRevokeModalMember(null);
    setRevocationReason('');
    setModalError('');
  };

  const handleConfirmRevoke = async (event) => {
    event.preventDefault();
    if (!revokeModalMember || isSubmitting) {
      return;
    }
    setIsSubmitting(true);
    setModalError('');
    const result = await revokeAssociationMemberApi(
      revokeModalMember.apiId ?? revokeModalMember.id,
      revocationReason
    );
    setIsSubmitting(false);

    if (!result.ok) {
      setModalError(
        result.error || 'Le motif de la révocation est obligatoire.'
      );
      return;
    }
    setFeedbackMessage(result.message);
    setRevokeModalMember(null);
    setRevocationReason('');
    setModalError('');
    window.dispatchEvent(new Event('clubmanager:management-updated'));
    setReloadKey((k) => k + 1);
  };

  const handleReactivateMember = async (member) => {
    if (isSubmitting) {
      return;
    }
    setIsSubmitting(true);
    setLoadError('');
    const result = await reactivateAssociationMemberApi(
      member.apiId ?? member.id
    );
    setIsSubmitting(false);
    if (!result.ok) {
      setLoadError(result.error || 'Impossible de réactiver ce membre.');
      return;
    }
    setFeedbackMessage(result.message);
    window.dispatchEvent(new Event('clubmanager:management-updated'));
    setReloadKey((k) => k + 1);
  };

  const handleOpenBureauModal = (roleCode) => {
    setBureauModalRole(roleCode);
    setBureauModalError('');
    if (bureauState.candidats.length > 0) {
      const firstCand = bureauState.candidats[0];
      setSelectedBureauCandidateId(String(firstCand.apiId ?? firstCand.id));
    } else {
      setSelectedBureauCandidateId('');
    }
  };

  const handleCloseBureauModal = () => {
    if (isAssigningBureau) {
      return;
    }
    setBureauModalRole(null);
    setSelectedBureauCandidateId('');
    setBureauModalError('');
  };

  const handleConfirmBureauAssign = async (event) => {
    event.preventDefault();
    if (!bureauModalRole || isAssigningBureau) {
      return;
    }
    if (!selectedBureauCandidateId) {
      setBureauModalError('Veuillez sélectionner un membre étudiant actif.');
      return;
    }

    setIsAssigningBureau(true);
    setBureauModalError('');
    setFeedbackMessage('');

    const result = await assignBureauRoleApi({
      role: bureauModalRole,
      utilisateurId: selectedBureauCandidateId,
    });
    setIsAssigningBureau(false);

    if (!result.ok) {
      setBureauModalError(
        result.error || 'Impossible de mettre à jour ce poste du bureau.'
      );
      return;
    }

    setBureauModalRole(null);
    setSelectedBureauCandidateId('');
    setFeedbackMessage(result.message);
    window.dispatchEvent(new Event('clubmanager:management-updated'));
    setReloadKey((k) => k + 1);
  };

  const bureauModalRoleLabel =
    bureauModalRole === 'SECRETAIRE' ? 'Secrétaire' : 'Trésorier';
  const bureauModalCurrentHolder =
    bureauModalRole === 'SECRETAIRE'
      ? bureauState.secretaire
      : bureauModalRole === 'TRESORIER'
      ? bureauState.tresorier
      : null;

  return (
    <>
      {/* 1. En-tête de page avec bouton Exporter la liste (2:60094 Bureau / 2:60204 Mobile) */}
      <div className="management-page-header" data-node-id="2:60094">
        <p className="management-page-header__eyebrow" data-node-id="2:60095">
          ANNUAIRE DES MEMBRES
        </p>

        <div className="management-page-header__row" data-node-id="2:60096">
          <div className="management-page-header__intro" data-node-id="2:60097">
            <h1
              className="management-page-header__title"
              data-node-id="2:60098"
            >
              Une communauté qui grandit.
            </h1>
            <p
              className="management-page-header__subtitle"
              data-node-id="2:60099"
            >
              {view.activeCount} membres actifs · {view.academicYearLabel}
            </p>
          </div>

          <button
            type="button"
            className="management-btn-outline"
            onClick={handleExportCsv}
            data-node-id="2:60100"
          >
            <img
              src={downloadIcon}
              alt=""
              className="management-btn-outline__icon"
              data-node-id="2:63528"
            />
            <span data-node-id="2:60102">Exporter la liste</span>
          </button>
        </div>
      </div>

      {/* Message de retour après révocation, réactivation ou export CSV */}
      {loadError && (
        <div className="management-feedback-banner" role="alert">
          <span>{loadError}</span>
        </div>
      )}

      {feedbackMessage && (
        <div className="management-feedback-banner" role="status">
          <span>{feedbackMessage}</span>
          <button
            type="button"
            className="management-feedback-banner__close"
            onClick={() => setFeedbackMessage('')}
            aria-label="Fermer la notification"
          >
            ✕
          </button>
        </div>
      )}

      {/* Gestion du bureau — Section strictement réservée à la Présidente (jamais affichée au Secrétaire) */}
      {isPresident && (
        <section
          className="management-bureau-section"
          aria-labelledby="management-bureau-title"
        >
          <div className="management-bureau-section__head">
            <div>
              <h2
                id="management-bureau-title"
                className="management-bureau-section__title"
              >
                Gestion du bureau
              </h2>
              <p className="management-bureau-section__desc">
                Nommez ou remplacez le Secrétaire et le Trésorier parmi les
                membres étudiants actifs. L’ancien responsable redevient membre
                étudiant actif et conserve tout son historique.
              </p>
            </div>
            <span className="management-role-pill">
              {bureauState.candidats.length} candidat
              {bureauState.candidats.length > 1 ? 's' : ''} éligible
              {bureauState.candidats.length > 1 ? 's' : ''}
            </span>
          </div>

          {bureauState.error && (
            <p className="management-modal__error" role="alert">
              {bureauState.error}
            </p>
          )}

          {bureauState.loading ? (
            <p className="management-table__secondary-text" role="status">
              Chargement des postes du bureau…
            </p>
          ) : (
            <div className="management-bureau-grid">
              {[
                {
                  roleCode: 'SECRETAIRE',
                  title: 'Secrétaire',
                  holder: bureauState.secretaire,
                },
                {
                  roleCode: 'TRESORIER',
                  title: 'Trésorier',
                  holder: bureauState.tresorier,
                },
              ].map((slot) => (
                <article key={slot.roleCode} className="management-bureau-card">
                  <div className="management-bureau-card__info">
                    <span className="management-bureau-card__role">
                      {slot.title}
                    </span>
                    {slot.holder ? (
                      <>
                        <p className="management-bureau-card__name">
                          {slot.holder.firstName} {slot.holder.lastName}
                        </p>
                        <p className="management-bureau-card__email">
                          Connexion (institutionnel) :{' '}
                          <strong>{slot.holder.email}</strong>
                        </p>
                        {slot.holder.personalEmail &&
                          slot.holder.personalEmail !== slot.holder.email && (
                            <p className="management-bureau-card__email">
                              E-mail personnel : {slot.holder.personalEmail}
                            </p>
                          )}
                        <span
                          className={
                            slot.holder.compteActif === false
                              ? 'management-status-badge management-status-badge--refused'
                              : 'management-status-badge management-status-badge--accepted'
                          }
                        >
                          {slot.holder.compteActif === false
                            ? 'Compte désactivé'
                            : 'Actif'}
                        </span>
                      </>
                    ) : (
                      <>
                        <p className="management-table__muted">Poste vacant</p>
                        {bureauState.institutionalEmails?.[slot.roleCode] && (
                          <p className="management-bureau-card__email">
                            Adresse du poste :{' '}
                            {bureauState.institutionalEmails[slot.roleCode]}
                          </p>
                        )}
                      </>
                    )}
                  </div>

                  <button
                    type="button"
                    className="management-action-btn management-action-btn--outline"
                    onClick={() => handleOpenBureauModal(slot.roleCode)}
                    disabled={isAssigningBureau}
                  >
                    <span>{slot.holder ? 'Remplacer' : 'Nommer'}</span>
                  </button>
                </article>
              ))}
            </div>
          )}
        </section>
      )}

      {/* 2. Barre de recherche et filtre par statut (2:60103 Bureau / 2:60213 Mobile) */}
      <div className="management-toolbar" data-node-id="2:60103">
        <label className="management-search-box" data-node-id="2:60104">
          <span className="management-search-box__icon" data-node-id="2:63531">
            <SearchFieldIcon />
          </span>
          <input
            type="search"
            className="management-search-box__input"
            placeholder="Nom, e-mail ou numéro étudiant"
            value={searchQuery}
            onChange={(event) => setSearchQuery(event.target.value)}
            aria-label="Rechercher par nom, e-mail ou numéro étudiant"
            data-node-id="2:60106"
          />
        </label>

        <select
          className="management-filter-select"
          value={statusFilter}
          onChange={(event) => setStatusFilter(event.target.value)}
          aria-label="Filtrer par statut d’adhésion"
          data-node-id="2:60107"
        >
          <option value="ALL">Tous les statuts ⌄</option>
          <option value={MEMBER_BADGE_STATUS.ACTIVE}>
            Actifs (ACTIVE · {view.activeCount})
          </option>
          <option value={MEMBER_BADGE_STATUS.REVOQUEE}>
            Révoqués (REVOQUEE · {view.revokedCount})
          </option>
        </select>
      </div>

      {/* 3A. Tableau de l'annuaire — Vue Bureau (2:60109) */}
      <div className="management-table" data-node-id="2:60109">
        <div className="management-table__head" data-node-id="2:60110">
          <p className="management-table__col" data-node-id="2:60111">
            Membre
          </p>
          <p className="management-table__col" data-node-id="2:60112">
            N° étudiant
          </p>
          <p className="management-table__col" data-node-id="2:60113">
            Rôle
          </p>
          <p className="management-table__col" data-node-id="2:60114">
            Adhésion
          </p>
          <p className="management-table__col" data-node-id="2:60115">
            Action
          </p>
        </div>

        {isLoading ? (
          <div className="management-table__empty">
            Chargement de l’annuaire des membres…
          </div>
        ) : view.members.length === 0 ? (
          <div className="management-table__empty">
            Aucun membre ne correspond aux critères sélectionnés.
          </div>
        ) : (
          view.members.map((member) => {
            const fullName = `${member.firstName} ${member.lastName}`;
            const isRevoked =
              member.badgeLabel === MEMBER_BADGE_STATUS.REVOQUEE;
            const isBoard = Boolean(member.isBoardAccount);
            const displayStatus = getMemberDisplayStatus(member);

            return (
              <div
                key={member.id}
                className="management-table__row"
                data-node-id="2:60116"
              >
                <div className="management-table__cell" data-node-id="2:60117">
                  <div
                    className="management-table__identity"
                    data-node-id="2:60118"
                  >
                    <p
                      className="management-table__primary-text"
                      data-node-id="2:60119"
                    >
                      {fullName}
                    </p>
                    <p
                      className="management-table__secondary-text"
                      data-node-id="2:60120"
                    >
                      {member.institutionalEmail ? (
                        <strong>{member.email}</strong>
                      ) : (
                        member.email
                      )}
                    </p>
                    {member.personalEmail &&
                      member.personalEmail !== member.email && (
                        <p className="management-table__secondary-text">
                          Personnel : {member.personalEmail}
                        </p>
                      )}
                  </div>
                </div>

                <p
                  className="management-table__col management-table__text"
                  data-node-id="2:60121"
                >
                  {member.studentNumber}
                </p>

                <div className="management-table__cell" data-node-id="2:60122">
                  <span
                    className="management-role-pill"
                    data-node-id="2:60123"
                  >
                    {member.role}
                  </span>
                </div>

                <div className="management-table__cell" data-node-id="2:60125">
                  <span
                    className={displayStatus.className}
                    data-node-id="2:60126"
                  >
                    {displayStatus.label}
                  </span>
                </div>

                <div className="management-table__cell" data-node-id="2:60128">
                  {isBoard ? (
                    <p
                      className="management-table__muted"
                      data-node-id="2:60153"
                    >
                      {displayStatus.actionNote || 'Compte du bureau'}
                    </p>
                  ) : isRevoked ? (
                    <div className="management-row-actions">
                      <p
                        className="management-table__muted"
                        data-node-id="2:60175"
                        title={member.revocationReason || ''}
                      >
                        {member.revokedAtLabel || 'Révoquée'}
                      </p>
                      <button
                        type="button"
                        className="management-action-btn management-action-btn--accept"
                        onClick={() => handleReactivateMember(member)}
                        disabled={isSubmitting}
                      >
                        <span>Réactiver</span>
                      </button>
                    </div>
                  ) : (
                    <button
                      type="button"
                      className="management-action-btn management-action-btn--danger"
                      onClick={() => handleOpenRevokeModal(member)}
                      data-node-id="2:60129"
                    >
                      <span data-node-id="2:60130">Révoquer</span>
                    </button>
                  )}
                </div>
              </div>
            );
          })
        )}
      </div>

      {/* 3B. Cartes de l'annuaire — Vue Mobile (2:60219) */}
      <div className="management-mobile-list" data-node-id="2:60219">
        {isLoading ? (
          <div className="management-table__empty">
            Chargement de l’annuaire des membres…
          </div>
        ) : view.members.length === 0 ? (
          <div className="management-mobile-card">
            <p className="management-table__secondary-text">
              Aucun membre ne correspond aux critères sélectionnés.
            </p>
          </div>
        ) : (
          view.members.map((member) => {
            const fullName = `${member.firstName} ${member.lastName}`;
            const isRevoked =
              member.badgeLabel === MEMBER_BADGE_STATUS.REVOQUEE;
            const isBoard = Boolean(member.isBoardAccount);
            const displayStatus = getMemberDisplayStatus(member);

            return (
              <div
                key={member.id}
                className="management-mobile-card"
                data-node-id="2:60220"
              >
                <div
                  className="management-table__identity"
                  data-node-id="2:60221"
                >
                  <p
                    className="management-table__primary-text"
                    data-node-id="2:60222"
                  >
                    {fullName}
                  </p>
                  <p
                    className="management-table__secondary-text"
                    data-node-id="2:60223"
                  >
                    {member.institutionalEmail ? (
                      <strong>{member.email}</strong>
                    ) : (
                      member.email
                    )}
                  </p>
                  {member.personalEmail &&
                    member.personalEmail !== member.email && (
                      <p className="management-table__secondary-text">
                        Personnel : {member.personalEmail}
                      </p>
                    )}
                </div>

                <p className="management-table__text" data-node-id="2:60224">
                  N° étudiant : {member.studentNumber}
                </p>

                <span className="management-role-pill" data-node-id="2:60225">
                  {member.role}
                </span>

                <span
                  className={displayStatus.className}
                  data-node-id="2:60227"
                >
                  {displayStatus.label}
                </span>

                {isBoard ? (
                  <p className="management-table__muted" data-node-id="2:60247">
                    {displayStatus.actionNote || 'Compte du bureau'}
                  </p>
                ) : isRevoked ? (
                  <div className="management-row-actions">
                    <p
                      className="management-table__muted"
                      data-node-id="2:60263"
                      title={member.revocationReason || ''}
                    >
                      {member.revokedAtLabel || 'Révoquée'}
                    </p>
                    <button
                      type="button"
                      className="management-action-btn management-action-btn--accept"
                      onClick={() => handleReactivateMember(member)}
                      disabled={isSubmitting}
                    >
                      <span>Réactiver</span>
                    </button>
                  </div>
                ) : (
                  <button
                    type="button"
                    className="management-action-btn management-action-btn--danger"
                    onClick={() => handleOpenRevokeModal(member)}
                    data-node-id="2:60229"
                  >
                    <span data-node-id="2:60230">Révoquer</span>
                  </button>
                )}
              </div>
            );
          })
        )}
      </div>

      {/* 4. Barre de pagination (2:60176 Bureau / 2:60264 Mobile) */}
      <div className="management-pagination" data-node-id="2:60176">
        <p className="management-pagination__info" data-node-id="2:60177">
          {formatMembersPaginationInfo({
            visibleCount: view.members.length,
            statusFilter,
            searchQuery,
            activeCount: view.activeCount,
            revokedCount: view.revokedCount,
            totalDirectoryCount: view.totalDirectoryCount,
          })}
        </p>

        <div className="management-pagination__pages" data-node-id="2:60178">
          <button
            type="button"
            className="management-page-btn"
            disabled
            aria-label="Page précédente"
            data-node-id="2:60179"
          >
            ←
          </button>
          <button
            type="button"
            className="management-page-btn management-page-btn--active"
            aria-current="page"
            data-node-id="2:60181"
          >
            1
          </button>
          <button
            type="button"
            className="management-page-btn"
            disabled
            aria-label="Page suivante"
            data-node-id="2:60183"
          >
            →
          </button>
        </div>
      </div>

      {/* 5. Note de gestion en pied de page (2:60185 Bureau / 2:60273 Mobile) */}
      <p className="management-footnote" data-node-id="2:60185">
        La révocation retire l’accès membre et annule les inscriptions à venir.
        Les mandats du bureau (Présidence nommée par l’administrateur,
        Secrétariat et Trésorerie nommés par la présidence) ne peuvent pas être
        révoqués depuis cet annuaire.
      </p>

      {/* Dialogue : Révoquer cette adhésion ? (Figma 2:62015) */}
      {revokeModalMember && (
        <div
          className="management-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="revoke-modal-title"
        >
          <form
            className="management-modal"
            onSubmit={handleConfirmRevoke}
            noValidate
            data-node-id="2:62015"
          >
            <div className="management-modal__top" data-node-id="2:62016">
              <span
                className="management-modal__context-badge"
                data-node-id="2:62017"
              >
                ANNUAIRE DES MEMBRES
              </span>
              <button
                type="button"
                className="management-modal__close"
                onClick={handleCloseRevokeModal}
                aria-label="Fermer la fenêtre"
                data-node-id="2:63972"
              >
                <CloseModalIcon />
              </button>
            </div>

            <div
              className="management-modal__symbol management-modal__symbol--danger"
              data-node-id="2:62020"
            >
              <TriangleAlertModalIcon />
            </div>

            <h2
              id="revoke-modal-title"
              className="management-modal__title"
              data-node-id="2:62022"
            >
              Révoquer cette adhésion ?
            </h2>

            <p className="management-modal__identity" data-node-id="2:62023">
              {revokeModalMember.firstName} {revokeModalMember.lastName} · N°{' '}
              {revokeModalMember.studentNumber}
            </p>

            <p className="management-modal__desc" data-node-id="2:62024">
              Cette décision bloque l’accès du membre à son espace personnel,
              annule ses inscriptions aux événements à venir et libère les
              places correspondantes.
            </p>

            <div className="management-modal__field" data-node-id="2:62025">
              <label
                htmlFor="revocation-reason-textarea"
                className="management-modal__label"
              >
                Motif de la révocation *
              </label>
              <textarea
                id="revocation-reason-textarea"
                className="management-modal__textarea"
                placeholder="Ex. Non-respect de la charte associative ou radiation demandée."
                value={revocationReason}
                onChange={(event) => {
                  setRevocationReason(event.target.value);
                  if (modalError) {
                    setModalError('');
                  }
                }}
                required
              />
              {modalError && (
                <p className="management-modal__error" role="alert">
                  {modalError}
                </p>
              )}
            </div>

            <span className="management-status-badge management-status-badge--refused">
              REVOQUEE
            </span>

            <div className="management-modal__actions">
              <button
                type="submit"
                className="management-modal__submit management-modal__submit--danger"
              >
                <span>Révoquer l’adhésion</span>
              </button>
              <button
                type="button"
                className="management-modal__cancel"
                onClick={handleCloseRevokeModal}
              >
                <span>Annuler</span>
              </button>
            </div>
          </form>
        </div>
      )}
      {/* Dialogue de nomination / remplacement Secrétaire ou Trésorier (Présidente uniquement) */}
      {isPresident && bureauModalRole && (
        <div
          className="management-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="bureau-assign-modal-title"
        >
          <form
            className="management-modal"
            onSubmit={handleConfirmBureauAssign}
            noValidate
          >
            <div className="management-modal__top">
              <span className="management-modal__context-badge">
                GESTION DU BUREAU
              </span>
              <button
                type="button"
                className="management-modal__close"
                onClick={handleCloseBureauModal}
                aria-label="Fermer la fenêtre"
              >
                <CloseModalIcon />
              </button>
            </div>

            <h2
              id="bureau-assign-modal-title"
              className="management-modal__title"
            >
              {bureauModalCurrentHolder
                ? `Remplacer le ${bureauModalRoleLabel} ?`
                : `Nommer un ${bureauModalRoleLabel}`}
            </h2>

            {bureauModalCurrentHolder && (
              <p className="management-modal__identity">
                Titulaire actuel : {bureauModalCurrentHolder.firstName}{' '}
                {bureauModalCurrentHolder.lastName} (
                {bureauModalCurrentHolder.email})
              </p>
            )}

            <p className="management-modal__desc">
              {bureauModalCurrentHolder
                ? 'L’ancien titulaire retrouvera le rôle membre étudiant (adhésion ACTIVE) en conservant tout son historique. Les sessions actives des comptes modifiés seront invalidées.'
                : 'Le membre étudiant sélectionné recevra immédiatement les autorisations de ce poste et devra se reconnecter.'}
            </p>

            {bureauState.candidats.length === 0 ? (
              <p className="management-table__secondary-text">
                Aucun membre étudiant actif et activé n’est disponible pour ce
                poste.
              </p>
            ) : (
              <div className="management-modal__field">
                <label
                  htmlFor="bureau-candidate-select"
                  className="management-modal__label"
                >
                  Membre étudiant actif *
                </label>
                <select
                  id="bureau-candidate-select"
                  className="management-modal__select"
                  value={selectedBureauCandidateId}
                  onChange={(e) => {
                    setSelectedBureauCandidateId(e.target.value);
                    if (bureauModalError) {
                      setBureauModalError('');
                    }
                  }}
                  required
                >
                  {bureauState.candidats.map((cand) => {
                    const candId = String(cand.apiId ?? cand.id);
                    return (
                      <option key={candId} value={candId}>
                        {cand.firstName} {cand.lastName} · {cand.email}
                        {cand.studentNumber ? ` (${cand.studentNumber})` : ''}
                      </option>
                    );
                  })}
                </select>
              </div>
            )}

            {bureauModalError && (
              <p className="management-modal__error" role="alert">
                {bureauModalError}
              </p>
            )}

            <div className="management-modal__actions">
              <button
                type="submit"
                className="management-modal__submit management-modal__submit--accept"
                disabled={
                  isAssigningBureau || bureauState.candidats.length === 0
                }
              >
                <span>
                  {isAssigningBureau
                    ? 'Enregistrement…'
                    : bureauModalCurrentHolder
                    ? `Confirmer le remplacement`
                    : `Confirmer la nomination`}
                </span>
              </button>
              <button
                type="button"
                className="management-modal__cancel"
                onClick={handleCloseBureauModal}
                disabled={isAssigningBureau}
              >
                <span>Annuler</span>
              </button>
            </div>
          </form>
        </div>
      )}
    </>
  );
}

export default ManagementMembersPage;
