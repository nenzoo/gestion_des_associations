import { useEffect, useRef, useState } from 'react';
import { TRANSACTION_TYPES } from '../../data/treasuryMockData';
import {
  createTreasuryTransaction,
  formatTreasuryCurrency,
  parseAndValidateTreasuryAmount,
  updateTreasuryTransaction,
} from '../../services/treasuryService';

const MAX_RECEIPT_SIZE_BYTES = 5 * 1024 * 1024; // 5 Mo
const DEFAULT_TRANSACTION_DATE_ISO = '2026-11-08';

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

function InfoForecastIcon() {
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
        d="M9 12V9M9 6H9.0075M16.5 9C16.5 13.1421 13.1421 16.5 9 16.5C4.85786 16.5 1.5 13.1421 1.5 9C1.5 4.85786 4.85786 1.5 9 1.5C13.1421 1.5 16.5 4.85786 16.5 9Z"
        stroke="currentColor"
        strokeWidth="1.7"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function formatInitialAmountInput(amount) {
  const numeric = Number(amount);
  if (!Number.isFinite(numeric) || numeric <= 0) {
    return '';
  }
  return numeric.toFixed(2).replace('.', ',');
}

function validateReceiptFile(file) {
  if (!file) {
    return { ok: false, error: 'Aucun fichier sélectionné.' };
  }
  const fileName = String(file.name || '').trim();
  const fileType = String(file.type || '').trim().toLowerCase();
  const isPdfExt = /\.pdf$/i.test(fileName);
  const hasIncompatibleMime =
    fileType !== '' && fileType !== 'application/pdf';
  if (!isPdfExt || hasIncompatibleMime) {
    return {
      ok: false,
      error: 'Seuls les fichiers au format PDF (.pdf) sont acceptés.',
    };
  }
  if (Number(file.size) > MAX_RECEIPT_SIZE_BYTES) {
    return {
      ok: false,
      error: 'Le fichier PDF dépasse la taille maximale autorisée de 5 Mo.',
    };
  }
  return { ok: true, fileName };
}

function computeTransactionForecast({
  mode,
  initialTransaction,
  summary,
  type,
  rawAmount,
}) {
  const baseIncome = Number(summary?.totalIncome) || 0;
  const baseExpense = Number(summary?.totalExpense) || 0;

  let adjustedIncome = baseIncome;
  let adjustedExpense = baseExpense;

  if (mode === 'edit' && initialTransaction) {
    const oldAmount = Number(initialTransaction.amount) || 0;
    if (initialTransaction.type === TRANSACTION_TYPES.INCOME) {
      adjustedIncome = Math.round((adjustedIncome - oldAmount) * 100) / 100;
    } else {
      adjustedExpense = Math.round((adjustedExpense - oldAmount) * 100) / 100;
    }
  }

  const parsed = parseAndValidateTreasuryAmount(rawAmount);
  if (!parsed.ok) {
    return {
      valid: false,
      text: 'Saisissez un montant positif pour visualiser l’impact prévisionnel sur le solde.',
    };
  }

  const nextIncome =
    type === TRANSACTION_TYPES.INCOME
      ? Math.round((adjustedIncome + parsed.amount) * 100) / 100
      : adjustedIncome;
  const nextExpense =
    type === TRANSACTION_TYPES.EXPENSE
      ? Math.round((adjustedExpense + parsed.amount) * 100) / 100
      : adjustedExpense;
  const nextBalance = Math.round((nextIncome - nextExpense) * 100) / 100;

  const incomeText = formatTreasuryCurrency(nextIncome, { fractionDigits: 2 });
  const expenseText = formatTreasuryCurrency(nextExpense, { fractionDigits: 2 });
  const balanceText = formatTreasuryCurrency(nextBalance, { fractionDigits: 2 });

  if (mode === 'edit') {
    return {
      valid: true,
      nextIncome,
      nextExpense,
      nextBalance,
      text: `Après modification : recettes ${incomeText} · dépenses ${expenseText} · Solde prévisionnel ${balanceText}.`,
    };
  }

  if (type === TRANSACTION_TYPES.INCOME) {
    return {
      valid: true,
      nextIncome,
      nextExpense,
      nextBalance,
      text: `Après ajout : recettes ${incomeText} · Solde prévisionnel ${balanceText}.`,
    };
  }

  return {
    valid: true,
    nextIncome,
    nextExpense,
    nextBalance,
    text: `Après ajout : dépenses ${expenseText} · Solde prévisionnel ${balanceText}.`,
  };
}

function TreasuryTransactionModal({
  mode = 'create',
  initialTransaction = null,
  categories = [],
  summary = null,
  onClose,
  onSuccess,
  onCriticalError,
}) {
  const isEditMode = mode === 'edit' && Boolean(initialTransaction);
  const dialogRef = useRef(null);
  const fileInputRef = useRef(null);

  const [type, setType] = useState(
    isEditMode ? initialTransaction.type : TRANSACTION_TYPES.EXPENSE
  );
  const [label, setLabel] = useState(
    isEditMode ? initialTransaction.label || '' : ''
  );
  const [amount, setAmount] = useState(
    isEditMode ? formatInitialAmountInput(initialTransaction.amount) : ''
  );
  const [dateIso, setDateIso] = useState(
    isEditMode
      ? initialTransaction.dateIso || DEFAULT_TRANSACTION_DATE_ISO
      : DEFAULT_TRANSACTION_DATE_ISO
  );
  const [category, setCategory] = useState(
    isEditMode
      ? initialTransaction.category || categories[0] || ''
      : categories[0] || ''
  );
  const [note, setNote] = useState(
    isEditMode ? initialTransaction.note || '' : ''
  );
  const [receipt, setReceipt] = useState(
    isEditMode ? initialTransaction.receipt || '' : ''
  );
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitError, setSubmitError] = useState(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    const previousFocus =
      typeof document !== 'undefined' ? document.activeElement : null;
    const dialogElement = dialogRef.current;
    if (dialogElement) {
      const initialTarget =
        dialogElement.querySelector('#treasury-trx-label') || dialogElement;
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

  const clearFieldError = (fieldName) => {
    setFieldErrors((prev) => {
      if (!prev[fieldName]) {
        return prev;
      }
      const next = { ...prev };
      delete next[fieldName];
      return next;
    });
  };

  const handleFileChange = (event) => {
    const selectedFile = event.target.files?.[0] || null;
    if (!selectedFile) {
      return;
    }
    const validation = validateReceiptFile(selectedFile);
    if (!validation.ok) {
      setFieldErrors((prev) => ({
        ...prev,
        receipt: validation.error,
      }));
      if (fileInputRef.current) {
        fileInputRef.current.value = '';
      }
      return;
    }

    clearFieldError('receipt');
    setReceipt(validation.fileName);
  };

  const handleRemoveReceipt = () => {
    setReceipt('');
    clearFieldError('receipt');
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  const forecast = computeTransactionForecast({
    mode: isEditMode ? 'edit' : 'create',
    initialTransaction,
    summary,
    type,
    rawAmount: amount,
  });

  const handleSubmit = (event) => {
    event.preventDefault();
    if (isSubmitting) {
      return;
    }

    setSubmitError(null);
    setFieldErrors({});
    setIsSubmitting(true);

    const payload = {
      type,
      label,
      amount,
      dateIso,
      category,
      note,
      receipt,
    };

    const result = isEditMode
      ? updateTreasuryTransaction(initialTransaction.id, payload)
      : createTreasuryTransaction(payload);

    if (!result || !result.ok) {
      const isCritical =
        result?.code === 'ROLLBACK_FAILED' ||
        result?.consistencyCompromised === true;

      if (result?.field && result.field !== 'form') {
        setFieldErrors((prev) => ({
          ...prev,
          [result.field]: result.error,
        }));
      } else {
        const message =
          result?.error ||
          'Impossible d’enregistrer la transaction dans le stockage local.';
        setSubmitError({ message, critical: isCritical });
        if (isCritical && typeof onCriticalError === 'function') {
          onCriticalError({ message, critical: true });
        }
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
        className="management-modal management-modal--editor treasury-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="treasury-transaction-modal-title"
        data-node-id={isEditMode ? '2:62495' : '2:62450'}
      >
        {/* Contexte + bouton fermeture */}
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

        <h2
          id="treasury-transaction-modal-title"
          className="management-modal__title"
        >
          {isEditMode
            ? 'Modifier une transaction'
            : 'Ajouter une transaction'}
        </h2>
        <p className="management-modal__subtitle">
          Le montant est toujours saisi en valeur positive.
        </p>

        <form className="treasury-modal-form" onSubmit={handleSubmit} noValidate>
          {/* Type de transaction : Dépense / Recette (2:62457) */}
          <div className="treasury-type-toggle" role="group" aria-label="Type de transaction">
            <button
              type="button"
              className={`treasury-type-toggle__btn ${
                type === TRANSACTION_TYPES.EXPENSE
                  ? 'treasury-type-toggle__btn--active'
                  : ''
              }`}
              onClick={() => {
                setType(TRANSACTION_TYPES.EXPENSE);
                clearFieldError('type');
              }}
              aria-pressed={type === TRANSACTION_TYPES.EXPENSE}
              disabled={isSubmitting}
            >
              Dépense
            </button>
            <button
              type="button"
              className={`treasury-type-toggle__btn ${
                type === TRANSACTION_TYPES.INCOME
                  ? 'treasury-type-toggle__btn--active'
                  : ''
              }`}
              onClick={() => {
                setType(TRANSACTION_TYPES.INCOME);
                clearFieldError('type');
              }}
              aria-pressed={type === TRANSACTION_TYPES.INCOME}
              disabled={isSubmitting}
            >
              Recette
            </button>
          </div>
          {fieldErrors.type && (
            <p className="treasury-modal-field__error" role="alert">
              {fieldErrors.type}
            </p>
          )}

          {/* Libellé * (2:62462) */}
          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-trx-label"
            >
              Libellé *
            </label>
            <input
              id="treasury-trx-label"
              type="text"
              className={`management-modal__input ${
                fieldErrors.label ? 'treasury-modal__input--error' : ''
              }`}
              value={label}
              onChange={(event) => {
                setLabel(event.target.value);
                clearFieldError('label');
              }}
              placeholder="Ex : Affiches · Nuit des Lumières"
              aria-invalid={Boolean(fieldErrors.label)}
              disabled={isSubmitting}
              required
            />
            {fieldErrors.label && (
              <p className="treasury-modal-field__error" role="alert">
                {fieldErrors.label}
              </p>
            )}
          </div>

          {/* Montant (€) * et Date * (2:62466) */}
          <div className="management-modal__grid-2">
            <div className="management-modal__field">
              <label
                className="management-modal__label"
                htmlFor="treasury-trx-amount"
              >
                Montant (€) *
              </label>
              <input
                id="treasury-trx-amount"
                type="text"
                inputMode="decimal"
                className={`management-modal__input ${
                  fieldErrors.amount ? 'treasury-modal__input--error' : ''
                }`}
                value={amount}
                onChange={(event) => {
                  setAmount(event.target.value);
                  clearFieldError('amount');
                }}
                placeholder="85,00"
                aria-invalid={Boolean(fieldErrors.amount)}
                disabled={isSubmitting}
                required
              />
              {fieldErrors.amount && (
                <p className="treasury-modal-field__error" role="alert">
                  {fieldErrors.amount}
                </p>
              )}
            </div>

            <div className="management-modal__field">
              <label
                className="management-modal__label"
                htmlFor="treasury-trx-date"
              >
                Date *
              </label>
              <input
                id="treasury-trx-date"
                type="date"
                className={`management-modal__input ${
                  fieldErrors.dateIso ? 'treasury-modal__input--error' : ''
                }`}
                value={dateIso}
                onChange={(event) => {
                  setDateIso(event.target.value);
                  clearFieldError('dateIso');
                }}
                aria-invalid={Boolean(fieldErrors.dateIso)}
                disabled={isSubmitting}
                required
              />
              {fieldErrors.dateIso && (
                <p className="treasury-modal-field__error" role="alert">
                  {fieldErrors.dateIso}
                </p>
              )}
            </div>
          </div>

          {/* Catégorie * (2:62475) */}
          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-trx-category"
            >
              Catégorie *
            </label>
            <select
              id="treasury-trx-category"
              className={`management-modal__select ${
                fieldErrors.category ? 'treasury-modal__input--error' : ''
              }`}
              value={category}
              onChange={(event) => {
                setCategory(event.target.value);
                clearFieldError('category');
              }}
              aria-invalid={Boolean(fieldErrors.category)}
              disabled={isSubmitting}
              required
            >
              {categories.map((cat) => (
                <option key={cat} value={cat}>
                  {cat}
                </option>
              ))}
            </select>
            {fieldErrors.category && (
              <p className="treasury-modal-field__error" role="alert">
                {fieldErrors.category}
              </p>
            )}
          </div>

          {/* Note / référence (2:62479) */}
          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-trx-note"
            >
              Note / référence
            </label>
            <textarea
              id="treasury-trx-note"
              className="management-modal__textarea"
              rows={3}
              value={note}
              onChange={(event) => setNote(event.target.value)}
              placeholder="Ex : Impression de 100 affiches A3"
              disabled={isSubmitting}
            />
          </div>

          {/* Justificatif PDF (2:62483) — référence locale uniquement */}
          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-trx-receipt"
            >
              Justificatif
            </label>
            <div className="treasury-receipt-field">
              <input
                ref={fileInputRef}
                id="treasury-trx-receipt"
                type="file"
                accept=".pdf,application/pdf"
                className="treasury-receipt-input"
                onChange={handleFileChange}
                aria-invalid={Boolean(fieldErrors.receipt)}
                disabled={isSubmitting}
              />
              {receipt ? (
                <div className="treasury-receipt-selected">
                  <span className="treasury-receipt-selected__name">
                    {receipt}
                  </span>
                  <button
                    type="button"
                    className="treasury-receipt-remove-btn"
                    onClick={handleRemoveReceipt}
                    disabled={isSubmitting}
                  >
                    Retirer
                  </button>
                </div>
              ) : (
                <span className="treasury-receipt-placeholder">
                  Ajouter une facture (PDF, 5 Mo max.)
                </span>
              )}
            </div>
            <p className="management-modal__hint">
              Seul le nom du fichier PDF (5 Mo max.) est enregistré comme
              référence locale ; le fichier n’est pas téléversé ni stocké.
            </p>
            {fieldErrors.receipt && (
              <p className="treasury-modal-field__error" role="alert">
                {fieldErrors.receipt}
              </p>
            )}
          </div>

          {/* Bandeau prévisionnel dynamique (2:62487) */}
          <div className="treasury-forecast-banner" role="status">
            <span className="treasury-info-banner__icon" aria-hidden="true">
              <InfoForecastIcon />
            </span>
            <p className="treasury-info-banner__text">{forecast.text}</p>
          </div>

          {/* Erreur globale (stockage, accès ou rollback) */}
          {submitError && (
            <div
              className={`treasury-error-banner ${
                submitError.critical ? 'treasury-error-banner--critical' : ''
              }`}
              role="alert"
            >
              <span>{submitError.message}</span>
            </div>
          )}

          {/* Validation (2:62490) */}
          <div className="management-modal__actions">
            <button
              type="submit"
              className="management-modal__submit management-modal__submit--accept"
              disabled={isSubmitting}
            >
              {isSubmitting
                ? 'Enregistrement…'
                : isEditMode
                ? 'Enregistrer les modifications'
                : 'Ajouter la transaction'}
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
        </form>
      </div>
    </div>
  );
}

export default TreasuryTransactionModal;
