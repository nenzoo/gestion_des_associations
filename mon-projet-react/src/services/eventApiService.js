import eventLumieresImg from '../assets/images/event-lumieres.png';
import eventAtelierCvImg from '../assets/images/event-atelier-cv.png';
import eventSolidaireImg from '../assets/images/event-solidaire.png';
import { EVENT_CATEGORIES } from '../data/publicMockData.js';
import { EVENT_PUBLICATION_STATUS } from '../data/managementMockData.js';
import { STUDENT_REGISTRATION_LABELS } from '../data/studentMockData.js';
import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';
import { formatDecimalToMad } from '../utils/currency.js';

const IMAGE_BY_CATEGORY = {
  Soirée: eventLumieresImg,
  Atelier: eventAtelierCvImg,
  Solidarité: eventSolidaireImg,
};

function formatRemainingSeatsText(seats) {
  const safeSeats = Math.max(0, Number(seats) || 0);
  if (safeSeats === 0) {
    return 'Complet';
  }
  if (safeSeats === 1) {
    return '1 place restante';
  }
  return `${safeSeats} places restantes`;
}

function formatPriceText(tarifString) {
  return formatDecimalToMad(tarifString, {
    omitZeroCents: true,
    freeLabel: 'Gratuit',
  });
}

function formatEventDateFields(isoDate) {
  if (!isoDate) {
    return {
      dateBadge: '—',
      dayNumber: '--',
      monthShort: '---',
      schedule: 'Date à définir',
      dateInput: '',
      timeInput: '18:00',
    };
  }

  const d = new Date(isoDate);
  if (Number.isNaN(d.getTime())) {
    return {
      dateBadge: '—',
      dayNumber: '--',
      monthShort: '---',
      schedule: 'Date à définir',
      dateInput: '',
      timeInput: '18:00',
    };
  }

  const dayNumber = String(d.getDate());
  const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
    .format(d)
    .toUpperCase();
  const year = d.getFullYear();
  const shortDate = new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(d);

  const pad = (n) => String(n).padStart(2, '0');
  const dateInput = `${year}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const timeInput = `${pad(d.getHours())}:${pad(d.getMinutes())}`;
  const schedule = `${shortDate} · ${pad(d.getHours())} h ${pad(d.getMinutes())}`;

  return {
    dateBadge: `${dayNumber} ${monthShort} ${year}`,
    dayNumber,
    monthShort,
    schedule,
    dateInput,
    timeInput,
  };
}

function mapPublicationStatus(statutEffectif) {
  if (statutEffectif === 'BROUILLON') {
    return EVENT_PUBLICATION_STATUS.DRAFT;
  }
  if (statutEffectif === 'ANNULE') {
    return EVENT_PUBLICATION_STATUS.CANCELLED;
  }
  if (statutEffectif === 'TERMINE') {
    return EVENT_PUBLICATION_STATUS.PAST;
  }
  return EVENT_PUBLICATION_STATUS.PUBLISHED;
}

export function normalizeApiEvent(apiEvent) {
  if (!apiEvent || typeof apiEvent !== 'object') {
    return null;
  }

  const dateFields = formatEventDateFields(apiEvent.date_evenement);
  const category = apiEvent.categorie || 'Non classé';
  const totalCapacity = Number(apiEvent.capacite_max) || 0;
  const registeredCount = Number(apiEvent.inscrits_count) || 0;
  const pendingPaymentCount = Number(apiEvent.en_attente_paiement_count) || 0;
  const occupiedSeatsCount = Number(
    apiEvent.places_occupees_count ?? registeredCount + pendingPaymentCount
  );
  const remainingSeats = Number(
    apiEvent.places_restantes ?? Math.max(0, totalCapacity - occupiedSeatsCount)
  );
  const statutEffectif = apiEvent.statut_effectif || apiEvent.statut || 'A_VENIR';
  const tarifString = String(apiEvent.tarif ?? '0.00');
  const tarifCents = Number(apiEvent.tarif_centimes ?? 0);
  const isPaid =
    apiEvent.est_payant !== undefined
      ? Boolean(apiEvent.est_payant)
      : tarifCents > 0 || Number(tarifString) > 0;

  return {
    id: apiEvent.id,
    title: apiEvent.titre || '',
    description: apiEvent.description || '',
    location: apiEvent.lieu || 'Lieu à préciser',
    rawLocation: apiEvent.lieu || '',
    category,
    rawCategory: apiEvent.categorie || '',
    imageUrl: apiEvent.image_url || null,
    imagePath: apiEvent.image_path || null,
    hasCustomImage: Boolean(apiEvent.image_url),
    image:
      apiEvent.image_url ||
      IMAGE_BY_CATEGORY[apiEvent.categorie] ||
      eventLumieresImg,
    startIso: apiEvent.date_evenement || null,
    ...dateFields,
    totalCapacity,
    registeredCount,
    pendingPaymentCount,
    occupiedSeatsCount,
    totalInscriptionsCount: Number(apiEvent.total_inscriptions_count) || 0,
    remainingSeats,
    remainingSeatsText: formatRemainingSeatsText(remainingSeats),
    registrationGaugeText:
      pendingPaymentCount > 0
        ? `${registeredCount} conf. · ${pendingPaymentCount} att. / ${totalCapacity}`
        : `${registeredCount} / ${totalCapacity}`,
    priceAmount: tarifString,
    tarifCents,
    isPaid,
    priceText: formatPriceText(tarifString),
    status: apiEvent.statut || 'A_VENIR',
    statutEffectif,
    publicationStatus: mapPublicationStatus(statutEffectif),
    effectiveTab:
      statutEffectif === 'BROUILLON'
        ? 'DRAFTS'
        : statutEffectif === 'ANNULE'
        ? 'CANCELLED'
        : statutEffectif === 'TERMINE'
        ? 'PAST'
        : 'UPCOMING',
    isRegistered: Boolean(apiEvent.est_inscrit),
    isPendingPayment: Boolean(apiEvent.est_en_attente_paiement),
    viewerRegistrationStatus: apiEvent.statut_inscription_viewer || null,
    isCancelled: statutEffectif === 'ANNULE',
    isFull: Boolean(apiEvent.est_complet),
    isCancellationClosed: Boolean(apiEvent.annulation_fermee),
    canRegister: Boolean(apiEvent.peut_sinscrire),
    canPhysicalDelete: Boolean(apiEvent.peut_supprimer_physiquement),
    confirmedBadgeLabel: STUDENT_REGISTRATION_LABELS.confirmedBadge,
  };
}

export function normalizeApiInscription(apiInscription) {
  if (!apiInscription || typeof apiInscription !== 'object') {
    return null;
  }

  const amount = String(apiInscription.montant_tarif ?? '0.00');
  const amountCents = Number(apiInscription.montant_tarif_centimes ?? 0);

  return {
    id: apiInscription.id,
    dateInscription: apiInscription.date_inscription || null,
    status: apiInscription.statut || 'ACTIVE',
    displayStatus: apiInscription.statut_affichage || apiInscription.statut || 'CONFIRME',
    isConfirmed: Boolean(apiInscription.est_confirmee),
    isPendingPayment: Boolean(apiInscription.est_en_attente_paiement),
    isExpired: Boolean(apiInscription.est_expiree),
    isCancelled: Boolean(apiInscription.est_annulee),
    isPaid: Boolean(apiInscription.est_payante),
    amount,
    amountCents,
    amountText: formatPriceText(amount),
    paymentExpiresAt: apiInscription.date_expiration_paiement || null,
    remainingPaymentSeconds:
      apiInscription.secondes_restantes_paiement ?? null,
    paymentConfirmedAt: apiInscription.date_confirmation_paiement || null,
    confirmedBy: apiInscription.confirme_par || null,
    operationFinanciereId: apiInscription.operation_financiere_id ?? null,
    operationFinanciere: apiInscription.operation_financiere || null,
    student: apiInscription.utilisateur || null,
    eventId: apiInscription.evenement_id,
    event: apiInscription.evenement
      ? normalizeApiEvent(apiInscription.evenement)
      : null,
  };
}

export function getEventCategoryOptions() {
  return EVENT_CATEGORIES;
}

export async function fetchPublicEvents({
  category = 'all',
  search = '',
  statut = 'A_VENIR',
} = {}) {
  try {
    const response = await apiClient.get('/api/evenements', {
      params: {
        categorie: category && category !== 'all' ? category : undefined,
        search: search.trim() || undefined,
        statut: statut || undefined,
      },
    });

    const events = Array.isArray(response.data?.evenements)
      ? response.data.evenements.map(normalizeApiEvent).filter(Boolean)
      : [];

    return {
      ok: true,
      events,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de charger les événements.');
  }
}

export async function fetchManagedEvents({
  tab = 'UPCOMING',
  category = 'all',
  search = '',
} = {}) {
  try {
    const response = await apiClient.get('/api/gestion/evenements', {
      params: {
        tab,
        categorie: category && category !== 'all' ? category : undefined,
        search: search.trim() || undefined,
      },
    });

    const data = response.data || {};
    const events = Array.isArray(data.evenements)
      ? data.evenements.map(normalizeApiEvent).filter(Boolean)
      : [];
    const draftEvents = Array.isArray(data.brouillons)
      ? data.brouillons.map(normalizeApiEvent).filter(Boolean)
      : [];

    return {
      ok: true,
      events,
      draftEvents,
      categories: EVENT_CATEGORIES,
      counts: {
        upcoming: data.counts?.upcoming ?? 0,
        drafts: data.counts?.drafts ?? 0,
        past: data.counts?.past ?? 0,
        cancelled: data.counts?.cancelled ?? 0,
      },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger la liste des événements.'
    );
  }
}

function buildIsoDateTime(dateInput, timeInput) {
  const cleanDate = String(dateInput || '').trim();
  const cleanTime = String(timeInput || '18:00').trim() || '18:00';
  if (!cleanDate) {
    return null;
  }
  const localDate = new Date(`${cleanDate}T${cleanTime}:00`);
  if (Number.isNaN(localDate.getTime())) {
    return `${cleanDate}T${cleanTime}:00`;
  }
  return localDate.toISOString();
}

function buildEventMultipartPayload(
  formData,
  { asDraft = false, isUpdate = false, publishIfDraft = false } = {}
) {
  const payload = new FormData();

  if (isUpdate) {
    payload.append('_method', 'PUT');
    payload.append('publier', publishIfDraft ? '1' : '0');
  } else {
    payload.append('statut', asDraft ? 'BROUILLON' : 'A_VENIR');
  }

  payload.append('titre', String(formData.title || '').trim());
  payload.append('description', String(formData.description || '').trim());

  const isoDate = buildIsoDateTime(formData.dateInput, formData.timeInput);
  if (isoDate) {
    payload.append('date_evenement', isoDate);
  } else if (isUpdate) {
    payload.append('date_evenement', '');
  }

  payload.append('lieu', String(formData.location || '').trim());

  const cleanCategory = formData.category
    ? String(formData.category).trim()
    : '';
  if (cleanCategory) {
    payload.append('categorie', cleanCategory);
  } else if (isUpdate) {
    payload.append('categorie', '');
  }

  if (
    formData.totalCapacity !== '' &&
    formData.totalCapacity !== undefined &&
    formData.totalCapacity !== null
  ) {
    payload.append('capacite_max', String(Number(formData.totalCapacity)));
  }

  payload.append(
    'tarif',
    formData.priceAmount !== '' && formData.priceAmount !== undefined
      ? String(formData.priceAmount).trim()
      : '0.00'
  );

  if (formData.imageFile instanceof File) {
    payload.append('image', formData.imageFile);
  } else if (isUpdate && formData.removeImage) {
    payload.append('supprimer_image', '1');
  }

  return payload;
}

export async function createEventApi(formData, { asDraft = false } = {}) {
  try {
    await ensureCsrfCookie();
    const payload = buildEventMultipartPayload(formData, {
      asDraft,
      isUpdate: false,
    });
    const response = await apiClient.post('/api/evenements', payload);

    return {
      ok: true,
      message: response.data?.message || 'Événement enregistré.',
      event: normalizeApiEvent(response.data?.evenement),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de créer cet événement.');
  }
}

export async function updateEventApi(
  eventId,
  formData,
  { publishIfDraft = false } = {}
) {
  try {
    await ensureCsrfCookie();
    const payload = buildEventMultipartPayload(formData, {
      isUpdate: true,
      publishIfDraft,
    });
    const response = await apiClient.post(
      `/api/evenements/${eventId}`,
      payload
    );

    return {
      ok: true,
      message: response.data?.message || 'Modifications enregistrées.',
      event: normalizeApiEvent(response.data?.evenement),
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible d’enregistrer les modifications.'
    );
  }
}

export async function cancelEventApi(eventId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(`/api/evenements/${eventId}/annuler`);
    return {
      ok: true,
      message: response.data?.message || 'L’événement a été annulé.',
      event: normalizeApiEvent(response.data?.evenement),
      cancelledInscriptionsCount:
        response.data?.cancelled_inscriptions_count ?? 0,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible d’annuler cet événement.');
  }
}

export async function deleteEventApi(eventId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.delete(`/api/evenements/${eventId}`);
    return {
      ok: true,
      message: response.data?.message || 'L’événement a été supprimé.',
      deletedId: response.data?.deleted_id ?? eventId,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de supprimer cet événement.');
  }
}

export async function fetchStudentRegistrations() {
  try {
    const response = await apiClient.get('/api/mes-inscriptions');
    const data = response.data || {};
    const inscriptions = Array.isArray(data.inscriptions)
      ? data.inscriptions.map(normalizeApiInscription).filter(Boolean)
      : [];
    const confirmedInscriptions = inscriptions.filter((ins) => ins.isConfirmed);
    const pendingInscriptions = inscriptions.filter(
      (ins) => ins.isPendingPayment
    );
    const expiredInscriptions = inscriptions.filter((ins) => ins.isExpired);
    const cancelledInscriptions = inscriptions.filter((ins) => ins.isCancelled);
    const confirmedEvents = confirmedInscriptions
      .map((ins) => ins.event)
      .filter(Boolean);
    const suggestedEvents = Array.isArray(data.suggestions)
      ? data.suggestions.map(normalizeApiEvent).filter(Boolean)
      : [];

    return {
      ok: true,
      confirmedCount: data.confirmed_count ?? confirmedInscriptions.length,
      pendingCount: data.pending_count ?? pendingInscriptions.length,
      inscriptions,
      confirmedInscriptions,
      pendingInscriptions,
      expiredInscriptions,
      cancelledInscriptions,
      confirmedEvents,
      suggestedEvents,
      labels: { ...STUDENT_REGISTRATION_LABELS },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger tes inscriptions aux événements.'
    );
  }
}

export async function fetchEventRegistrationsForManagement(eventId) {
  try {
    const response = await apiClient.get(
      `/api/gestion/evenements/${eventId}/inscriptions`
    );
    const data = response.data || {};
    const inscriptions = Array.isArray(data.inscriptions)
      ? data.inscriptions.map(normalizeApiInscription).filter(Boolean)
      : [];

    return {
      ok: true,
      event: normalizeApiEvent(data.evenement),
      inscriptions,
      counts: {
        confirmed: data.counts?.confirmed ?? 0,
        pendingPayment: data.counts?.pending_payment ?? 0,
        expired: data.counts?.expired ?? 0,
        cancelled: data.counts?.cancelled ?? 0,
        total: data.counts?.total ?? inscriptions.length,
      },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger la liste des inscriptions de cet événement.'
    );
  }
}

export async function registerForEventApi(eventId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/evenements/${eventId}/inscription`
    );
    return {
      ok: true,
      message: response.data?.message || 'Ton inscription est confirmée.',
      inscription: normalizeApiInscription(response.data?.inscription),
      event: normalizeApiEvent(response.data?.evenement),
      reactivated: Boolean(response.data?.reactivated),
      requiresPayment: Boolean(response.data?.requires_payment),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de t’inscrire à cet événement.');
  }
}

export async function cancelRegistrationApi(eventId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.delete(
      `/api/evenements/${eventId}/inscription`
    );
    return {
      ok: true,
      message: response.data?.message || 'Ton inscription a été annulée.',
      event: normalizeApiEvent(response.data?.evenement),
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible d’annuler ton inscription à cet événement.'
    );
  }
}
