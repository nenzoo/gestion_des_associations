import {
  TRANSACTION_TYPES,
  TRANSACTION_TYPE_LABELS,
  TREASURY_CATEGORIES,
  TREASURY_REFERENCE_META,
} from '../data/treasuryMockData.js';
import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';
import { CURRENCY_SYMBOL, formatCentsToMad } from '../utils/currency.js';
import { normalizeApiInscription } from './eventApiService.js';

const MAX_CHART_BAR_HEIGHT_PX = 110;
const MAX_AMOUNT_CENTS = 9999999999; // DECIMAL(10,2) : 99 999 999,99 DH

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

const API_FIELD_TO_MODAL_FIELD = {
  type_operation: 'type',
  description: 'label',
  montant: 'amount',
  date_operation: 'dateIso',
  categorie: 'category',
  motif_regularisation: 'reason',
  note: 'note',
  justificatif: 'receipt',
};

/**
 * Convertit une chaîne décimale exacte (ex: "120", "45,50", "-150.75") en centimes entiers
 * par traitement de chaîne pur (sans multiplication float).
 */
export function parseSignedDecimalStringToCents(raw) {
  const cleaned = String(raw ?? '')
    .trim()
    .replace(/[\u00A0\u202F\s]/g, '')
    .replace(',', '.');

  if (!cleaned) {
    return null;
  }

  let negative = false;
  let unsigned = cleaned;
  if (unsigned.startsWith('-')) {
    negative = true;
    unsigned = unsigned.slice(1);
  } else if (unsigned.startsWith('+')) {
    unsigned = unsigned.slice(1);
  }

  const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(unsigned);
  if (!match) {
    return null;
  }

  const intPart = match[1].replace(/^0+(?=\d)/, '') || '0';
  const fracPart = (match[2] || '').padEnd(2, '0');
  const cents = Number(intPart) * 100 + Number(fracPart);
  if (!Number.isSafeInteger(cents)) {
    return null;
  }

  return negative ? -cents : cents;
}

/**
 * Valide une saisie utilisateur de montant strictement positif en centimes entiers (<= DECIMAL(10,2)).
 */
export function parseAndValidateAmountCents(raw) {
  const cleaned = String(raw ?? '')
    .trim()
    .replace(/[\u00A0\u202F\s]/g, '')
    .replace(',', '.');

  if (!cleaned) {
    return {
      ok: false,
      field: 'amount',
      error: 'Le montant est obligatoire.',
    };
  }

  const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(cleaned);
  if (!match) {
    return {
      ok: false,
      field: 'amount',
      error:
        'Le montant doit être une valeur décimale positive valide avec au maximum 2 décimales (ex: 120 ou 45,50).',
    };
  }

  const intPart = match[1].replace(/^0+(?=\d)/, '') || '0';
  if (intPart.length > 8) {
    return {
      ok: false,
      field: 'amount',
      error: `Le montant dépasse la limite autorisée (99 999 999,99 ${CURRENCY_SYMBOL}).`,
    };
  }

  const fracPart = (match[2] || '').padEnd(2, '0');
  const cents = Number(intPart) * 100 + Number(fracPart);

  if (cents < 1) {
    return {
      ok: false,
      field: 'amount',
      error: `Le montant doit être strictement supérieur à 0 ${CURRENCY_SYMBOL}.`,
    };
  }

  if (cents > MAX_AMOUNT_CENTS) {
    return {
      ok: false,
      field: 'amount',
      error: `Le montant dépasse la limite autorisée (99 999 999,99 ${CURRENCY_SYMBOL}).`,
    };
  }

  const normalizedDecimal = `${intPart}.${fracPart}`;

  return {
    ok: true,
    cents,
    normalizedDecimal,
  };
}

/**
 * Formate un entier en centimes en chaîne monétaire française exacte (aucun float).
 */
export function formatCentsToFrenchCurrency(
  centsInput,
  { withSign = false, type = null, omitZeroCents = false } = {}
) {
  const sign =
    withSign && type
      ? type === TRANSACTION_TYPES.INCOME
        ? '+'
        : '-'
      : null;

  return formatCentsToMad(centsInput, {
    withSign: Boolean(sign),
    sign,
    omitZeroCents,
  });
}

export function formatCentsToInputString(centsInput) {
  const safeCents = Number.isSafeInteger(centsInput) ? Math.abs(centsInput) : 0;
  if (safeCents <= 0) {
    return '';
  }
  const units = Math.trunc(safeCents / 100);
  const remainder = safeCents % 100;
  return `${units},${String(remainder).padStart(2, '0')}`;
}

