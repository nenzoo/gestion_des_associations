import { MEMBERSHIP_STATUS, ROLES } from '../data/authMockData.js';
import { MEMBER_BADGE_STATUS } from '../data/managementMockData.js';
import {
  INITIAL_TREASURY_TRANSACTIONS,
  TRANSACTION_TYPE_LABELS,
  TRANSACTION_TYPES,
  TREASURY_CATEGORIES,
  TREASURY_REFERENCE_META,
  TREASURY_TRANSACTIONS_STORAGE_KEY,
} from '../data/treasuryMockData.js';
import { getCurrentUser } from './authService.js';
import {
  isMemberInactiveOrRevoked,
  recordTreasuryBoardActivity,
  resolveAuthoritativeMember,
} from './managementService.js';

/**
 * Service de Trésorerie (simulation Frontend persistante).
 * Préparé pour le remplacement futur par des appels API Laravel :
 * - GET    /api/treasury/overview
 * - POST   /api/treasury/transactions
 * - PUT    /api/treasury/transactions/{id}
 * - DELETE /api/treasury/transactions/{id}
 * - GET    /api/treasury/transactions/export
 *
 * Règles métier appliquées :
 * - Lecture autorisée uniquement aux membres actifs ayant le rôle TRESORIER ou PRESIDENT.
 * - Écriture (création, modification, suppression) autorisée exclusivement au rôle TRESORIER.
 * - Le Secrétaire général, les étudiants membres, l'administrateur, les visiteurs et les
 *   membres révoqués ou non acceptés sont bloqués en lecture et en écriture.
 */

const MAX_CHART_BAR_HEIGHT_PX = 140;

let fallbackTransactionCounter = 0;

function getSafeLocalStorage() {
  try {
    if (typeof window === 'undefined' || !window || !window.localStorage) {
      return null;
    }
    return window.localStorage;
  } catch {
    return null;
  }
}

function readRawStorageItem(key) {
  try {
    const storage = getSafeLocalStorage();
    if (!storage) {
      return {
        ok: false,
        exists: false,
        value: null,
        code: 'STORAGE_READ_ERROR',
        error:
          'Impossible de lire l’état actuel des transactions dans le stockage local.',
      };
    }
    const raw = storage.getItem(key);
    return {
      ok: true,
      exists: raw !== null,
      value: raw,
    };
  } catch {
    return {
      ok: false,
      exists: false,
      value: null,
      code: 'STORAGE_READ_ERROR',
      error:
        'Impossible de lire l’état actuel des transactions dans le stockage local.',
    };
  }
}

function readStorageJson(key, fallback) {
  try {
    const storage = getSafeLocalStorage();
    if (!storage) {
      return fallback;
    }
    const raw = storage.getItem(key);
    return raw ? JSON.parse(raw) : fallback;
  } catch {
    return fallback;
  }
}

function writeStorageJson(key, value) {
  try {
    const storage = getSafeLocalStorage();
    if (!storage) {
      return {
        ok: false,
        code: 'STORAGE_WRITE_ERROR',
        error:
          'Impossible d’enregistrer les données de trésorerie dans le stockage local.',
      };
    }
    if (value === null || value === undefined) {
      storage.removeItem(key);
    } else {
      storage.setItem(key, JSON.stringify(value));
    }
    return { ok: true };
  } catch {
    return {
      ok: false,
      code: 'STORAGE_WRITE_ERROR',
      error:
        'Impossible d’enregistrer les données de trésorerie dans le stockage local.',
    };
  }
}

function restoreRawStorageItem(key, previousSnapshot) {
  if (!previousSnapshot || !previousSnapshot.ok) {
    return {
      ok: false,
      code: 'ROLLBACK_FAILED',
    };
  }

  try {
    const storage = getSafeLocalStorage();
    if (!storage) {
      return {
        ok: false,
        code: 'ROLLBACK_FAILED',
      };
    }
    if (!previousSnapshot.exists || previousSnapshot.value === null) {
      storage.removeItem(key);
    } else {
      storage.setItem(key, previousSnapshot.value);
    }
    return { ok: true };
  } catch {
    return {
      ok: false,
      code: 'ROLLBACK_FAILED',
    };
  }
}

