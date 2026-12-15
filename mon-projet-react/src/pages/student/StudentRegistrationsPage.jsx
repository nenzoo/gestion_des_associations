import { useEffect, useState } from 'react';
import EventCard from '../../components/EventCard';
import { STUDENT_REGISTRATION_LABELS } from '../../data/studentMockData';
import {
  cancelRegistrationApi,
  fetchStudentRegistrations,
  registerForEventApi,
} from '../../services/eventApiService';
import infoIcon from '../../assets/icons/info.svg';
import plusIcon from '../../assets/icons/plus.svg';
import circleCheckGreenIcon from '../../assets/icons/circle-check-green.svg';
import './StudentPages.css';

const PENDING_PAYMENT_NOTICE =
  'Votre demande d’inscription est enregistrée. Votre place est réservée temporairement pendant 24 heures. Veuillez effectuer le paiement auprès du Trésorier pour confirmer votre participation.';

function formatConfirmedSubtitle(confirmedCount, pendingCount) {
  const confirmedPart =
    confirmedCount === 0
      ? 'Aucune inscription confirmée'
      : confirmedCount === 1
      ? '1 inscription confirmée'
      : `${confirmedCount} inscriptions confirmées`;

  if (pendingCount > 0) {
    const pendingPart =
      pendingCount === 1
        ? '1 demande en attente de paiement'
        : `${pendingCount} demandes en attente de paiement`;
    return `${confirmedPart} · ${pendingPart}.`;
  }

  return `${confirmedPart}. Retrouve les détails et gère ta participation.`;
}

function formatRemainingDeadline(isoDate, nowMs) {
  if (!isoDate) {
    return 'Délai non précisé';
  }
  const targetMs = new Date(isoDate).getTime();
  if (Number.isNaN(targetMs)) {
    return 'Délai non précisé';
  }
  const diffSec = Math.floor((targetMs - nowMs) / 1000);
  if (diffSec <= 0) {
    return 'Délai expiré';
  }
  const hours = Math.floor(diffSec / 3600);
  const minutes = Math.floor((diffSec % 3600) / 60);
  if (hours > 0) {
    return `${hours} h ${String(minutes).padStart(2, '0')} min restantes`;
  }
  return `${Math.max(1, minutes)} min restantes`;
}

function formatDateTimeFr(isoDate) {
  if (!isoDate) {
    return '—';
  }
  const d = new Date(isoDate);
  if (Number.isNaN(d.getTime())) {
    return '—';
  }
  return new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d);
}