export function formatFrenchShortDate(dateIso) {
  const clean = String(dateIso || '').trim();
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(clean);
  if (!match) {
    return clean || '—';
  }
  const year = Number(match[1]);
  const monthIdx = Number(match[2]) - 1;
  const day = Number(match[3]);
  return `${day} ${FRENCH_SHORT_MONTHS[monthIdx] || match[2]} ${year}`;
}

export function normalizeApiOperation(apiOp) {
  if (!apiOp || typeof apiOp !== 'object') {
    return null;
  }

  const type =
    apiOp.type_operation === TRANSACTION_TYPES.INCOME
      ? TRANSACTION_TYPES.INCOME
      : TRANSACTION_TYPES.EXPENSE;
  const amountCents = Number.isSafeInteger(apiOp.montant_centimes)
    ? apiOp.montant_centimes
    : parseSignedDecimalStringToCents(apiOp.montant) ?? 0;
  const amountDecimal = String(apiOp.montant ?? '0.00');
  const dateIso = String(apiOp.date_operation || '');

  return {
    id: apiOp.id,
    type,
    typeLabel:
      apiOp.type_label || TRANSACTION_TYPE_LABELS[type] || 'Dépense',
    label: String(apiOp.description || ''),
    category: String(apiOp.categorie || 'Fonctionnement'),
    amountDecimal,
    amountCents,
    amountText: formatCentsToFrenchCurrency(amountCents),
    signedAmountText: formatCentsToFrenchCurrency(amountCents, {
      withSign: true,
      type,
    }),
    dateIso,
    dateLabel: formatFrenchShortDate(dateIso),
    recordingDateIso: String(apiOp.date_enregistrement || dateIso),
    isLocked: Boolean(apiOp.est_verrouillee),
    isEditable: apiOp.est_modifiable !== false && !apiOp.est_verrouillee,
    isRegularization: Boolean(apiOp.est_regularisation),
    originOperationId: apiOp.operation_origine_id ?? null,
    inscriptionId: apiOp.inscription_id ?? null,
    isFromInscription: Boolean(apiOp.est_issue_inscription || apiOp.inscription_id),
    regularizationReason: String(apiOp.motif_regularisation || ''),
    originOperation: apiOp.operation_origine || null,
    regularizationsCount: Number(apiOp.regularisations_count ?? 0),
    note: String(apiOp.note || ''),
    receipt: String(apiOp.justificatif || ''),
    authorName: apiOp.auteur?.nom_complet || '',
    utilisateurId: apiOp.utilisateur_id ?? null,
  };
}

export function normalizeApiSummary(apiSynthese) {
  const raw = apiSynthese || {};
  const totalIncomeCents = Number.isSafeInteger(raw.total_recettes_centimes)
    ? raw.total_recettes_centimes
    : parseSignedDecimalStringToCents(raw.total_recettes) ?? 0;
  const totalExpenseCents = Number.isSafeInteger(raw.total_depenses_centimes)
    ? raw.total_depenses_centimes
    : parseSignedDecimalStringToCents(raw.total_depenses) ?? 0;
  const availableBalanceCents = Number.isSafeInteger(raw.solde_centimes)
    ? raw.solde_centimes
    : totalIncomeCents - totalExpenseCents;

  const incomeCount = Number(raw.recettes_count ?? 0);
  const expenseCount = Number(raw.depenses_count ?? 0);
  const totalCount = Number(raw.operations_count ?? incomeCount + expenseCount);

  return {
    totalIncomeDecimal: String(raw.total_recettes ?? '0.00'),
    totalExpenseDecimal: String(raw.total_depenses ?? '0.00'),
    availableBalanceDecimal: String(raw.solde ?? '0.00'),
    totalIncomeCents,
    totalExpenseCents,
    availableBalanceCents,
    totalIncomeText: formatCentsToFrenchCurrency(totalIncomeCents),
    totalExpenseText: formatCentsToFrenchCurrency(totalExpenseCents),
    availableBalanceText: formatCentsToFrenchCurrency(availableBalanceCents),
    dashboardBalanceText: formatCentsToFrenchCurrency(availableBalanceCents, {
      omitZeroCents: true,
    }),
    incomeCount,
    incomeCountText:
      incomeCount <= 1
        ? `${incomeCount} recette enregistrée`
        : `${incomeCount} recettes enregistrées`,
    expenseCount,
    expenseCountText:
      expenseCount <= 1
        ? `${expenseCount} dépense enregistrée`
        : `${expenseCount} dépenses enregistrées`,
    totalCount,
    firstDateIso: raw.premiere_date_operation || null,
    lastDateIso: raw.derniere_date_operation || null,
    balanceNoteText: TREASURY_REFERENCE_META.balanceNoteText,
  };
}