function generateTransactionId(existingIdsSet) {
  let candidateId;
  do {
    if (
      typeof globalThis.crypto !== 'undefined' &&
      typeof globalThis.crypto.randomUUID === 'function'
    ) {
      candidateId = `trx-${globalThis.crypto.randomUUID()}`;
    } else {
      fallbackTransactionCounter += 1;
      candidateId = `trx-${Date.now()}-${fallbackTransactionCounter}`;
    }
  } while (existingIdsSet.has(candidateId));
  return candidateId;
}

/**
 * Vérifie strictement qu'une chaîne correspond à une date calendaire réelle
 * au format exact YYYY-MM-DD, sans report automatique de jour ou de mois.
 */
export function isValidIsoCalendarDate(rawDate) {
  if (typeof rawDate !== 'string') {
    return false;
  }

  const trimmed = rawDate.trim();
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trimmed);
  if (!match) {
    return false;
  }

  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);

  if (
    year < 2000 ||
    year > 2100 ||
    month < 1 ||
    month > 12 ||
    day < 1 ||
    day > 31
  ) {
    return false;
  }

  const dateObj = new Date(Date.UTC(year, month - 1, day));
  return (
    dateObj.getUTCFullYear() === year &&
    dateObj.getUTCMonth() === month - 1 &&
    dateObj.getUTCDate() === day
  );
}

/**
 * Règle unique de normalisation et validation des montants pour la création et la modification.
 * - Accepte un number ou une string numérique au format entier ou décimal (avec '.' ou ',' et au plus 2 décimales).
 * - Exige Number.isFinite(amount) && amount > 0 après conversion.
 */
export function parseAndValidateTreasuryAmount(rawAmount) {
  if (typeof rawAmount === 'number') {
    if (
      !Number.isFinite(rawAmount) ||
      rawAmount <= 0 ||
      Math.abs(rawAmount * 100 - Math.round(rawAmount * 100)) >= 1e-6
    ) {
      return {
        ok: false,
        field: 'amount',
        code: 'INVALID_AMOUNT',
        error:
          'Le montant doit être un nombre valide strictement supérieur à 0 DH (ex: 120 ou 45,50).',
      };
    }

    return {
      ok: true,
      amount: Math.round(rawAmount * 100) / 100,
    };
  }

  if (typeof rawAmount === 'string') {
    const cleaned = rawAmount.replace(/\u202f|\u00a0/g, '').trim();
    if (!/^\d+(?:[.,]\d{1,2})?$/.test(cleaned)) {
      return {
        ok: false,
        field: 'amount',
        code: 'INVALID_AMOUNT',
        error:
          'Le montant doit être un nombre valide strictement supérieur à 0 DH (ex: 120 ou 45,50).',
      };
    }

    const parsed = Number(cleaned.replace(',', '.'));
    if (!Number.isFinite(parsed) || parsed <= 0) {
      return {
        ok: false,
        field: 'amount',
        code: 'INVALID_AMOUNT',
        error:
          'Le montant doit être un nombre valide strictement supérieur à 0 DH (ex: 120 ou 45,50).',
      };
    }

    return {
      ok: true,
      amount: Math.round(parsed * 100) / 100,
    };
  }

  return {
    ok: false,
    field: 'amount',
    code: 'INVALID_AMOUNT',
    error:
      'Le montant doit être un nombre valide strictement supérieur à 0 DH (ex: 120 ou 45,50).',
  };
}

function normalizeTransactionType(rawType) {
  if (typeof rawType !== 'string') {
    return null;
  }
  const upper = rawType
    .trim()
    .toUpperCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');

  if (upper === TRANSACTION_TYPES.EXPENSE || upper === 'DEPENSE') {
    return TRANSACTION_TYPES.EXPENSE;
  }
  if (upper === TRANSACTION_TYPES.INCOME || upper === 'RECETTE') {
    return TRANSACTION_TYPES.INCOME;
  }
  return null;
}

const FRENCH_SHORT_MONTHS = [
  'janv.',
  'févr.',
  'mars',
  'avr.',
  'mai',
  'juin',
  'juil.',
  'août',
  'sept.',
  'oct.',
  'nov.',
  'déc.',
];

