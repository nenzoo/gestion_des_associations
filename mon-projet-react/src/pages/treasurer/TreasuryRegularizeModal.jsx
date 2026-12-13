import { useEffect, useRef, useState } from 'react';
import { TRANSACTION_TYPES } from '../../data/treasuryMockData';
import {
  formatCentsToFrenchCurrency,
  parseAndValidateAmountCents,
  regularizeTreasuryOperationApi,
} from '../../services/treasuryApiService';

const MAX_RECEIPT_SIZE_BYTES = 5 * 1024 * 1024; // 5 Mo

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

function computeRegularizationForecast({ summary, type, rawAmount }) {
  const baseIncomeCents = Number.isSafeInteger(summary?.totalIncomeCents)
    ? summary.totalIncomeCents
    : 0;
  const baseExpenseCents = Number.isSafeInteger(summary?.totalExpenseCents)
    ? summary.totalExpenseCents
    : 0;

  const parsed = parseAndValidateAmountCents(rawAmount);
  if (!parsed.ok) {
    return 'Saisissez un montant positif pour visualiser le solde prévisionnel après régularisation.';
  }

  const nextIncomeCents =
    type === TRANSACTION_TYPES.INCOME
      ? baseIncomeCents + parsed.cents
      : baseIncomeCents;
  const nextExpenseCents =
    type === TRANSACTION_TYPES.EXPENSE
      ? baseExpenseCents + parsed.cents
      : baseExpenseCents;
  const nextBalanceCents = nextIncomeCents - nextExpenseCents;

  return `Après régularisation : recettes ${formatCentsToFrenchCurrency(
    nextIncomeCents
  )} · dépenses ${formatCentsToFrenchCurrency(
    nextExpenseCents
  )} · Solde prévisionnel ${formatCentsToFrenchCurrency(nextBalanceCents)}.`;
}

