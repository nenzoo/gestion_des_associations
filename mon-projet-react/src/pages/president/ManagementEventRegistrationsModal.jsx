import { useEffect, useState } from 'react';
import { fetchEventRegistrationsForManagement } from '../../services/eventApiService';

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

function getRegistrationStatusLabel(ins) {
  if (ins.isConfirmed) {
    return 'Confirmée';
  }
  if (ins.isPendingPayment) {
    return 'En attente de paiement';
  }
  if (ins.isExpired) {
    return 'Expirée';
  }
  return 'Annulée';
}

function ManagementEventRegistrationsModal({ event, onClose }) {
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [inscriptions, setInscriptions] = useState([]);
  const [counts, setCounts] = useState({
    confirmed: 0,
    pendingPayment: 0,
    expired: 0,
    cancelled: 0,
    total: 0,
  });

  useEffect(() => {
    let active = true;
    fetchEventRegistrationsForManagement(event.id).then((result) => {
      if (!active) {
        return;
      }
      if (result.ok) {
        setInscriptions(result.inscriptions);
        setCounts(result.counts);
        setError('');
      } else {
        setError(
          result.error ||
            'Impossible de charger les inscriptions de cet événement.'
        );
      }
      setIsLoading(false);
    });
    return () => {
      active = false;
    };
  }, [event.id]);

  return (
    <div
      className="treasury-modal-overlay"
      role="dialog"
      aria-modal="true"
      aria-labelledby="mgmt-event-registrations-title"
    >
      <div className="treasury-modal-box treasury-modal-box--wide">
        <div className="treasury-modal-box__head">
          <div>
            <h3
              id="mgmt-event-registrations-title"
              className="treasury-modal-box__title"
            >
              Inscriptions — {event.title}
            </h3>
            <p className="treasury-payments-card__subtitle">
              Consultation en lecture seule · Seul le Trésorier peut confirmer
              les paiements physiques.
            </p>
          </div>
          <button
            type="button"
            className="treasury-modal-box__close"
            onClick={onClose}
            aria-label="Fermer"
          >
            ✕
          </button>
        </div>

        <div className="mgmt-reg-counters">
          <span className="mgmt-reg-counter">
            Confirmées : <strong>{counts.confirmed}</strong>
          </span>
          <span className="mgmt-reg-counter">
            En attente de paiement : <strong>{counts.pendingPayment}</strong>
          </span>
          <span className="mgmt-reg-counter">
            Expirées : <strong>{counts.expired}</strong>
          </span>
          <span className="mgmt-reg-counter">
            Annulées : <strong>{counts.cancelled}</strong>
          </span>
        </div>

        {error && (
          <div className="management-feedback-banner" role="alert">
            <span>{error}</span>
          </div>
        )}

        {isLoading ? (
          <p className="treasury-payments-empty">
            Chargement des inscriptions…
          </p>
        ) : inscriptions.length === 0 ? (
          <p className="treasury-payments-empty">
            Aucune inscription enregistrée pour cet événement.
          </p>
        ) : (
          <div className="treasury-payments-table-wrap">
            <table className="treasury-payments-table">
              <thead>
                <tr>
                  <th>Étudiant</th>
                  <th>Statut</th>
                  <th>Tarif</th>
                  <th>Demande</th>
                  <th>Détail paiement</th>
                </tr>
              </thead>
              <tbody>
                {inscriptions.map((ins) => (
                  <tr key={ins.id}>
                    <td>
                      <div className="treasury-payments-cell-main">
                        <strong>{ins.student?.nom_complet || 'Étudiant'}</strong>
                        <span className="treasury-payments-cell-sub">
                          {ins.student?.email || '—'}
                        </span>
                      </div>
                    </td>
                    <td>
                      <span
                        className={`treasury-payment-status treasury-payment-status--${ins.status.toLowerCase()}`}
                      >
                        {getRegistrationStatusLabel(ins)}
                      </span>
                    </td>
                    <td>{ins.amountText}</td>
                    <td>{formatDateTime(ins.dateInscription)}</td>
                    <td>
                      {ins.isPendingPayment
                        ? `Expire le ${formatDateTime(ins.paymentExpiresAt)}`
                        : ins.isConfirmed && ins.isPaid
                        ? `Confirmé le ${formatDateTime(ins.paymentConfirmedAt)}`
                        : ins.isConfirmed
                        ? 'Gratuit'
                        : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <div className="treasury-modal-box__actions">
          <button
            type="button"
            className="management-btn-secondary"
            onClick={onClose}
          >
            Fermer
          </button>
        </div>
      </div>
    </div>
  );
}

export default ManagementEventRegistrationsModal;