export function formatFrenchShortDateLabel(dateIso) {
  if (!isValidIsoCalendarDate(dateIso)) {
    return String(dateIso || '');
  }
  const [yearStr, monthStr, dayStr] = dateIso.trim().split('-');
  const year = Number(yearStr);
  const monthIndex = Number(monthStr) - 1;
  const day = Number(dayStr);
  return `${day} ${FRENCH_SHORT_MONTHS[monthIndex]} ${year}`;
}

export function formatTreasuryCurrency(
  amount,
  { fractionDigits = 2, withSign = false, type = null } = {}
) {
  const numeric = Number(amount);
  const safeAmount = Number.isFinite(numeric)
    ? Math.round(numeric * 100) / 100
    : 0;
  const absValue = Math.abs(safeAmount);

  const formattedNumber = new Intl.NumberFormat('fr-FR', {
    minimumFractionDigits: fractionDigits,
    maximumFractionDigits: fractionDigits,
  })
    .format(absValue)
    .replace(/\u202f|\u00a0/g, ' ');

  if (withSign && type) {
    const prefix = type === TRANSACTION_TYPES.INCOME ? '+' : '−';
    return `${prefix}${formattedNumber} DH`;
  }

  if (safeAmount < 0) {
    return `−${formattedNumber} DH`;
  }

  return `${formattedNumber} DH`;
}

function formatCompactActivityAmount(amount) {
  const numeric = Number(amount);
  const safeAmount = Number.isFinite(numeric)
    ? Math.round(numeric * 100) / 100
    : 0;
  const absValue = Math.abs(safeAmount);
  const hasCents = Math.abs(absValue - Math.round(absValue)) >= 0.005;

  const formattedNumber = new Intl.NumberFormat('fr-FR', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: hasCents ? 2 : 0,
  })
    .format(absValue)
    .replace(/\u202f|\u00a0/g, ' ');

  return `${formattedNumber} DH`;
}

/**
 * Valide intégralement les champs d'une transaction avant création ou modification.
 */
export function validateTreasuryTransactionPayload(formData = {}) {
  if (!formData || typeof formData !== 'object') {
    return {
      ok: false,
      field: 'form',
      code: 'INVALID_PAYLOAD',
      error: 'Les données de la transaction sont invalides.',
    };
  }

  const normalizedType = normalizeTransactionType(formData.type);
  if (!normalizedType) {
    return {
      ok: false,
      field: 'type',
      code: 'INVALID_TYPE',
      error: 'Le type de transaction (Dépense ou Recette) est invalide.',
    };
  }

  const cleanLabel = String(formData.label ?? '').trim();
  if (!cleanLabel) {
    return {
      ok: false,
      field: 'label',
      code: 'INVALID_LABEL',
      error: 'Le libellé de la transaction est obligatoire.',
    };
  }

  const amountValidation = parseAndValidateTreasuryAmount(formData.amount);
  if (!amountValidation.ok) {
    return amountValidation;
  }

  const rawDate =
    formData.dateIso !== undefined ? formData.dateIso : formData.dateInput;
  const cleanDateIso = typeof rawDate === 'string' ? rawDate.trim() : '';
  if (!isValidIsoCalendarDate(cleanDateIso)) {
    return {
      ok: false,
      field: 'dateIso',
      code: 'INVALID_DATE',
      error:
        'La date de la transaction doit être une date calendaire valide au format YYYY-MM-DD.',
    };
  }

  const cleanCategory = String(formData.category ?? '').trim();
  if (!cleanCategory || !TREASURY_CATEGORIES.includes(cleanCategory)) {
    return {
      ok: false,
      field: 'category',
      code: 'INVALID_CATEGORY',
      error: 'La catégorie sélectionnée est invalide.',
    };
  }

  const cleanNote = String(formData.note ?? '').trim();
  const cleanReceipt = String(formData.receipt ?? '').trim();

  return {
    ok: true,
    data: {
      type: normalizedType,
      typeLabel: TRANSACTION_TYPE_LABELS[normalizedType],
      label: cleanLabel,
      amount: amountValidation.amount,
      dateIso: cleanDateIso,
      dateLabel: formatFrenchShortDateLabel(cleanDateIso),
      category: cleanCategory,
      note: cleanNote,
      receipt: cleanReceipt,
    },
  };
}

