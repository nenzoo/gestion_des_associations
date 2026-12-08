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

export function normalizeApiAnnouncement(apiAnn) {
  if (!apiAnn || typeof apiAnn !== 'object') {
    return null;
  }

  const authorName =
    apiAnn.auteur?.nom_complet || 'Bureau Agora';
  const content = String(apiAnn.contenu || '');
  const publishedIso = apiAnn.date_publication || apiAnn.created_at || null;

  return {
    id: apiAnn.id,
    title: String(apiAnn.titre || ''),
    category: String(apiAnn.categorie || 'Vie associative'),
    content,
    excerpt: content,
    dateIso: publishedIso,
    date: formatAnnouncementDate(publishedIso),
    authorName,
    author: `Par ${authorName} · Bureau Agora`,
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

export async function createAnnouncementApi(formData) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/annonces', {
      titre: String(formData.title || '').trim(),
      categorie: String(formData.category || '').trim(),
      contenu: String(formData.content || '').trim(),
    });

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
    const response = await apiClient.put(`/api/annonces/${announcementId}`, {
      titre: String(formData.title || '').trim(),
      categorie: String(formData.category || '').trim(),
      contenu: String(formData.content || '').trim(),
    });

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