/**
 * Construit les barres du graphique mensuel :
 * - Les libellés monétaires utilisent les centimes entiers exacts.
 * - Les hauteurs en pixels (valeurs de visualisation uniquement) sont calculées séparément.
 */
export function normalizeApiMonthlyChart(apiMensuel) {
  const list = Array.isArray(apiMensuel) ? apiMensuel : [];
  const maxVisualCents = Math.max(
    1,
    ...list.flatMap((m) => [
      Number(m.recettes_centimes ?? 0),
      Number(m.depenses_centimes ?? 0),
    ])
  );

  return list.map((m) => {
    const incomeCents = Number.isSafeInteger(m.recettes_centimes)
      ? m.recettes_centimes
      : parseSignedDecimalStringToCents(m.recettes) ?? 0;
    const expenseCents = Number.isSafeInteger(m.depenses_centimes)
      ? m.depenses_centimes
      : parseSignedDecimalStringToCents(m.depenses) ?? 0;

    // Valeurs de visualisation uniquement (hauteurs CSS en pixels)
    const incomeHeightPx =
      incomeCents > 0
        ? Math.max(
            4,
            Math.round((incomeCents / maxVisualCents) * MAX_CHART_BAR_HEIGHT_PX)
          )
        : 0;
    const expenseHeightPx =
      expenseCents > 0
        ? Math.max(
            4,
            Math.round(
              (expenseCents / maxVisualCents) * MAX_CHART_BAR_HEIGHT_PX
            )
          )
        : 0;

    return {
      key: m.mois,
      label: m.label || m.mois,
      incomeDecimal: String(m.recettes ?? '0.00'),
      expenseDecimal: String(m.depenses ?? '0.00'),
      incomeCents,
      expenseCents,
      incomeText: formatCentsToFrenchCurrency(incomeCents, {
        omitZeroCents: true,
      }),
      expenseText: formatCentsToFrenchCurrency(expenseCents, {
        omitZeroCents: true,
      }),
      incomeHeightPx,
      expenseHeightPx,
    };
  });
}

function buildDynamicMeta(summary) {
  const updatedLabel = summary.lastDateIso
    ? `Dernière opération le ${formatFrenchShortDate(summary.lastDateIso)}`
    : 'Aucune opération enregistrée';

  const chartPeriodNote =
    summary.firstDateIso && summary.lastDateIso
      ? `Cumul du ${formatFrenchShortDate(summary.firstDateIso)} au ${formatFrenchShortDate(summary.lastDateIso)} · Solde initial : 0,00 ${CURRENCY_SYMBOL}`
      : `Cumul sur les opérations enregistrées · Solde initial : 0,00 ${CURRENCY_SYMBOL}`;

  return {
    ...TREASURY_REFERENCE_META,
    updatedAtLabel: updatedLabel,
    subtitleText: `${TREASURY_REFERENCE_META.academicYearLabel} · ${updatedLabel}`,
    chartPeriodNote,
  };
}

export async function fetchTreasuryOverview({
  search = '',
  typeFilter = 'ALL',
  period = 'ALL',
} = {}) {
  try {
    const cleanType = String(typeFilter || '').trim().toUpperCase();
    const cleanPeriod = String(period || '').trim();
    const response = await apiClient.get('/api/operations-financieres', {
      params: {
        search: String(search || '').trim() || undefined,
        type:
          cleanType && cleanType !== 'ALL' ? cleanType : undefined,
        period:
          cleanPeriod && cleanPeriod.toUpperCase() !== 'ALL'
            ? cleanPeriod
            : undefined,
      },
    });

    const data = response.data || {};
    const transactions = Array.isArray(data.operations)
      ? data.operations.map(normalizeApiOperation).filter(Boolean)
      : [];
    const summary = normalizeApiSummary(data.synthese);
    const monthlyChart = normalizeApiMonthlyChart(data.mensuel);
    const periods = Array.isArray(data.periodes) ? data.periodes : [];
    const categories = Array.isArray(data.categories)
      ? data.categories
      : TREASURY_CATEGORIES;

    return {
      ok: true,
      transactions,
      summary,
      monthlyChart,
      periods,
      categories,
      totalCount: summary.totalCount,
      filteredCount: Number(data.filtered_count ?? transactions.length),
      serverTodayIso: data.date_comptable_courante || null,
      timezone: data.fuseau_horaire || 'Africa/Casablanca',
      meta: buildDynamicMeta(summary),
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger les données de trésorerie.'
    );
  }
}