function enrichTransactionItem(item) {
  if (!item || typeof item !== 'object' || !item.id) {
    return null;
  }

  const normalizedType =
    normalizeTransactionType(item.type) || TRANSACTION_TYPES.EXPENSE;
  const amountResult = parseAndValidateTreasuryAmount(item.amount);
  const safeAmount = amountResult.ok ? amountResult.amount : 0;
  const safeDateIso = isValidIsoCalendarDate(item.dateIso)
    ? item.dateIso.trim()
    : '2026-11-07';

  return {
    id: String(item.id),
    type: normalizedType,
    typeLabel: TRANSACTION_TYPE_LABELS[normalizedType],
    label: String(item.label || '').trim(),
    category: TREASURY_CATEGORIES.includes(String(item.category || '').trim())
      ? String(item.category).trim()
      : TREASURY_CATEGORIES[0],
    amount: safeAmount,
    amountText: formatTreasuryCurrency(safeAmount, { fractionDigits: 2 }),
    signedAmountText: formatTreasuryCurrency(safeAmount, {
      fractionDigits: 2,
      withSign: true,
      type: normalizedType,
    }),
    dateIso: safeDateIso,
    dateLabel: item.dateLabel || formatFrenchShortDateLabel(safeDateIso),
    note: String(item.note ?? '').trim(),
    receipt: String(item.receipt ?? '').trim(),
  };
}

function getTreasuryTransactionsStore() {
  const stored = readStorageJson(TREASURY_TRANSACTIONS_STORAGE_KEY, null);
  const rawList = Array.isArray(stored)
    ? stored.filter((item) => item && typeof item === 'object' && item.id)
    : [...INITIAL_TREASURY_TRANSACTIONS];

  return rawList.map(enrichTransactionItem).filter(Boolean);
}

function saveTreasuryTransactionsStore(list) {
  return writeStorageJson(TREASURY_TRANSACTIONS_STORAGE_KEY, list);
}

function persistTransactionsAndActivity(
  updatedList,
  previousSnapshot,
  activityText
) {
  const saveResult = saveTreasuryTransactionsStore(updatedList);
  if (!saveResult.ok) {
    return {
      ok: false,
      code: saveResult.code,
      error: saveResult.error,
    };
  }

  const activityResult = recordTreasuryBoardActivity(activityText);
  if (!activityResult || !activityResult.ok) {
    if (!previousSnapshot || !previousSnapshot.ok) {
      return {
        ok: false,
        code: 'ROLLBACK_FAILED',
        rollbackSucceeded: false,
        consistencyCompromised: true,
        error:
          'Échec de l’enregistrement du fil d’activité et état antérieur des transactions inconnu ou non restaurable. La cohérence des données locales n’est plus garantie.',
      };
    }

    const rollbackResult = restoreRawStorageItem(
      TREASURY_TRANSACTIONS_STORAGE_KEY,
      previousSnapshot
    );
    if (!rollbackResult.ok) {
      return {
        ok: false,
        code: 'ROLLBACK_FAILED',
        rollbackSucceeded: false,
        consistencyCompromised: true,
        error:
          'Échec de l’enregistrement du fil d’activité et échec de la restauration des transactions. La cohérence des données locales n’est plus garantie.',
      };
    }

    return {
      ok: false,
      code: activityResult?.code || 'STORAGE_WRITE_ERROR',
      rollbackSucceeded: true,
      error:
        activityResult?.error ||
        'Impossible d’enregistrer l’activité financière dans le stockage local. L’opération a été annulée.',
    };
  }

  return { ok: true };
}

/**
 * Contrôle d'accès en lecture pour la trésorerie :
 * - Autorisé uniquement aux membres réels et actifs (ACCEPTEE et non REVOQUEE dans la session et l'annuaire)
 *   dont le rôle vérifié est TRESORIER (édition) ou PRESIDENT (lecture seule).
 */
