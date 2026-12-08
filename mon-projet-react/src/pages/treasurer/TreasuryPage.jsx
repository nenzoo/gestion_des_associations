import { useEffect, useState } from 'react';
import { TRANSACTION_TYPES } from '../../data/treasuryMockData';
import { ROLES } from '../../data/authMockData';
import { useAuth } from '../../context/AuthContext';
import {
  buildTreasuryCsv,
  fetchTreasuryOverview,
} from '../../services/treasuryApiService';
import plusIcon from '../../assets/icons/plus.svg';
import downloadIcon from '../../assets/icons/download.svg';
import TreasuryTransactionModal from './TreasuryTransactionModal';
import TreasuryDeleteModal from './TreasuryDeleteModal';
import '../president/ManagementPages.css';
import './TreasuryPage.css';

const ITEMS_PER_PAGE = 10;

function KpiArrowDownLeftIcon() {
  return (
    <svg
      width="20"
      height="20"
      viewBox="0 0 20 20"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M14.1667 5.83333L5.83333 14.1667M5.83333 14.1667H14.1667M5.83333 14.1667V5.83333"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function KpiArrowUpRightIcon() {
  return (
    <svg
      width="20"
      height="20"
      viewBox="0 0 20 20"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M5.83333 14.1667L14.1667 5.83333M14.1667 5.83333H5.83333M14.1667 5.83333V14.1667"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function KpiWalletIcon() {
  return (
    <svg
      width="20"
      height="20"
      viewBox="0 0 18 18"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M14.25 5.25V3C14.25 2.80109 14.171 2.61032 14.0303 2.46967C13.8897 2.32902 13.6989 2.25 13.5 2.25H3.75C3.35218 2.25 2.97064 2.40804 2.68934 2.68934C2.40804 2.97064 2.25 3.35218 2.25 3.75M14.25 5.25H3.75C3.35218 5.25 2.97064 5.09196 2.68934 4.81066C2.40804 4.52936 2.25 4.14782 2.25 3.75M14.25 5.25H15C15.1989 5.25 15.3897 5.32902 15.5303 5.46967C15.671 5.61032 15.75 5.80109 15.75 6V9M2.25 3.75V14.25C2.25 14.6478 2.40804 15.0294 2.68934 15.3107C2.97064 15.592 3.35218 15.75 3.75 15.75H15C15.1989 15.75 15.3897 15.671 15.5303 15.5303C15.671 15.3897 15.75 15.1989 15.75 15V12M15.75 9H13.5C13.1022 9 12.7206 9.15804 12.4393 9.43934C12.158 9.72064 12 10.1022 12 10.5C12 10.8978 12.158 11.2794 12.4393 11.5607C12.7206 11.842 13.1022 12 13.5 12H15.75M15.75 9C15.9489 9 16.1397 9.07902 16.2803 9.21967C16.421 9.36032 16.5 9.55109 16.5 9.75V11.25C16.5 11.4489 16.421 11.6397 16.2803 11.7803C16.1397 11.921 15.9489 12 15.75 12"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
      />
    </svg>
  );
}

function InfoBannerIcon() {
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

function formatTransactionsCountLabel(filteredCount, academicYearLabel) {
  const safeCount = Number(filteredCount) || 0;
  const noun = safeCount <= 1 ? 'transaction' : 'transactions';
  return `${safeCount} ${noun} · ${academicYearLabel}`;
}

function TreasuryPage() {
  const { user } = useAuth();
  const [searchQuery, setSearchQuery] = useState('');
  const [typeFilter, setTypeFilter] = useState('ALL');
  const [periodFilter, setPeriodFilter] = useState('ALL');
  const [currentPage, setCurrentPage] = useState(1);
  const [feedbackMessage, setFeedbackMessage] = useState('');
  const [errorBanner, setErrorBanner] = useState(null);
  const [transactionModal, setTransactionModal] = useState(null);
  const [deleteModalTransaction, setDeleteModalTransaction] = useState(null);
  const [overview, setOverview] = useState(null);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState(null);
  const [reloadKey, setReloadKey] = useState(0);

  const canEdit =
    user?.role === ROLES.TREASURER || user?.roleCode === 'TRESORIER';
  const isReadOnly =
    user?.role === ROLES.PRESIDENT || user?.roleCode === 'PRESIDENT';

  useEffect(() => {
    let active = true;
    fetchTreasuryOverview({
      search: searchQuery,
      typeFilter,
      period: periodFilter,
    }).then((result) => {
      if (!active) {
        return;
      }
      if (result.ok) {
        setOverview(result);
        setLoadError(null);
      } else {
        setLoadError(
          result.error ||
            'Impossible de charger ou d’actualiser les données de trésorerie.'
        );
      }
      setIsLoading(false);
    });
    return () => {
      active = false;
    };
  }, [searchQuery, typeFilter, periodFilter, reloadKey]);

  if (loadError && !overview) {
    return (
      <section
        className="treasury-page"
        data-treasury-mode="denied"
        aria-label="Accès trésorerie refusé"
      >
        <div className="treasury-error-banner" role="alert">
          <span>{loadError}</span>
        </div>
      </section>
    );
  }

  if (isLoading || !overview) {
    return (
      <section
        className="treasury-page"
        data-treasury-mode={canEdit ? 'edit' : 'readonly'}
        aria-label="Chargement de la trésorerie"
      >
        <div className="treasury-empty-state" role="status">
          <p className="treasury-empty-state__title">
            Chargement de la trésorerie…
          </p>
        </div>
      </section>
    );
  }

  const transactions = overview.transactions || [];
  const totalPages = Math.max(1, Math.ceil(transactions.length / ITEMS_PER_PAGE));
  const safePage = Math.min(currentPage, totalPages);
  const startIndex = (safePage - 1) * ITEMS_PER_PAGE;
  const paginatedTransactions = transactions.slice(
    startIndex,
    startIndex + ITEMS_PER_PAGE
  );
  const pageNumbers = Array.from({ length: totalPages }, (_, idx) => idx + 1);

  const hasActiveFilters =
    Boolean(searchQuery.trim()) ||
    typeFilter !== 'ALL' ||
    periodFilter !== 'ALL';

  const handleSearchChange = (event) => {
    setSearchQuery(event.target.value);
    setCurrentPage(1);
  };

  const handleTypeFilterChange = (event) => {
    setTypeFilter(event.target.value);
    setCurrentPage(1);
  };

  const handlePeriodFilterChange = (event) => {
    setPeriodFilter(event.target.value);
    setCurrentPage(1);
  };

  const handleResetFilters = () => {
    setSearchQuery('');
    setTypeFilter('ALL');
    setPeriodFilter('ALL');
    setCurrentPage(1);
  };

  const handleOpenCreateModal = () => {
    if (!canEdit) {
      return;
    }
    setErrorBanner(null);
    setTransactionModal({ mode: 'create', transaction: null });
  };

  const handleOpenEditModal = (transaction) => {
    if (!canEdit || !transaction) {
      return;
    }
    setErrorBanner(null);
    setTransactionModal({ mode: 'edit', transaction });
  };

  const handleOpenDeleteModal = (transaction) => {
    if (!canEdit || !transaction) {
      return;
    }
    setErrorBanner(null);
    setDeleteModalTransaction(transaction);
  };

  const handleTransactionSuccess = (result) => {
    setTransactionModal(null);
    setErrorBanner(null);
    setFeedbackMessage(result.message || 'Transaction enregistrée.');
    setReloadKey((k) => k + 1);
  };

  const handleDeleteSuccess = (result) => {
    const remainingAfterDelete = Math.max(0, transactions.length - 1);
    const nextTotalPages = Math.max(
      1,
      Math.ceil(remainingAfterDelete / ITEMS_PER_PAGE)
    );
    setDeleteModalTransaction(null);
    setErrorBanner(null);
    setFeedbackMessage(result.message || 'Transaction supprimée.');
    setCurrentPage((prev) => Math.min(prev, nextTotalPages));
    setReloadKey((k) => k + 1);
  };

  const handleCriticalError = (criticalError) => {
    setErrorBanner(criticalError);
  };

  const handleExportCsv = () => {
    setErrorBanner(null);
    setFeedbackMessage('');

    const csvContent = buildTreasuryCsv(transactions);
    if (!csvContent) {
      setErrorBanner({
        message: 'Impossible d’exporter les transactions au format CSV.',
        critical: false,
      });
      return;
    }

    const filename = 'agora-tresorerie-2026-2027.csv';
    try {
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

      const exportedCount = Math.max(
        0,
        csvContent.trim().split('\n').length - 1
      );
      const noun = exportedCount <= 1 ? 'transaction' : 'transactions';
      setFeedbackMessage(
        `Export CSV téléchargé (${filename} · ${exportedCount} ${noun}).`
      );
    } catch {
      setErrorBanner({
        message:
          'Le téléchargement du fichier CSV a échoué dans ce navigateur.',
        critical: false,
      });
    }
  };

  return (
    <div
      className="treasury-page"
      data-treasury-mode={canEdit ? 'edit' : 'readonly'}
      data-node-id={canEdit ? '2:60817' : '2:61207'}
    >
      {/* 1. En-tête de page adaptatif (2:60818 Trésorier / 2:61208 Présidente) */}
      <div
        className="management-page-header"
        data-node-id={canEdit ? '2:60818' : '2:61208'}
      >
        <p
          className="management-page-header__eyebrow"
          data-node-id={canEdit ? '2:60819' : '2:61209'}
        >
          {canEdit
            ? overview.meta.editEyebrowText
            : overview.meta.readOnlyEyebrowText}
        </p>

        <div
          className="management-page-header__row treasury-header__row"
          data-node-id={canEdit ? '2:60820' : '2:61210'}
        >
          <div
            className="management-page-header__intro"
            data-node-id={canEdit ? '2:60821' : '2:61211'}
          >
            <h1
              className="management-page-header__title"
              data-node-id={canEdit ? '2:60822' : '2:61212'}
            >
              {overview.meta.titleText}
            </h1>
            <p
              className="management-page-header__subtitle"
              data-node-id={canEdit ? '2:60823' : '2:61213'}
            >
              {overview.meta.subtitleText}
            </p>
          </div>

          {canEdit ? (
            <button
              type="button"
              className="management-btn-primary treasury-add-btn"
              onClick={handleOpenCreateModal}
              data-node-id="2:60824"
            >
              <img
                src={plusIcon}
                alt=""
                className="management-btn-primary__icon"
                data-node-id="2:63708"
              />
              <span data-node-id="2:60826">Ajouter une transaction</span>
            </button>
          ) : (
            <span
              className="treasury-readonly-badge"
              data-node-id="2:61214"
            >
              Lecture seule
            </span>
          )}
        </div>
      </div>

      {/* 2. Bandeau informatif rôle-dépendant (2:60827 Édition / 2:61216 Lecture seule) */}
      <div
        className="treasury-info-banner"
        role="note"
        data-node-id={canEdit ? '2:60827' : '2:61216'}
      >
        <span className="treasury-info-banner__icon" aria-hidden="true">
          <InfoBannerIcon />
        </span>
        <p
          className="treasury-info-banner__text"
          data-node-id={canEdit ? '2:60829' : '2:61218'}
        >
          {canEdit
            ? overview.meta.editBannerText
            : overview.meta.readOnlyBannerText}
        </p>
      </div>

      {/* Bandeau de retour succès (ex : export CSV) */}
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

      {/* Bandeau d'erreur (rechargement échoué ou erreur d'action, sans effacer les données valides) */}
      {(errorBanner || loadError) && (
        <div
          className={`treasury-error-banner ${
            errorBanner?.critical ? 'treasury-error-banner--critical' : ''
          }`}
          role="alert"
        >
          <span>{errorBanner ? errorBanner.message : loadError}</span>
          <button
            type="button"
            className="treasury-error-banner__close"
            onClick={() => {
              setErrorBanner(null);
              setLoadError(null);
            }}
            aria-label="Fermer le message d’erreur"
          >
            ✕
          </button>
        </div>
      )}

      {/* 3. Synthèse financière : 3 cartes KPI (2:60830 / 2:61219) */}
      <section
        className="treasury-kpi-grid"
        aria-label="Synthèse financière"
        data-node-id={canEdit ? '2:60830' : '2:61219'}
      >
        {/* KPI 1 : Recettes */}
        <article
          className="treasury-kpi-card"
          data-node-id={canEdit ? '2:60831' : '2:61220'}
        >
          <div className="treasury-kpi-card__header">
            <span className="treasury-kpi-card__label">Recettes</span>
            <span
              className="treasury-kpi-card__icon treasury-kpi-card__icon--income"
              aria-hidden="true"
            >
              <KpiArrowDownLeftIcon />
            </span>
          </div>
          <p className="treasury-kpi-card__value">
            {overview.summary.totalIncomeText}
          </p>
          <p className="treasury-kpi-card__note">
            {overview.summary.incomeCountText}
          </p>
        </article>

        {/* KPI 2 : Dépenses */}
        <article
          className="treasury-kpi-card"
          data-node-id={canEdit ? '2:60837' : '2:61226'}
        >
          <div className="treasury-kpi-card__header">
            <span className="treasury-kpi-card__label">Dépenses</span>
            <span
              className="treasury-kpi-card__icon treasury-kpi-card__icon--expense"
              aria-hidden="true"
            >
              <KpiArrowUpRightIcon />
            </span>
          </div>
          <p className="treasury-kpi-card__value">
            {overview.summary.totalExpenseText}
          </p>
          <p className="treasury-kpi-card__note">
            {overview.summary.expenseCountText}
          </p>
        </article>

        {/* KPI 3 : Solde disponible */}
        <article
          className="treasury-kpi-card"
          data-node-id={canEdit ? '2:60843' : '2:61232'}
        >
          <div className="treasury-kpi-card__header">
            <span className="treasury-kpi-card__label">Solde disponible</span>
            <span
              className="treasury-kpi-card__icon treasury-kpi-card__icon--balance"
              aria-hidden="true"
            >
              <KpiWalletIcon />
            </span>
          </div>
          <p className="treasury-kpi-card__value">
            {overview.summary.availableBalanceText}
          </p>
          <p className="treasury-kpi-card__note">
            {overview.summary.balanceNoteText}
          </p>
        </article>
      </section>

      {/* 4. Graphique mensuel Recettes & dépenses (2:60849 / 2:61238) */}
      <section
        className="treasury-chart-card"
        aria-label="Graphique mensuel recettes et dépenses"
        data-node-id={canEdit ? '2:60849' : '2:61238'}
      >
        <h2
          className="treasury-chart-card__title"
          data-node-id={canEdit ? '2:60850' : '2:61239'}
        >
          Recettes &amp; dépenses
        </h2>

        <div
          className="treasury-chart-legend"
          data-node-id={canEdit ? '2:60851' : '2:61240'}
        >
          <span className="treasury-chart-legend__item">
            <span
              className="treasury-chart-legend__dot treasury-chart-legend__dot--income"
              aria-hidden="true"
            />
            <span>Recettes</span>
          </span>
          <span className="treasury-chart-legend__item">
            <span
              className="treasury-chart-legend__dot treasury-chart-legend__dot--expense"
              aria-hidden="true"
            />
            <span>Dépenses</span>
          </span>
        </div>

        <div
          className="treasury-chart-bars"
          data-node-id={canEdit ? '2:60858' : '2:61247'}
        >
          {overview.monthlyChart.length === 0 ? (
            <p className="treasury-chart-card__note">
              Aucune donnée mensuelle enregistrée pour le moment.
            </p>
          ) : (
            overview.monthlyChart.map((month) => (
              <div key={month.key} className="treasury-chart-month">
                <div className="treasury-chart-month__values">
                  <div className="treasury-chart-bar-col">
                    <span className="treasury-chart-bar-col__value treasury-chart-bar-col__value--income">
                      {month.incomeText}
                    </span>
                    <div
                      className="treasury-chart-bar treasury-chart-bar--income"
                      style={{ height: `${month.incomeHeightPx}px` }}
                      role="img"
                      aria-label={`${month.label} — Recettes : ${month.incomeText}`}
                    />
                  </div>

                  <div className="treasury-chart-bar-col">
                    <span className="treasury-chart-bar-col__value treasury-chart-bar-col__value--expense">
                      {month.expenseText}
                    </span>
                    <div
                      className="treasury-chart-bar treasury-chart-bar--expense"
                      style={{ height: `${month.expenseHeightPx}px` }}
                      role="img"
                      aria-label={`${month.label} — Dépenses : ${month.expenseText}`}
                    />
                  </div>
                </div>
                <span className="treasury-chart-month__label">{month.label}</span>
              </div>
            ))
          )}
        </div>

        <p
          className="treasury-chart-card__note"
          data-node-id={canEdit ? '2:60886' : '2:61275'}
        >
          {overview.meta.chartPeriodNote}
        </p>
      </section>

      {/* 5. En-tête du journal + bouton Exporter (masqué sous 768 px) */}
      <div
        className="treasury-journal-header"
        data-node-id={canEdit ? '2:60887' : '2:61276'}
      >
        <h2
          className="treasury-journal-header__title"
          data-node-id={canEdit ? '2:60888' : '2:61277'}
        >
          Toutes les transactions
        </h2>

        <button
          type="button"
          className="management-btn-outline treasury-export-btn"
          onClick={handleExportCsv}
          data-node-id={canEdit ? '2:60889' : '2:61278'}
        >
          <img
            src={downloadIcon}
            alt=""
            className="management-btn-outline__icon"
          />
          <span>Exporter</span>
        </button>
      </div>

      {/* 6. Recherche et filtre par type (2:60892 / 2:61281) */}
      <div
        className="management-toolbar treasury-toolbar"
        data-node-id={canEdit ? '2:60892' : '2:61281'}
      >
        <label className="management-search-box treasury-search-box">
          <span className="management-search-box__icon" aria-hidden="true">
            <SearchFieldIcon />
          </span>
          <input
            type="search"
            className="management-search-box__input"
            value={searchQuery}
            onChange={handleSearchChange}
            placeholder="Rechercher une opération"
            aria-label="Rechercher une opération"
          />
        </label>

        <select
          className="management-filter-select treasury-type-filter"
          value={typeFilter}
          onChange={handleTypeFilterChange}
          aria-label="Filtrer par type d’opération"
          data-node-id={canEdit ? '2:60896' : '2:61285'}
        >
          <option value="ALL">Toutes les opérations</option>
          <option value={TRANSACTION_TYPES.INCOME}>Recettes uniquement</option>
          <option value={TRANSACTION_TYPES.EXPENSE}>Dépenses uniquement</option>
        </select>

        {overview.periods.length > 0 && (
          <select
            className="management-filter-select treasury-type-filter"
            value={periodFilter}
            onChange={handlePeriodFilterChange}
            aria-label="Filtrer par période"
          >
            <option value="ALL">Toutes les périodes</option>
            {overview.periods.map((p) => (
              <option key={p.value} value={p.value}>
                {p.label}
              </option>
            ))}
          </select>
        )}
      </div>

      {/* 7. Tableau Bureau / Cartes Mobile ou États vides */}
      {paginatedTransactions.length === 0 ? (
        <div className="treasury-empty-state" role="status">
          <p className="treasury-empty-state__title">
            {overview.totalCount === 0
              ? 'Aucune transaction enregistrée pour le moment.'
              : 'Aucune opération ne correspond à vos critères.'}
          </p>
          <p className="treasury-empty-state__text">
            {overview.totalCount === 0
              ? 'Les recettes et dépenses ajoutées apparaîtront ici avec le recalcul automatique du solde.'
              : 'Modifiez votre recherche ou réinitialisez le filtre pour afficher toutes les opérations.'}
          </p>
          {hasActiveFilters && (
            <button
              type="button"
              className="management-btn-outline"
              onClick={handleResetFilters}
            >
              Réinitialiser les filtres
            </button>
          )}
        </div>
      ) : (
        <>
          {/* Tableau Bureau (2:60898 Trésorier / 2:61287 Présidente) */}
          <div
            className="treasury-table"
            role="table"
            aria-label="Journal des transactions"
            data-node-id={canEdit ? '2:60898' : '2:61287'}
          >
            <div className="treasury-table__header" role="row">
              <span role="columnheader">Date</span>
              <span role="columnheader">Libellé</span>
              <span role="columnheader">Catégorie</span>
              <span role="columnheader">Montant</span>
              <span role="columnheader">
                {canEdit ? 'Actions' : 'Type'}
              </span>
            </div>

            {paginatedTransactions.map((trx) => {
              const isIncome = trx.type === TRANSACTION_TYPES.INCOME;
              return (
                <div
                  key={trx.id}
                  className="treasury-table__row"
                  role="row"
                >
                  <span
                    className="treasury-table__date"
                    role="cell"
                  >
                    {trx.dateLabel}
                  </span>
                  <span
                    className="treasury-table__label"
                    role="cell"
                  >
                    {trx.label}
                  </span>
                  <span
                    className="treasury-table__category"
                    role="cell"
                  >
                    {trx.category}
                  </span>
                  <span
                    className={`treasury-amount ${
                      isIncome
                        ? 'treasury-amount--income'
                        : 'treasury-amount--expense'
                    }`}
                    role="cell"
                  >
                    {trx.signedAmountText}
                  </span>
                  <div className="treasury-table__end-cell" role="cell">
                    {canEdit ? (
                      <div className="treasury-row-actions">
                        <button
                          type="button"
                          className="treasury-action-btn treasury-action-btn--edit"
                          onClick={() => handleOpenEditModal(trx)}
                        >
                          Modifier
                        </button>
                        <button
                          type="button"
                          className="treasury-action-btn treasury-action-btn--delete"
                          onClick={() => handleOpenDeleteModal(trx)}
                        >
                          Supprimer
                        </button>
                      </div>
                    ) : (
                      <span
                        className={`treasury-type-badge ${
                          isIncome
                            ? 'treasury-type-badge--income'
                            : 'treasury-type-badge--expense'
                        }`}
                      >
                        {trx.typeLabel}
                      </span>
                    )}
                  </div>
                </div>
              );
            })}
          </div>

          {/* Cartes Mobile (2:61081 Trésorier / 2:61451 Présidente) */}
          <div
            className="treasury-mobile-list"
            data-node-id={canEdit ? '2:61081' : '2:61451'}
          >
            {paginatedTransactions.map((trx) => {
              const isIncome = trx.type === TRANSACTION_TYPES.INCOME;
              return (
                <article key={trx.id} className="treasury-mobile-card">
                  <p className="treasury-mobile-card__date">{trx.dateLabel}</p>
                  <p className="treasury-mobile-card__meta">
                    Libellé : {trx.label}
                  </p>
                  <p className="treasury-mobile-card__meta">
                    Catégorie : {trx.category}
                  </p>
                  <p
                    className={`treasury-amount ${
                      isIncome
                        ? 'treasury-amount--income'
                        : 'treasury-amount--expense'
                    }`}
                  >
                    {trx.signedAmountText}
                  </p>

                  {canEdit ? (
                    <div className="treasury-row-actions">
                      <button
                        type="button"
                        className="treasury-action-btn treasury-action-btn--edit"
                        onClick={() => handleOpenEditModal(trx)}
                      >
                        Modifier
                      </button>
                      <button
                        type="button"
                        className="treasury-action-btn treasury-action-btn--delete"
                        onClick={() => handleOpenDeleteModal(trx)}
                      >
                        Supprimer
                      </button>
                    </div>
                  ) : (
                    isReadOnly && (
                      <span
                        className={`treasury-type-badge ${
                          isIncome
                            ? 'treasury-type-badge--income'
                            : 'treasury-type-badge--expense'
                        }`}
                      >
                        {trx.typeLabel}
                      </span>
                    )
                  )}
                </article>
              );
            })}
          </div>
        </>
      )}

      {/* 8. Pagination (2:60977 / 2:61348) */}
      <div
        className="treasury-pagination"
        data-node-id={canEdit ? '2:60977' : '2:61348'}
      >
        <p className="treasury-pagination__info">
          {formatTransactionsCountLabel(
            overview.filteredCount,
            overview.meta.academicYearLabel
          )}
        </p>

        <div
          className="treasury-pagination__pages"
          role="navigation"
          aria-label="Pagination des transactions"
        >
          <button
            type="button"
            className="treasury-page-btn"
            onClick={() => setCurrentPage(Math.max(1, safePage - 1))}
            disabled={safePage <= 1}
            aria-label="Page précédente"
          >
            ←
          </button>

          {pageNumbers.map((pageNum) => (
            <button
              key={pageNum}
              type="button"
              className={`treasury-page-btn ${
                pageNum === safePage ? 'treasury-page-btn--active' : ''
              }`}
              onClick={() => setCurrentPage(pageNum)}
              aria-current={pageNum === safePage ? 'page' : undefined}
            >
              {pageNum}
            </button>
          ))}

          <button
            type="button"
            className="treasury-page-btn"
            onClick={() => setCurrentPage(Math.min(totalPages, safePage + 1))}
            disabled={safePage >= totalPages}
            aria-label="Page suivante"
          >
            →
          </button>
        </div>
      </div>

      {/* 9. Modales CRUD réservées strictement au Trésorier (jamais montées pour la Présidente) */}
      {canEdit && transactionModal && (
        <TreasuryTransactionModal
          key={
            transactionModal.mode === 'edit' && transactionModal.transaction
              ? `edit-${transactionModal.transaction.id}`
              : 'create'
          }
          mode={transactionModal.mode}
          initialTransaction={transactionModal.transaction}
          categories={overview.categories}
          summary={overview.summary}
          onClose={() => setTransactionModal(null)}
          onSuccess={handleTransactionSuccess}
          onCriticalError={handleCriticalError}
        />
      )}

      {canEdit && deleteModalTransaction && (
        <TreasuryDeleteModal
          transaction={deleteModalTransaction}
          summary={overview.summary}
          onClose={() => setDeleteModalTransaction(null)}
          onSuccess={handleDeleteSuccess}
          onCriticalError={handleCriticalError}
        />
      )}
    </div>
  );
}

export default TreasuryPage;