function mapMutationApiError(error, fallbackMessage) {
  const extracted = extractApiError(error, fallbackMessage);
  const rawErrors = extracted.errors || {};
  const mappedFieldErrors = {};

  Object.entries(rawErrors).forEach(([apiKey, messages]) => {
    const modalField = API_FIELD_TO_MODAL_FIELD[apiKey] || apiKey;
    const firstMsg = Array.isArray(messages) ? messages[0] : String(messages);
    if (firstMsg) {
      mappedFieldErrors[modalField] = firstMsg;
    }
  });

  return {
    ...extracted,
    fieldErrors: mappedFieldErrors,
  };
}

export async function createTreasuryOperationApi(formData) {
  try {
    await ensureCsrfCookie();
    const amountValidation = parseAndValidateAmountCents(formData.amount);
    const amountToSend = amountValidation.ok
      ? amountValidation.normalizedDecimal
      : String(formData.amount ?? '').trim();

    const response = await apiClient.post('/api/operations-financieres', {
      type_operation: String(formData.type || '').trim().toUpperCase(),
      description: String(formData.label || '').trim(),
      categorie: String(formData.category || '').trim(),
      montant: amountToSend,
      date_operation: String(formData.dateIso || '').trim(),
      note: String(formData.note || '').trim() || null,
      justificatif: String(formData.receipt || '').trim() || null,
    });

    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Transaction ajoutée.',
      transaction: normalizeApiOperation(data.operation),
      summary: normalizeApiSummary(data.synthese),
      monthlyChart: normalizeApiMonthlyChart(data.mensuel),
      periods: Array.isArray(data.periodes) ? data.periodes : [],
    };
  } catch (error) {
    return mapMutationApiError(
      error,
      'Impossible d’enregistrer cette transaction.'
    );
  }
}

export async function updateTreasuryOperationApi(operationId, formData) {
  try {
    await ensureCsrfCookie();
    const amountValidation = parseAndValidateAmountCents(formData.amount);
    const amountToSend = amountValidation.ok
      ? amountValidation.normalizedDecimal
      : String(formData.amount ?? '').trim();

    const response = await apiClient.put(
      `/api/operations-financieres/${operationId}`,
      {
        type_operation: String(formData.type || '').trim().toUpperCase(),
        description: String(formData.label || '').trim(),
        categorie: String(formData.category || '').trim(),
        montant: amountToSend,
        date_operation: String(formData.dateIso || '').trim(),
        note: String(formData.note || '').trim() || null,
        justificatif: String(formData.receipt || '').trim() || null,
      }
    );

    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Modifications enregistrées.',
      transaction: normalizeApiOperation(data.operation),
      summary: normalizeApiSummary(data.synthese),
      monthlyChart: normalizeApiMonthlyChart(data.mensuel),
      periods: Array.isArray(data.periodes) ? data.periodes : [],
    };
  } catch (error) {
    return mapMutationApiError(
      error,
      'Impossible de modifier cette transaction.'
    );
  }
}

export async function deleteTreasuryOperationApi(operationId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.delete(
      `/api/operations-financieres/${operationId}`
    );

    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Transaction supprimée.',
      deletedId: data.deleted_id ?? operationId,
      summary: normalizeApiSummary(data.synthese),
      monthlyChart: normalizeApiMonthlyChart(data.mensuel),
      periods: Array.isArray(data.periodes) ? data.periodes : [],
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de supprimer cette transaction.'
    );
  }
}