export function requireTreasuryReadAccess() {
  const user = getCurrentUser();
  if (!user) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'UNAUTHENTICATED',
      error: 'Session expirée. Connecte-toi pour consulter la trésorerie.',
    };
  }

  if (user.role === ROLES.ADMIN) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'FORBIDDEN_ROLE',
      error:
        'Accès réservé au trésorier ou à la présidence de l’association.',
    };
  }

  if (
    user.membershipStatus !== MEMBERSHIP_STATUS.ACCEPTEE ||
    user.membershipAccessStatus === MEMBER_BADGE_STATUS.REVOQUEE
  ) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'INACTIVE_OR_REVOKED_MEMBER',
      error:
        'Seuls les membres acceptés et actifs peuvent accéder aux données de l’association.',
    };
  }

  const resolution = resolveAuthoritativeMember(user);
  if (!resolution.ok) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'SESSION_DIRECTORY_MISMATCH',
      error:
        'Session incohérente ou introuvable dans l’annuaire de l’association.',
    };
  }

  if (isMemberInactiveOrRevoked(user, resolution.member)) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'INACTIVE_OR_REVOKED_MEMBER',
      error:
        'Seuls les membres acceptés et actifs peuvent accéder aux données de l’association.',
    };
  }

  if (resolution.member.role !== user.role) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'SESSION_DIRECTORY_MISMATCH',
      error:
        'Le rôle de la session ne correspond pas au rôle enregistré dans l’annuaire.',
    };
  }

  if (
    resolution.member.role !== ROLES.TREASURER &&
    resolution.member.role !== ROLES.PRESIDENT
  ) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'FORBIDDEN_ROLE',
      error:
        'Accès réservé au trésorier ou à la présidence de l’association.',
    };
  }

  const canEdit = resolution.member.role === ROLES.TREASURER;
  return {
    ok: true,
    authorized: true,
    accessDenied: false,
    canEdit,
    code: null,
    error: null,
    user,
  };
}

/**
 * Contrôle d'accès en écriture pour la trésorerie :
 * - Autorisé exclusivement au rôle TRESORIER actif.
 * - La Présidente (ROLES.PRESIDENT) est refusée avec FORBIDDEN_ROLE.
 */
export function requireTreasuryWriteAccess() {
  const readAccess = requireTreasuryReadAccess();
  if (!readAccess.ok) {
    return readAccess;
  }

  if (readAccess.user.role !== ROLES.TREASURER) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      canEdit: false,
      code: 'FORBIDDEN_ROLE',
      error:
        'Action réservée au trésorier de l’association. La présidence dispose uniquement d’un accès en lecture seule.',
    };
  }

  return readAccess;
}

function getActorFirstName(user) {
  if (user?.firstName) {
    return user.firstName;
  }
  return 'Adam';
}

function computeTreasurySummaryFromList(transactions = []) {
  let totalIncome = 0;
  let totalExpense = 0;
  let incomeCount = 0;
  let expenseCount = 0;

  transactions.forEach((trx) => {
    const amount = Number(trx?.amount);
    if (!Number.isFinite(amount) || amount <= 0) {
      return;
    }
    if (trx.type === TRANSACTION_TYPES.INCOME) {
      totalIncome += amount;
      incomeCount += 1;
    } else {
      totalExpense += amount;
      expenseCount += 1;
    }
  });

  totalIncome = Math.round(totalIncome * 100) / 100;
  totalExpense = Math.round(totalExpense * 100) / 100;
  const availableBalance = Math.round((totalIncome - totalExpense) * 100) / 100;

  const hasBalanceCents =
    Math.abs(availableBalance - Math.round(availableBalance)) >= 0.005;

  return {
    totalIncome,
    totalIncomeText: formatTreasuryCurrency(totalIncome, { fractionDigits: 2 }),
    incomeCount,
    incomeCountText:
      incomeCount <= 1
        ? `${incomeCount} recette enregistrée`
        : `${incomeCount} recettes enregistrées`,
    totalExpense,
    totalExpenseText: formatTreasuryCurrency(totalExpense, {
      fractionDigits: 2,
    }),
    expenseCount,
    expenseCountText:
      expenseCount <= 1
        ? `${expenseCount} dépense enregistrée`
        : `${expenseCount} dépenses enregistrées`,
    availableBalance,
    availableBalanceText: formatTreasuryCurrency(availableBalance, {
      fractionDigits: 2,
    }),
    dashboardBalanceText: formatTreasuryCurrency(availableBalance, {
      fractionDigits: hasBalanceCents ? 2 : 0,
    }),
    balanceNoteText: TREASURY_REFERENCE_META.balanceNoteText,
  };
}