function StudentRegistrationsPage() {
  const [overview, setOverview] = useState({
    confirmedCount: 0,
    pendingCount: 0,
    confirmedInscriptions: [],
    pendingInscriptions: [],
    expiredInscriptions: [],
    cancelledInscriptions: [],
    suggestedEvents: [],
    labels: { ...STUDENT_REGISTRATION_LABELS },
  });
  const [reloadKey, setReloadKey] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [isMutating, setIsMutating] = useState(false);
  const [feedbackMessage, setFeedbackMessage] = useState('');
  const [errorMessage, setErrorMessage] = useState('');
  const [nowMs, setNowMs] = useState(() => Date.now());

  useEffect(() => {
    const interval = window.setInterval(() => {
      setNowMs(Date.now());
    }, 30000);
    return () => window.clearInterval(interval);
  }, []);

  useEffect(() => {
    let active = true;
    fetchStudentRegistrations().then((result) => {
      if (!active) {
        return;
      }
      if (result.ok) {
        setOverview({
          confirmedCount: result.confirmedCount,
          pendingCount: result.pendingCount ?? 0,
          confirmedInscriptions: result.confirmedInscriptions ?? [],
          pendingInscriptions: result.pendingInscriptions ?? [],
          expiredInscriptions: result.expiredInscriptions ?? [],
          cancelledInscriptions: result.cancelledInscriptions ?? [],
          suggestedEvents: result.suggestedEvents,
          labels: result.labels,
        });
      } else {
        setErrorMessage(
          result.error || 'Impossible de charger tes inscriptions.'
        );
      }
      setIsLoading(false);
    });
    return () => {
      active = false;
    };
  }, [reloadKey]);

  const handleCancelRegistration = async (event) => {
    if (isMutating) {
      return;
    }
    setFeedbackMessage('');
    setErrorMessage('');
    setIsMutating(true);

    const result = await cancelRegistrationApi(event.id);
    setIsMutating(false);
    if (!result.ok) {
      setErrorMessage(result.error);
      return;
    }

    setReloadKey((k) => k + 1);
    setFeedbackMessage(result.message);
  };

  const handleRegister = async (eventId) => {
    if (isMutating) {
      return;
    }
    setFeedbackMessage('');
    setErrorMessage('');
    setIsMutating(true);

    const result = await registerForEventApi(eventId);
    setIsMutating(false);
    if (!result.ok) {
      setErrorMessage(result.error);
      return;
    }

    setReloadKey((k) => k + 1);
    setFeedbackMessage(result.message);
  };

  const {
    confirmedCount,
    pendingCount,
    confirmedInscriptions,
    pendingInscriptions,
    expiredInscriptions,
    cancelledInscriptions,
    suggestedEvents,
    labels,
  } = overview;

  const historyInscriptions = [
    ...expiredInscriptions,
    ...cancelledInscriptions,
  ];

  return (
    <>
      <div className="student-page-header" data-node-id="2:59014">
        <p className="student-page-header__eyebrow" data-node-id="2:59015">
          MES INSCRIPTIONS
        </p>
        <div className="student-page-header__row" data-node-id="2:59016">
          <div className="student-page-header__intro" data-node-id="2:59017">
            <h1 className="student-page-header__title" data-node-id="2:59018">
              Tes prochains rendez-vous
            </h1>
            <p className="student-page-header__subtitle" data-node-id="2:59019">
              {formatConfirmedSubtitle(confirmedCount, pendingCount)}
            </p>
          </div>
        </div>
      </div>

      <div
        className="student-banner student-banner--info"
        data-node-id="2:59020"
      >
        <img
          src={infoIcon}
          alt=""
          className="student-banner__icon"
          data-node-id="2:63204"
        />
        <p className="student-banner__text" data-node-id="2:59022">
          {labels.cancelNotice}
        </p>
      </div>

      {feedbackMessage && (
        <div className="student-banner student-banner--success" role="status">
          <img
            src={circleCheckGreenIcon}
            alt=""
            className="student-banner__icon"
          />
          <p className="student-banner__text">{feedbackMessage}</p>
        </div>
      )}

      {errorMessage && (
        <div className="student-banner student-banner--error" role="alert">
          <img src={infoIcon} alt="" className="student-banner__icon" />
          <p className="student-banner__text">{errorMessage}</p>
        </div>
      )}

      {/* Section dédiée aux demandes EN_ATTENTE_PAIEMENT */}
      {!isLoading && pendingInscriptions.length > 0 && (
        <section
          className="student-pending-section"
          aria-labelledby="student-pending-title"
        >
          <div className="student-pending-section__head">
            <h2
              id="student-pending-title"
              className="student-pending-section__title"
            >
              Paiements en attente ({pendingInscriptions.length})
            </h2>
            <p className="student-pending-section__subtitle">
              Ces places sont réservées temporairement pendant 24 heures mais ta
              participation n’est pas encore confirmée.
            </p>
          </div>

          <div className="student-pending-list">
            {pendingInscriptions.map((ins) => {
              const event = ins.event;
              if (!event) {
                return null;
              }
              return (
                <article key={ins.id} className="student-pending-card">
                  <div className="student-pending-card__top">
                    <span className="student-registration-badge student-registration-badge--pending">
                      EN_ATTENTE_PAIEMENT · Paiement nécessaire
                    </span>
                    <span className="student-pending-card__countdown">
                      {formatRemainingDeadline(ins.paymentExpiresAt, nowMs)}
                    </span>
                  </div>

                  <h3 className="student-pending-card__title">{event.title}</h3>
                  <p className="student-pending-card__meta">
                    {event.schedule} · {event.location}
                  </p>

                  <div className="student-pending-card__facts">
                    <span>
                      <strong>Montant à payer :</strong> {ins.amountText}
                    </span>
                    <span>
                      <strong>Date limite :</strong>{' '}
                      {formatDateTimeFr(ins.paymentExpiresAt)}
                    </span>
                  </div>

                  <p className="student-pending-card__notice">
                    {PENDING_PAYMENT_NOTICE}
                  </p>

                  <div className="student-pending-card__actions">
                    <span className="student-pending-card__warning">
                      Participation non encore confirmée
                    </span>
                    <button
                      type="button"
                      className="student-btn-secondary"
                      disabled={isMutating}
                      onClick={() => handleCancelRegistration(event)}
                    >
                      Annuler ma demande
                    </button>
                  </div>
                </article>
              );
            })}
          </div>
        </section>
      )}

      {/* Grille des inscriptions confirmées */}
      {isLoading ? (
        <div className="student-placeholder-card">
          <h2 className="student-placeholder-card__title">
            Chargement de tes inscriptions…
          </h2>
        </div>
      ) : confirmedInscriptions.length > 0 ? (
        <div className="student-registrations-grid" data-node-id="2:59023">
          {confirmedInscriptions.map((ins) => {
            const event = ins.event;
            if (!event) {
              return null;
            }
            const isCancelled = Boolean(event.isCancelled);
            const isCancellationClosed = Boolean(event.isCancellationClosed);
            const badgeText = isCancelled
              ? 'Événement annulé'
              : ins.isPaid
              ? `CONFIRME · Paiement validé (${ins.amountText})`
              : 'CONFIRME · Participation confirmée';
            const actionLabel = isCancelled
              ? 'Événement annulé'
              : isCancellationClosed
              ? 'Annulation fermée (< 24 h)'
              : 'Annuler mon inscription';

            return (
              <div
                key={ins.id}
                className="student-registration-item"
                data-node-id="2:59024"
              >
                <span
                  className={`student-registration-badge ${
                    isCancelled ? 'student-registration-badge--cancelled' : ''
                  }`}
                  data-node-id="2:59025"
                >
                  {badgeText}
                </span>

                <EventCard
                  event={event}
                  actionLabel={actionLabel}
                  actionVariant="secondary"
                  actionDisabled={isCancelled || isCancellationClosed}
                  onAction={handleCancelRegistration}
                />
              </div>
            );
          })}
        </div>
      ) : (
        <div className="student-placeholder-card">
          <h2 className="student-placeholder-card__title">
            Aucune inscription confirmée pour le moment
          </h2>
          <p className="student-placeholder-card__text">
            {pendingInscriptions.length > 0
              ? 'Tes demandes en attente de paiement apparaissent ci-dessus dès validation par le Trésorier.'
              : 'Choisis un événement ci-dessous pour réserver ta place.'}
          </p>
        </div>
      )}

      {/* Historique des demandes expirées ou annulées */}
      {!isLoading && historyInscriptions.length > 0 && (
        <section
          className="student-history-section"
          aria-labelledby="student-history-title"
        >
          <h2
            id="student-history-title"
            className="student-pending-section__title"
          >
            Historique (expirées et annulées)
          </h2>
          <div className="student-history-list">
            {historyInscriptions.map((ins) => {
              const event = ins.event;
              if (!event) {
                return null;
              }
              const canRetry =
                !event.isCancelled &&
                !event.isFull &&
                event.statutEffectif === 'A_VENIR';
              return (
                <div key={ins.id} className="student-history-row">
                  <div className="student-history-row__info">
                    <span className="student-registration-badge student-registration-badge--cancelled">
                      {ins.isExpired
                        ? 'EXPIREE · Délai de paiement dépassé'
                        : 'ANNULEE · Inscription annulée'}
                    </span>
                    <h3 className="student-history-row__title">{event.title}</h3>
                    <p className="student-history-row__meta">
                      {event.schedule} · {event.location} · {ins.amountText}
                    </p>
                  </div>
                  {canRetry && (
                    <button
                      type="button"
                      className="student-btn-secondary"
                      disabled={isMutating}
                      onClick={() => handleRegister(event.id)}
                    >
                      {event.isPaid
                        ? 'Redemander une inscription'
                        : 'Me réinscrire'}
                    </button>
                  )}
                </div>
              );
            })}
          </div>
        </section>
      )}

      {/* Section de suggestion */}
      <div className="student-page-header" data-node-id="2:59064">
        <div className="student-page-header__row" data-node-id="2:59065">
          <div className="student-page-header__intro" data-node-id="2:59066">
            <h2 className="student-page-header__title" data-node-id="2:59067">
              Et si tu nous rejoignais aussi ?
            </h2>
            <p className="student-page-header__subtitle" data-node-id="2:59068">
              Encore un peu de place pour de nouveaux souvenirs.
            </p>
          </div>
        </div>
      </div>

      {suggestedEvents.length > 0 ? (
        <div className="student-suggestions-list">
          {suggestedEvents.map((event) => (
            <div
              key={event.id}
              className="student-suggestion-card"
              data-node-id="2:59069"
            >
              <div
                className="student-suggestion-card__details"
                data-node-id="2:59071"
              >
                <h3
                  className="student-suggestion-card__title"
                  data-node-id="2:59072"
                >
                  {event.title}
                </h3>
                <p
                  className="student-suggestion-card__schedule"
                  data-node-id="2:59073"
                >
                  {event.schedule} · {event.location}
                </p>
                <p
                  className="student-suggestion-card__meta"
                  data-node-id="2:59074"
                >
                  {event.remainingSeatsText} · {event.priceText}
                </p>
              </div>

              <button
                type="button"
                className="student-btn-primary student-btn-primary--mobile-full"
                disabled={isMutating}
                onClick={() => handleRegister(event.id)}
                data-node-id="2:59075"
              >
                <img
                  src={plusIcon}
                  alt=""
                  className="student-btn-icon"
                  data-node-id="2:63213"
                />
                <span data-node-id="2:59077">
                  {event.isPaid ? 'Demander une inscription' : 'S’inscrire'}
                </span>
              </button>
            </div>
          ))}
        </div>
      ) : (
        <div className="student-placeholder-card">
          <h3 className="student-placeholder-card__title">
            Tu participes déjà à tous les événements programmés
          </h3>
          <p className="student-placeholder-card__text">
            De nouveaux rendez-vous seront bientôt annoncés par le bureau ELITE.
          </p>
        </div>
      )}
    </>
  );
}

export default StudentRegistrationsPage;