export async function regularizeTreasuryOperationApi(originId, formData) {
  try {
    await ensureCsrfCookie();
    const amountValidation = parseAndValidateAmountCents(formData.amount);
    const amountToSend = amountValidation.ok
      ? amountValidation.normalizedDecimal
      : String(formData.amount ?? '').trim();

    const response = await apiClient.post(
      `/api/operations-financieres/${originId}/regulariser`,
      {
        type_operation: String(formData.type || '').trim().toUpperCase(),
        description: String(formData.label || '').trim(),
        categorie: String(formData.category || '').trim(),
        montant: amountToSend,
        motif_regularisation: String(formData.reason || '').trim(),
        note: String(formData.note || '').trim() || null,
        justificatif: String(formData.receipt || '').trim() || null,
      }
    );

    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Écriture de régularisation enregistrée.',
      transaction: normalizeApiOperation(data.operation),
      summary: normalizeApiSummary(data.synthese),
      monthlyChart: normalizeApiMonthlyChart(data.mensuel),
      periods: Array.isArray(data.periodes) ? data.periodes : [],
    };
  } catch (error) {
    return mapMutationApiError(
      error,
      'Impossible d’enregistrer cette écriture de régularisation.'
    );
  }
}

export async function fetchTreasuryAuditLogs({
  operationId = null,
  limit = 30,
} = {}) {
  try {
    const response = await apiClient.get('/api/operations-financieres/audit', {
      params: {
        operation_id: operationId || undefined,
        limit,
      },
    });

    const data = response.data || {};
    const audits = Array.isArray(data.audits) ? data.audits : [];

    return {
      ok: true,
      audits,
      count: Number(data.count ?? audits.length),
      timezone: data.fuseau_horaire || 'Africa/Casablanca',
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger le journal d’audit de trésorerie.'
    );
  }
}

function escapeCsvCell(value) {
  const str = String(value ?? '');
  let idx = 0;
  while (idx < str.length && str.charCodeAt(idx) <= 32) {
    idx += 1;
  }
  const trimmedStart = str.slice(idx);
  const needsFormulaNeutralization = /^[=+\-@\t\r]/.test(trimmedStart);
  const safeStr = needsFormulaNeutralization ? `'${str}` : str;
  const escaped = safeStr.replace(/"/g, '""');
  return `"${escaped}"`;
}

export function buildTreasuryCsv(transactions = []) {
  const header = [
    'Date',
    'Libellé',
    'Type',
    'Catégorie',
    `Montant (${CURRENCY_SYMBOL})`,
    'Statut',
    'Régularisation',
    'Opération d’origine (#)',
    'Motif de régularisation',
    'Note / référence',
    'Justificatif',
  ]
    .map(escapeCsvCell)
    .join(';');

  const rows = transactions.map((trx) => {
    const signPrefix = trx.type === TRANSACTION_TYPES.INCOME ? '+' : '-';
    const csvAmount = `${signPrefix}${String(trx.amountDecimal || '0.00').replace('.', ',')}`;
    return [
      trx.dateIso,
      trx.label,
      trx.typeLabel,
      trx.category,
      csvAmount,
      trx.isLocked ? 'Verrouillée' : 'Modifiable (jour en cours)',
      trx.isRegularization ? 'Oui' : 'Non',
      trx.originOperationId ? `#${trx.originOperationId}` : '',
      trx.regularizationReason || '',
      trx.note || '',
      trx.receipt || '',
    ]
      .map(escapeCsvCell)
      .join(';');
  });

  return `\uFEFF${[header, ...rows].join('\n')}\n`;
}

export async function fetchTreasuryInscriptionPayments({
  statut = 'EN_ATTENTE_PAIEMENT',
  search = '',
} = {}) {
  try {
    const response = await apiClient.get('/api/tresorerie/paiements-inscriptions', {
      params: {
        statut: statut && statut !== 'ALL' ? statut : undefined,
        search: search.trim() || undefined,
      },
    });

    const data = response.data || {};
    const inscriptions = Array.isArray(data.inscriptions)
      ? data.inscriptions.map(normalizeApiInscription).filter(Boolean)
      : [];

    return {
      ok: true,
      inscriptions,
      counts: {
        pending: data.counts?.pending ?? 0,
        confirmed: data.counts?.confirmed ?? 0,
        expired: data.counts?.expired ?? 0,
        cancelled: data.counts?.cancelled ?? 0,
        total: data.counts?.total ?? inscriptions.length,
      },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger les demandes de paiement des inscriptions.'
    );
  }
}

export async function confirmInscriptionPaymentApi(inscriptionId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/inscriptions/${inscriptionId}/confirmer-paiement`
    );

    return {
      ok: true,
      message:
        response.data?.message ||
        'Paiement confirmé et recette enregistrée en trésorerie.',
      inscription: normalizeApiInscription(response.data?.inscription),
      operation: response.data?.operation || null,
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de confirmer le paiement de cette inscription.'
    );
  }
}