function computeMonthlyChartFromList(transactions = []) {
  const buckets = TREASURY_REFERENCE_META.chartMonths.map((m) => ({
    key: m.key,
    label: m.label,
    income: 0,
    expense: 0,
  }));

  const bucketByKey = new Map(buckets.map((b) => [b.key, b]));

  transactions.forEach((trx) => {
    const monthKey = String(trx?.dateIso || '').slice(0, 7);
    const targetBucket = bucketByKey.get(monthKey);
    if (!targetBucket) {
      return;
    }
    const amount = Number(trx.amount) || 0;
    if (trx.type === TRANSACTION_TYPES.INCOME) {
      targetBucket.income = Math.round((targetBucket.income + amount) * 100) / 100;
    } else {
      targetBucket.expense =
        Math.round((targetBucket.expense + amount) * 100) / 100;
    }
  });

  const maxAmount = Math.max(
    1,
    ...buckets.flatMap((b) => [b.income, b.expense])
  );

  return buckets.map((b) => {
    const incomeHeightPx =
      b.income > 0
        ? Math.round((b.income / maxAmount) * MAX_CHART_BAR_HEIGHT_PX * 1000) /
          1000
        : 0;
    const expenseHeightPx =
      b.expense > 0
        ? Math.round((b.expense / maxAmount) * MAX_CHART_BAR_HEIGHT_PX * 1000) /
          1000
        : 0;

    return {
      key: b.key,
      label: b.label,
      income: b.income,
      incomeText: `${Math.round(b.income)} DH`,
      incomeHeightPx,
      expense: b.expense,
      expenseText: `${Math.round(b.expense)} DH`,
      expenseHeightPx,
    };
  });
}

function filterAndSortTransactions(
  transactions = [],
  { search = '', typeFilter = 'ALL' } = {}
) {
  const normalizedSearch = String(search || '')
    .trim()
    .toLowerCase();
  const normalizedFilter = String(typeFilter || 'ALL')
    .trim()
    .toUpperCase();

  return [...transactions]
    .filter((trx) => {
      if (
        normalizedFilter !== 'ALL' &&
        normalizedFilter !== '' &&
        trx.type !== normalizedFilter
      ) {
        return false;
      }

      if (!normalizedSearch) {
        return true;
      }

      const haystack = [
        trx.label,
        trx.category,
        trx.dateLabel,
        trx.dateIso,
        trx.typeLabel,
        trx.amountText,
        trx.signedAmountText,
        trx.note,
        trx.receipt,
      ]
        .join(' ')
        .toLowerCase();

      return haystack.includes(normalizedSearch);
    })
    .sort((a, b) => {
      if (a.dateIso !== b.dateIso) {
        return b.dateIso.localeCompare(a.dateIso);
      }
      return 0;
    });
}

/**
 * Vue complète de la trésorerie pour les pages Trésorier (Édition) et Présidente (Lecture seule).
 */
export function getTreasuryOverview({
  search = '',
  typeFilter = 'ALL',
} = {}) {
  const access = requireTreasuryReadAccess();
  if (!access.ok) {
    return {
      ok: false,
      authorized: false,
      accessDenied: true,
      code: access.code,
      error: access.error,
      canEdit: false,
      isReadOnly: true,
      meta: { ...TREASURY_REFERENCE_META },
      summary: {
        totalIncome: null,
        totalIncomeText: null,
        incomeCount: null,
        incomeCountText: null,
        totalExpense: null,
        totalExpenseText: null,
        expenseCount: null,
        expenseCountText: null,
        availableBalance: null,
        availableBalanceText: null,
        dashboardBalanceText: null,
        balanceNoteText: null,
      },
      monthlyChart: [],
      transactions: [],
      allTransactions: [],
      categories: [],
      totalCount: null,
      filteredCount: null,
    };
  }

  const allTransactions = getTreasuryTransactionsStore();
  const sortedAll = filterAndSortTransactions(allTransactions, {
    search: '',
    typeFilter: 'ALL',
  });
  const filteredTransactions = filterAndSortTransactions(allTransactions, {
    search,
    typeFilter,
  });
  const summary = computeTreasurySummaryFromList(sortedAll);
  const monthlyChart = computeMonthlyChartFromList(sortedAll);

  return {
    ok: true,
    authorized: true,
    accessDenied: false,
    code: null,
    error: null,
    canEdit: access.canEdit,
    isReadOnly: !access.canEdit,
    meta: { ...TREASURY_REFERENCE_META },
    summary,
    monthlyChart,
    transactions: filteredTransactions,
    allTransactions: sortedAll,
    categories: [...TREASURY_CATEGORIES],
    totalCount: sortedAll.length,
    filteredCount: filteredTransactions.length,
  };
}

