import { useEffect, useState } from 'react';
import {
  confirmInscriptionPaymentApi,
  fetchTreasuryInscriptionPayments,
} from '../../services/treasuryApiService';

const STATUS_TABS = [
  { id: 'EN_ATTENTE_PAIEMENT', label: 'En attente', countKey: 'pending' },
  { id: 'CONFIRME', label: 'Confirmées', countKey: 'confirmed' },
  { id: 'EXPIREE', label: 'Expirées', countKey: 'expired' },
  { id: 'ANNULEE', label: 'Annulées', countKey: 'cancelled' },
  { id: 'ALL', label: 'Toutes', countKey: 'total' },
];

function formatDateTime(isoDate) {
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

function getStatusBadgeLabel(ins) {
  if (ins.isPendingPayment) {
    return 'En attente de paiement';
  }
  if (ins.isConfirmed) {
    return 'Confirmée';
  }
  if (ins.isExpired) {
    return 'Expirée';
  }
  return 'Annulée';
}

function TreasuryInscriptionPaymentsSection({ onPaymentConfirmed }) {
  const [statusFilter, setStatusFilter] = useState('EN_ATTENTE_PAIEMENT');
  const [searchQuery, setSearchQuery] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [payments, setPayments] = useState([]);
  const [counts, setCounts] = useState({
    pending: 0,
    confirmed: 0,
    expired: 0,
    cancelled: 0,
    total: 0,
  });

  const [confirmTarget, setConfirmTarget] = useState(null);
  const [isConfirming, setIsConfirming] = useState(false);
  const [confirmError, setConfirmError] = useState('');
  const [successMessage, setSuccessMessage] = useState('');

  useEffect(() => {
    let active = true;
    fetchTreasuryInscriptionPayments({
      statut: statusFilter,
      search: searchQuery,
    }).then((result) => {
      if (!active) {
        return;
      }
      if (result.ok) {
        setPayments(result.inscriptions);
        setCounts(result.counts);
        setLoadError('');
      } else {
        setLoadError(
          result.error ||
            'Impossible de charger les demandes de paiement des inscriptions.'
        );
      }
      setIsLoading(false);
    });

    return () => {
      active = false;
    };
  }, [statusFilter, searchQuery, reloadKey]);

  const handleConfirmSubmit = async () => {
    if (!confirmTarget || isConfirming) {
      return;
    }
    setConfirmError('');
    setSuccessMessage('');
    setIsConfirming(true);

    const result = await confirmInscriptionPaymentApi(confirmTarget.id);
    setIsConfirming(false);

    if (!result.ok) {
      setConfirmError(
        result.error || 'Impossible de confirmer le paiement pour le moment.'
      );
      return;
    }

    setConfirmTarget(null);
    setSuccessMessage(result.message);
    setReloadKey((k) => k + 1);
    if (typeof onPaymentConfirmed === 'function') {
      onPaymentConfirmed(result);
    }
  };

  return (
    <section
      className="treasury-payments-card"
      aria-labelledby="treasury-payments-title"
    >
      <div className="treasury-payments-card__head">
        <div>
          <h2
            id="treasury-payments-title"
            className="treasury-payments-card__title"
          >
            Paiements des inscriptions aux événements
          </h2>
          <p className="treasury-payments-card__subtitle">
            Confirmez la réception des paiements physiques pour valider
            définitivement la place et enregistrer automatiquement la recette en
            trésorerie.
          </p>
        </div>
        <span className="treasury-lock-badge">
          {counts.pending} en attente
        </span>
      </div>

      <div className="treasury-payments-toolbar">
        <div
          className="treasury-payments-tabs"
          role="tablist"
          aria-label="Filtrer les demandes de paiement par statut"
        >
          {STATUS_TABS.map((tab) => {
            const isActive = statusFilter === tab.id;
            return (
              <button
                key={tab.id}
                type="button"
                role="tab"
                aria-selected={isActive}
                className={`treasury-payments-tab ${
                  isActive ? 'treasury-payments-tab--active' : ''
                }`}
                onClick={() => setStatusFilter(tab.id)}
              >
                {tab.label} · {counts[tab.countKey] ?? 0}
              </button>
            );
          })}
        </div>

        <input
          type="search"
          className="treasury-payments-search"
          placeholder="Rechercher un étudiant ou un événement"
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
        />
      </div>

      {successMessage && (
        <div className="management-feedback-banner" role="status">
          <span>{successMessage}</span>
          <button
            type="button"
            className="management-feedback-banner__close"
            onClick={() => setSuccessMessage('')}
            aria-label="Fermer la notification"
          >
            ✕
          </button>
        </div>
      )}

      {loadError && (
        <div className="management-feedback-banner" role="alert">
          <span>{loadError}</span>
        </div>
      )}

      {isLoading ? (
        <p className="treasury-payments-empty">
          Chargement des demandes de paiement…
        </p>
      ) : payments.length === 0 ? (
        <p className="treasury-payments-empty">
          Aucune demande d’inscription payante ne correspond à ce filtre.
        </p>
      ) : (
        <div className="treasury-payments-table-wrap">
          <table className="treasury-payments-table">
            <thead>
              <tr>
                <th>Événement</th>
                <th>Étudiant</th>
                <th>Montant attendu</th>
                <th>Date demande</th>
                <th>Date limite</th>
                <th>Statut</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              {payments.map((ins) => (
                <tr key={ins.id}>
                  <td>
                    <div className="treasury-payments-cell-main">
                      <strong>{ins.event?.title || `Événement #${ins.eventId}`}</strong>
                      {ins.event?.schedule && (
                        <span className="treasury-payments-cell-sub">
                          {ins.event.schedule}
                        </span>
                      )}
                    </div>
                  </td>
                  <td>
                    <div className="treasury-payments-cell-main">
                      <strong>{ins.student?.nom_complet || 'Étudiant'}</strong>
                      <span className="treasury-payments-cell-sub">
                        {ins.student?.email || '—'}
                      </span>
                    </div>
                  </td>
                  <td>
                    <strong>{ins.amountText}</strong>
                  </td>
                  <td>{formatDateTime(ins.dateInscription)}</td>
                  <td>
                    {ins.isPendingPayment
                      ? formatDateTime(ins.paymentExpiresAt)
                      : ins.isConfirmed
                      ? `Confirmé le ${formatDateTime(ins.paymentConfirmedAt)}`
                      : '—'}
                  </td>
                  <td>
                    <span
                      className={`treasury-payment-status treasury-payment-status--${ins.status.toLowerCase()}`}
                    >
                      {getStatusBadgeLabel(ins)}
                    </span>
                  </td>
                  <td>
                    {ins.isPendingPayment ? (
                      <button
                        type="button"
                        className="treasury-confirm-payment-btn"
                        onClick={() => {
                          setConfirmError('');
                          setConfirmTarget(ins);
                        }}
                      >
                        Confirmer le paiement
                      </button>
                    ) : ins.isConfirmed && ins.operationFinanciereId ? (
                      <span className="treasury-payments-receipt-tag">
                        Recette #{ins.operationFinanciereId}
                      </span>
                    ) : (
                      <span className="treasury-payments-cell-sub">—</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {confirmTarget && (
        <div
          className="treasury-modal-overlay"
          role="dialog"
          aria-modal="true"
          aria-labelledby="treasury-confirm-payment-modal-title"
        >
          <div className="treasury-modal-box">
            <div className="treasury-modal-box__head">
              <h3
                id="treasury-confirm-payment-modal-title"
                className="treasury-modal-box__title"
              >
                Confirmer la réception du paiement
              </h3>
              <button
                type="button"
                className="treasury-modal-box__close"
                onClick={() => !isConfirming && setConfirmTarget(null)}
                aria-label="Fermer"
              >
                ✕
              </button>
            </div>

            <p className="treasury-modal-box__text">
              Vous êtes sur le point de confirmer la réception physique du
              paiement suivant :
            </p>

            <dl className="treasury-modal-summary">
              <div>
                <dt>Événement</dt>
                <dd>{confirmTarget.event?.title || '—'}</dd>
              </div>
              <div>
                <dt>Étudiant</dt>
                <dd>
                  {confirmTarget.student?.nom_complet || '—'} (
                  {confirmTarget.student?.email || '—'})
                </dd>
              </div>
              <div>
                <dt>Montant attendu</dt>
                <dd>
                  <strong>{confirmTarget.amountText}</strong>
                </dd>
              </div>
            </dl>

            <p className="treasury-modal-box__note">
              Cette action passera définitivement l’inscription au statut{' '}
              <strong>CONFIRME</strong> et enregistrera automatiquement une
              recette <strong>Billetterie</strong> correspondante en trésorerie.
            </p>

            {confirmError && (
              <div className="management-feedback-banner" role="alert">
                <span>{confirmError}</span>
              </div>
            )}

            <div className="treasury-modal-box__actions">
              <button
                type="button"
                className="management-btn-secondary"
                disabled={isConfirming}
                onClick={() => setConfirmTarget(null)}
              >
                Annuler
              </button>
              <button
                type="button"
                className="treasury-confirm-payment-btn"
                disabled={isConfirming}
                onClick={handleConfirmSubmit}
              >
                {isConfirming
                  ? 'Confirmation en cours…'
                  : 'Valider le paiement'}
              </button>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}

export default TreasuryInscriptionPaymentsSection;
