import { useEffect, useRef, useState } from 'react';
import { TRANSACTION_TYPES } from '../../data/treasuryMockData';
import {
  deleteTreasuryTransaction,
  formatTreasuryCurrency,
} from '../../services/treasuryService';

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

function computeBalanceAfterDeletion(summary, transaction) {
  const currentBalance = Number(summary?.availableBalance) || 0;
  const amount = Number(transaction?.amount) || 0;
  const nextBalance =
    transaction?.type === TRANSACTION_TYPES.INCOME
      ? Math.round((currentBalance - amount) * 100) / 100
      : Math.round((currentBalance + amount) * 100) / 100;

  return {
    nextBalance,
    nextBalanceText: formatTreasuryCurrency(nextBalance, { fractionDigits: 2 }),
  };
}

function TreasuryDeleteModal({
  transaction,
  summary,
  onClose,
  onSuccess,
  onCriticalError,
}) {
  const dialogRef = useRef(null);
  const [errorState, setErrorState] = useState(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    const previousFocus =
      typeof document !== 'undefined' ? document.activeElement : null;
    const dialogElement = dialogRef.current;
    if (dialogElement) {
      const initialTarget =
        dialogElement.querySelector('.management-modal__cancel') ||
        dialogElement;
      if (typeof initialTarget.focus === 'function') {
        initialTarget.focus();
      }
    }
    return () => {
      if (previousFocus && typeof previousFocus.focus === 'function') {
        previousFocus.focus();
      }
    };
  }, []);

  useEffect(() => {
    const handleKeyDown = (event) => {
      if (event.key === 'Escape' && !isSubmitting) {
        onClose();
        return;
      }
      if (event.key === 'Tab' && dialogRef.current) {
        const focusable = dialogRef.current.querySelectorAll(
          'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        );
        if (focusable.length === 0) {
          return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [isSubmitting, onClose]);

  if (!transaction) {
    return null;
  }

  const isIncome = transaction.type === TRANSACTION_TYPES.INCOME;
  const { nextBalanceText } = computeBalanceAfterDeletion(summary, transaction);

  const handleConfirmDelete = () => {
    if (isSubmitting) {
      return;
    }

    setErrorState(null);
    setIsSubmitting(true);

    const result = deleteTreasuryTransaction(transaction.id);
    if (!result || !result.ok) {
      const isCritical =
        result?.code === 'ROLLBACK_FAILED' ||
        result?.consistencyCompromised === true;
      const message =
        result?.error ||
        'Impossible de supprimer la transaction dans le stockage local.';
      setErrorState({ message, critical: isCritical });
      if (isCritical && typeof onCriticalError === 'function') {
        onCriticalError({ message, critical: true });
      }
      setIsSubmitting(false);
      return;
    }

    setIsSubmitting(false);
    onSuccess(result);
  };

  return (
    <div
      className="management-modal-backdrop"
      role="presentation"
      onClick={(event) => {
        if (event.target === event.currentTarget && !isSubmitting) {
          onClose();
        }
      }}
    >
      <div
        ref={dialogRef}
        tabIndex={-1}
        className="management-modal treasury-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="treasury-delete-modal-title"
        data-node-id="2:62102"
      >
        <div className="management-modal__top">
          <span className="management-layout__role-chip">Trésorier</span>
          <button
            type="button"
            className="management-modal__close"
            onClick={onClose}
            disabled={isSubmitting}
            aria-label="Fermer la fenêtre"
          >
            <CloseModalIcon />
          </button>
        </div>

        <div
          className="management-modal__symbol management-modal__symbol--danger"
          aria-hidden="true"
        >
          <TriangleAlertModalIcon />
        </div>

        <h2
          id="treasury-delete-modal-title"
          className="management-modal__title"
        >
          Supprimer la transaction ?
        </h2>

        <div className="treasury-delete-summary">
          <p className="treasury-delete-summary__label">{transaction.label}</p>
          <p className="treasury-delete-summary__meta">
            <span>{transaction.dateLabel}</span>
            <span aria-hidden="true">·</span>
            <span
              className={`treasury-amount ${
                isIncome
                  ? 'treasury-amount--income'
                  : 'treasury-amount--expense'
              }`}
            >
              {transaction.signedAmountText}
            </span>
          </p>
        </div>

        <p className="management-modal__subtitle">
          Cette action est définitive. Solde prévisionnel après suppression :{' '}
          <strong>{nextBalanceText}</strong>.
        </p>

        {errorState && (
          <div
            className={`treasury-error-banner ${
              errorState.critical ? 'treasury-error-banner--critical' : ''
            }`}
            role="alert"
          >
            <span>{errorState.message}</span>
          </div>
        )}

        <div className="management-modal__actions">
          <button
            type="button"
            className="management-modal__submit management-modal__submit--danger"
            onClick={handleConfirmDelete}
            disabled={isSubmitting}
          >
            {isSubmitting ? 'Suppression…' : 'Supprimer la transaction'}
          </button>
          <button
            type="button"
            className="management-modal__cancel"
            onClick={onClose}
            disabled={isSubmitting}
          >
            Annuler
          </button>
        </div>
      </div>
    </div>
  );
}

export default TreasuryDeleteModal;