/**
 * Ajoute une nouvelle transaction financière (réservé au Trésorier).
 */
export function createTreasuryTransaction(formData = {}) {
  const access = requireTreasuryWriteAccess();
  if (!access.ok) {
    return access;
  }

  const validation = validateTreasuryTransactionPayload(formData);
  if (!validation.ok) {
    return validation;
  }

  const previousSnapshot = readRawStorageItem(
    TREASURY_TRANSACTIONS_STORAGE_KEY
  );
  if (!previousSnapshot.ok) {
    return {
      ok: false,
      code: previousSnapshot.code,
      consistencyCompromised: false,
      error:
        'Impossible de lire l’état actuel des transactions dans le stockage local. Opération annulée par sécurité.',
    };
  }

  const currentList = getTreasuryTransactionsStore();
  const existingIds = new Set(currentList.map((item) => item.id));
  const newId = generateTransactionId(existingIds);

  const createdTransaction = enrichTransactionItem({
    id: newId,
    ...validation.data,
  });

  const updatedList = [createdTransaction, ...currentList];
  const actorFirstName = getActorFirstName(access.user);
  const compactAmount = formatCompactActivityAmount(createdTransaction.amount);
  const activityText =
    createdTransaction.type === TRANSACTION_TYPES.INCOME
      ? `${actorFirstName} a enregistré une recette de ${compactAmount} (${createdTransaction.label}).`
      : `${actorFirstName} a ajouté une dépense de ${compactAmount} (${createdTransaction.label}).`;

  const persistResult = persistTransactionsAndActivity(
    updatedList,
    previousSnapshot,
    activityText
  );
  if (!persistResult.ok) {
    return persistResult;
  }

  const summary = computeTreasurySummaryFromList(updatedList);

  return {
    ok: true,
    transaction: createdTransaction,
    summary,
    message:
      createdTransaction.type === TRANSACTION_TYPES.INCOME
        ? `La recette « ${createdTransaction.label} » (${createdTransaction.signedAmountText}) a été enregistrée.`
        : `La dépense « ${createdTransaction.label} » (${createdTransaction.signedAmountText}) a été enregistrée.`,
  };
}

/**
 * Modifie intégralement une transaction existante (réservé au Trésorier).
 * Garantit l'atomicité : aucune écriture en cas d'identifiant introuvable ou de champ invalide.
 */
export function updateTreasuryTransaction(transactionId, formData = {}) {
  const access = requireTreasuryWriteAccess();
  if (!access.ok) {
    return access;
  }

  const cleanId =
    typeof transactionId === 'string' ? transactionId.trim() : '';
  if (!cleanId) {
    return {
      ok: false,
      code: 'MISSING_ID',
      error: 'Identifiant de la transaction manquant.',
    };
  }

  const previousSnapshot = readRawStorageItem(
    TREASURY_TRANSACTIONS_STORAGE_KEY
  );
  if (!previousSnapshot.ok) {
    return {
      ok: false,
      code: previousSnapshot.code,
      consistencyCompromised: false,
      error:
        'Impossible de lire l’état actuel des transactions dans le stockage local. Opération annulée par sécurité.',
    };
  }

  const currentList = getTreasuryTransactionsStore();
  const targetIndex = currentList.findIndex((item) => item.id === cleanId);
  if (targetIndex === -1) {
    return {
      ok: false,
      code: 'NOT_FOUND',
      error: 'Transaction introuvable.',
    };
  }

  const validation = validateTreasuryTransactionPayload(formData);
  if (!validation.ok) {
    return validation;
  }

  const updatedTransaction = enrichTransactionItem({
    id: cleanId,
    ...validation.data,
  });

  const updatedList = currentList.map((item, index) =>
    index === targetIndex ? updatedTransaction : item
  );
  const actorFirstName = getActorFirstName(access.user);
  const persistResult = persistTransactionsAndActivity(
    updatedList,
    previousSnapshot,
    `${actorFirstName} a modifié la transaction « ${updatedTransaction.label} ».`
  );
  if (!persistResult.ok) {
    return persistResult;
  }

  const summary = computeTreasurySummaryFromList(updatedList);

  return {
    ok: true,
    transaction: updatedTransaction,
    summary,
    message: `La transaction « ${updatedTransaction.label} » a été mise à jour.`,
  };
}

