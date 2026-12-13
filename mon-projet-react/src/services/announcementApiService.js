import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';

export const ANNOUNCEMENT_CATEGORIES = [
  'Vie associative',
  'Permanence',
  'Solidarité',
  'Événements',
  'Campus',
];

function formatAnnouncementDate(isoDate) {
  if (!isoDate) {
    return '—';
  }
  const date = new Date(isoDate);
  if (Number.isNaN(date.getTime())) {
    return '—';
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(date);
}

function formatAnnouncementFullDate(isoDate) {
  if (!isoDate) {
    return '—';
  }
  const date = new Date(isoDate);
  if (Number.isNaN(date.getTime())) {
    return '—';
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date);
}

function formatAnnouncementTime(isoDate) {
  if (!isoDate) {
    return '';
  }
  const date = new Date(isoDate);
  if (Number.isNaN(date.getTime())) {
    return '';
  }

  return new Intl.DateTimeFormat('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Africa/Casablanca',
  }).format(date);
}

const AUTHOR_ROLE_LABELS = {
  PRESIDENT: 'Présidence',
  SECRETAIRE: 'Secrétariat',
  TRESORIER: 'Trésorerie',
  ADMINISTRATEUR: 'Administration',
};

export function normalizeApiAnnouncement(apiAnn) {
  if (!apiAnn || typeof apiAnn !== 'object') {
    return null;
  }

  const authorName =
    apiAnn.auteur?.nom_complet || 'Bureau ELITE';
  const authorRoleCode = String(apiAnn.auteur?.role || '').toUpperCase();
  const authorRoleLabel = AUTHOR_ROLE_LABELS[authorRoleCode] || 'Bureau ELITE';
  const content = String(apiAnn.contenu || '');
  const publishedIso = apiAnn.date_publication || apiAnn.created_at || null;
  const updatedIso = apiAnn.updated_at || null;

  return {
    id: apiAnn.id,
    title: String(apiAnn.titre || ''),
    category: String(apiAnn.categorie || 'Vie associative'),
    imageUrl: apiAnn.image_url || null,
    imagePath: apiAnn.image_path || null,
    content,
    excerpt: content,
    dateIso: publishedIso,
    date: formatAnnouncementDate(publishedIso),
    fullDate: formatAnnouncementFullDate(publishedIso),
    publishedTime: formatAnnouncementTime(publishedIso),
    updatedIso,
    updatedFullDate: formatAnnouncementFullDate(updatedIso),
    authorName,
    authorRoleLabel,
    author: `Par ${authorName} · Bureau ELITE`,
    publicationStatus: 'Publiée',
    visibilityNote: 'Visible sur le site public et dans l’espace membre',
    utilisateurId: apiAnn.utilisateur_id ?? null,
  };
}

export async function fetchPublicAnnouncements({
  search = '',
  category = 'ALL',
  limit = null,
} = {}) {
  try {
    const cleanCategory = String(category || '').trim();
    const response = await apiClient.get('/api/annonces', {
      params: {
        search: String(search || '').trim() || undefined,
        categorie:
          cleanCategory && cleanCategory.toUpperCase() !== 'ALL'
            ? cleanCategory
            : undefined,
        limit: limit && Number(limit) > 0 ? Number(limit) : undefined,
      },
    });

    const data = response.data || {};
    const announcements = Array.isArray(data.annonces)
      ? data.annonces.map(normalizeApiAnnouncement).filter(Boolean)
      : [];

    return {
      ok: true,
      announcements,
      categories: Array.isArray(data.categories)
        ? data.categories
        : ANNOUNCEMENT_CATEGORIES,
      totalCount: Number(data.total_count ?? announcements.length),
      totalPublishedCount: Number(
        data.total_published_count ?? data.total_count ?? announcements.length
      ),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de charger les annonces.');
  }
}

export async function fetchPublicAnnouncementById(announcementId) {
  const cleanId = String(announcementId ?? '').trim();
  if (!/^\d+$/.test(cleanId)) {
    return {
      ok: false,
      status: 404,
      code: 'NOT_FOUND',
      error: 'L’annonce demandée est introuvable.',
    };
  }

  try {
    const response = await apiClient.get(`/api/annonces/${cleanId}`);
    const announcement = normalizeApiAnnouncement(response.data?.annonce);
    if (!announcement) {
      return {
        ok: false,
        status: 404,
        code: 'NOT_FOUND',
        error: 'L’annonce demandée est introuvable.',
      };
    }

    return {
      ok: true,
      announcement,
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger cette annonce pour le moment.'
    );
  }
}

function buildAnnouncementMultipartPayload(formData, { isUpdate = false } = {}) {
  const payload = new FormData();

  if (isUpdate) {
    payload.append('_method', 'PUT');
  }

  payload.append('titre', String(formData.title || '').trim());
  payload.append('categorie', String(formData.category || '').trim());
  payload.append('contenu', String(formData.content || '').trim());

  if (formData.imageFile instanceof File) {
    payload.append('image', formData.imageFile);
  } else if (isUpdate && formData.removeImage) {
    payload.append('supprimer_image', '1');
  }

  return payload;
}

export async function createAnnouncementApi(formData) {
  try {
    await ensureCsrfCookie();
    const payload = buildAnnouncementMultipartPayload(formData, {
      isUpdate: false,
    });
    const response = await apiClient.post('/api/annonces', payload);

    return {
      ok: true,
      message:
        response.data?.message || 'L’annonce est maintenant publiée.',
      announcement: normalizeApiAnnouncement(response.data?.annonce),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de publier cette annonce.');
  }
}

export async function updateAnnouncementApi(announcementId, formData) {
  try {
    await ensureCsrfCookie();
    const payload = buildAnnouncementMultipartPayload(formData, {
      isUpdate: true,
    });
    const response = await apiClient.post(
      `/api/annonces/${announcementId}`,
      payload
    );

    return {
      ok: true,
      message:
        response.data?.message || 'Les modifications ont été enregistrées.',
      announcement: normalizeApiAnnouncement(response.data?.annonce),
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible d’enregistrer les modifications.'
    );
  }
}

export async function deleteAnnouncementApi(announcementId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.delete(`/api/annonces/${announcementId}`);

    return {
      ok: true,
      message: response.data?.message || 'L’annonce a été supprimée.',
      deletedId: response.data?.deleted_id ?? announcementId,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de supprimer cette annonce.');
  }
}