function TreasuryRegularizeModal({
  originTransaction,
  serverTodayIso = null,
  categories = [],
  summary = null,
  onClose,
  onSuccess,
}) {
  const dialogRef = useRef(null);
  const fileInputRef = useRef(null);

  const defaultType =
    originTransaction?.type === TRANSACTION_TYPES.INCOME
      ? TRANSACTION_TYPES.EXPENSE
      : TRANSACTION_TYPES.INCOME;

  const [type, setType] = useState(defaultType);
  const [label, setLabel] = useState(
    originTransaction?.label
      ? `Régularisation · ${originTransaction.label}`.slice(0, 255)
      : ''
  );
  const [amount, setAmount] = useState('');
  const [category, setCategory] = useState(
    originTransaction?.category || categories[0] || ''
  );
  const [reason, setReason] = useState('');
  const [note, setNote] = useState('');
  const [receipt, setReceipt] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitError, setSubmitError] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    const previousFocus =
      typeof document !== 'undefined' ? document.activeElement : null;
    const dialogElement = dialogRef.current;
    if (dialogElement) {
      const target =
        dialogElement.querySelector('#treasury-reg-amount') || dialogElement;
      if (typeof target.focus === 'function') {
        target.focus();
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
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [isSubmitting, onClose]);

  if (!originTransaction) {
    return null;
  }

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
    const fileName = String(selectedFile.name || '').trim();
    const fileType = String(selectedFile.type || '').trim().toLowerCase();
    const isPdfExt = /\.pdf$/i.test(fileName);
    const hasIncompatibleMime =
      fileType !== '' && fileType !== 'application/pdf';
    if (!isPdfExt || hasIncompatibleMime) {
      setFieldErrors((prev) => ({
        ...prev,
        receipt: 'Seuls les fichiers au format PDF (.pdf) sont acceptés.',
      }));
      if (fileInputRef.current) {
        fileInputRef.current.value = '';
      }
      return;
    }
    if (Number(selectedFile.size) > MAX_RECEIPT_SIZE_BYTES) {
      setFieldErrors((prev) => ({
        ...prev,
        receipt: 'Le fichier PDF dépasse la taille maximale autorisée de 5 Mo.',
      }));
      if (fileInputRef.current) {
        fileInputRef.current.value = '';
      }
      return;
    }
    clearFieldError('receipt');
    setReceipt(fileName);
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (isSubmitting) {
      return;
    }

    setSubmitError('');
    setFieldErrors({});
    setIsSubmitting(true);

    const result = await regularizeTreasuryOperationApi(originTransaction.id, {
      type,
      label,
      amount,
      category,
      reason,
      note,
      receipt,
    });

    if (!result || !result.ok) {
      if (result?.fieldErrors && Object.keys(result.fieldErrors).length > 0) {
        setFieldErrors(result.fieldErrors);
      } else {
        setSubmitError(
          result?.error ||
            'Impossible d’enregistrer cette écriture de régularisation.'
        );
      }
      setIsSubmitting(false);
      return;
    }

    setIsSubmitting(false);
    onSuccess(result);
  };

  const forecastText = computeRegularizationForecast({
    summary,
    type,
    rawAmount: amount,
  });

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
        aria-labelledby="treasury-regularize-modal-title"
      >
        <div className="management-modal__top">
          <span className="management-layout__role-chip">
            Trésorier · Régularisation
          </span>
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
          id="treasury-regularize-modal-title"
          className="management-modal__title"
        >
          Créer une écriture de régularisation
        </h2>
        <p className="management-modal__subtitle">
          L’opération originale verrouillée reste strictement intacte. Une
          nouvelle écriture corrective liée sera ajoutée à la date du jour
          {serverTodayIso ? ` (${serverTodayIso})` : ''}.
        </p>

        {/* Rappel de l'opération originale verrouillée */}
        <div className="treasury-delete-summary">
          <p className="treasury-delete-summary__label">
            Origine #{originTransaction.id} · {originTransaction.label}
          </p>
          <p className="treasury-delete-summary__meta">
            <span>{originTransaction.dateLabel}</span>
            <span aria-hidden="true">·</span>
            <span>{originTransaction.category}</span>
            <span aria-hidden="true">·</span>
            <strong>{originTransaction.signedAmountText}</strong>
            <span aria-hidden="true">·</span>
            <span>Verrouillée</span>
          </p>
        </div>

        <form className="treasury-modal-form" onSubmit={handleSubmit} noValidate>
          <div
            className="treasury-type-toggle"
            role="group"
            aria-label="Sens de la régularisation"
          >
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
              Dépense (correction -)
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
              Recette (correction +)
            </button>
          </div>

          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-reg-label"
            >
              Libellé de la régularisation *
            </label>
            <input
              id="treasury-reg-label"
              type="text"
              className={`management-modal__input ${
                fieldErrors.label ? 'treasury-modal__input--error' : ''
              }`}
              value={label}
              onChange={(event) => {
                setLabel(event.target.value);
                clearFieldError('label');
              }}
              disabled={isSubmitting}
              required
            />
            {fieldErrors.label && (
              <p className="treasury-modal-field__error" role="alert">
                {fieldErrors.label}
              </p>
            )}
          </div>

          <div className="management-modal__grid-2">
            <div className="management-modal__field">
              <label
                className="management-modal__label"
                htmlFor="treasury-reg-amount"
              >
                Montant correctif (DH) *
              </label>
              <input
                id="treasury-reg-amount"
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
                placeholder="50,00"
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
                htmlFor="treasury-reg-category"
              >
                Catégorie *
              </label>
              <select
                id="treasury-reg-category"
                className={`management-modal__select ${
                  fieldErrors.category ? 'treasury-modal__input--error' : ''
                }`}
                value={category}
                onChange={(event) => {
                  setCategory(event.target.value);
                  clearFieldError('category');
                }}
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
          </div>

          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-reg-reason"
            >
              Motif de régularisation (obligatoire) *
            </label>
            <textarea
              id="treasury-reg-reason"
              className={`management-modal__textarea ${
                fieldErrors.reason ? 'treasury-modal__input--error' : ''
              }`}
              rows={3}
              value={reason}
              onChange={(event) => {
                setReason(event.target.value);
                clearFieldError('reason');
              }}
              placeholder="Ex : Écart de caisse constaté après clôture journalière sur la billetterie."
              disabled={isSubmitting}
              required
            />
            {fieldErrors.reason && (
              <p className="treasury-modal-field__error" role="alert">
                {fieldErrors.reason}
              </p>
            )}
          </div>

          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-reg-note"
            >
              Note complémentaire (optionnel)
            </label>
            <input
              id="treasury-reg-note"
              type="text"
              className="management-modal__input"
              value={note}
              onChange={(event) => setNote(event.target.value)}
              placeholder="Référence de justificatif ou PV de contrôle"
              disabled={isSubmitting}
            />
          </div>

          <div className="management-modal__field">
            <label
              className="management-modal__label"
              htmlFor="treasury-reg-receipt"
            >
              Justificatif PDF (optionnel)
            </label>
            <div className="treasury-receipt-field">
              <input
                ref={fileInputRef}
                id="treasury-reg-receipt"
                type="file"
                accept=".pdf,application/pdf"
                className="treasury-receipt-input"
                onChange={handleFileChange}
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
                    onClick={() => {
                      setReceipt('');
                      clearFieldError('receipt');
                      if (fileInputRef.current) {
                        fileInputRef.current.value = '';
                      }
                    }}
                    disabled={isSubmitting}
                  >
                    Retirer
                  </button>
                </div>
              ) : (
                <span className="treasury-receipt-placeholder">
                  Joindre une référence PDF (5 Mo max.)
                </span>
              )}
            </div>
            {fieldErrors.receipt && (
              <p className="treasury-modal-field__error" role="alert">
                {fieldErrors.receipt}
              </p>
            )}
          </div>

          <div className="treasury-forecast-banner" role="status">
            <span className="treasury-info-banner__icon" aria-hidden="true">
              <InfoForecastIcon />
            </span>
            <p className="treasury-info-banner__text">{forecastText}</p>
          </div>

          {submitError && (
            <div className="treasury-error-banner" role="alert">
              <span>{submitError}</span>
            </div>
          )}

          <div className="management-modal__actions">
            <button
              type="submit"
              className="management-modal__submit management-modal__submit--accept"
              disabled={isSubmitting}
            >
              {isSubmitting
                ? 'Enregistrement…'
                : 'Enregistrer la régularisation'}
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

export default TreasuryRegularizeModal;