/**
 * Supprime une transaction existante (réservé au Trésorier).
 */
export function deleteTreasuryTransaction(transactionId) {
  const access = requireTreasuryWriteAccess();
  if (!access.ok) {
    return access;
  }

  const cleanId =
    typeof transactionId === 'string' ? transactionId.trim() : '';
  if (!cleanId) {
    return {
      ok: false,
      code: 'MISSING_ID',
      error: 'Identifiant de la transaction manquant.',
    };
  }

  const previousSnapshot = readRawStorageItem(
    TREASURY_TRANSACTIONS_STORAGE_KEY
  );
  if (!previousSnapshot.ok) {
    return {
      ok: false,
      code: previousSnapshot.code,
      consistencyCompromised: false,
      error:
        'Impossible de lire l’état actuel des transactions dans le stockage local. Opération annulée par sécurité.',
    };
  }

  const currentList = getTreasuryTransactionsStore();
  const targetTransaction = currentList.find((item) => item.id === cleanId);
  if (!targetTransaction) {
    return {
      ok: false,
      code: 'NOT_FOUND',
      error: 'Transaction introuvable ou déjà supprimée.',
    };
  }

  const updatedList = currentList.filter((item) => item.id !== cleanId);
  const actorFirstName = getActorFirstName(access.user);
  const persistResult = persistTransactionsAndActivity(
    updatedList,
    previousSnapshot,
    `${actorFirstName} a supprimé la transaction « ${targetTransaction.label} ».`
  );
  if (!persistResult.ok) {
    return persistResult;
  }

  const summary = computeTreasurySummaryFromList(updatedList);

  return {
    ok: true,
    deletedId: cleanId,
    summary,
    message: `La transaction « ${targetTransaction.label} » a été supprimée.`,
  };
}

/**
 * Produit une cellule au format CSV à séparateur point-virgule (;),
 * avec échappement des cellules et protection contre l'injection de formules tableur.
 */
export function escapeCsvCell(rawValue) {
  if (rawValue === null || rawValue === undefined) {
    return '';
  }

  let text = String(rawValue)
    .replace(/\r?\n|\r/g, ' ')
    .trim();

  if (/^[=+\-@]/.test(text)) {
    text = `'${text}`;
  }

  if (/[;"']/.test(text)) {
    return `"${text.replace(/"/g, '""')}"`;
  }

  return text;
}

/**
 * Exporte les transactions au format CSV à séparateur point-virgule (;),
 * avec échappement des cellules et protection contre l'injection de formules.
 */
export function exportTreasuryTransactionsCsv({
  search = '',
  typeFilter = 'ALL',
} = {}) {
  const overview = getTreasuryOverview({ search, typeFilter });
  if (!overview.ok) {
    return '';
  }

  const header = [
    'Date',
    'Libellé',
    'Catégorie',
    'Type',
    'Montant',
    'Note',
    'Justificatif',
  ];

  const rows = overview.transactions.map((trx) => [
    trx.dateLabel,
    trx.label,
    trx.category,
    trx.typeLabel,
    trx.signedAmountText,
    trx.note || '',
    trx.receipt || '',
  ]);

  return [header, ...rows]
    .map((row) => row.map((cell) => escapeCsvCell(cell)).join(';'))
    .join('\n');
}
