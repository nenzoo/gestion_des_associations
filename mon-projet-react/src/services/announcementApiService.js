import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';

export const ANNOUNCEMENT_CATEGORIES = [
  'Vie associative',
  'Permanence',
  'Solidarité',
  'Événements',
  'Campus',
];

export const PUBLICATION_TYPES = {
  SHORT: 'ANNONCE_COURTE',
  ARTICLE: 'ARTICLE_DETAILLE',
};

export const PUBLICATION_TYPE_LABELS = {
  [PUBLICATION_TYPES.SHORT]: 'Annonce courte',
  [PUBLICATION_TYPES.ARTICLE]: 'Article détaillé',
};

export const MAX_ADDITIONAL_IMAGES = 8;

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

function stripTagsToPlainText(value) {
  return String(value || '')
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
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

  const authorName = apiAnn.auteur?.nom_complet || 'Bureau ELITE';
  const authorRoleCode = String(apiAnn.auteur?.role || '').toUpperCase();
  const authorRoleLabel = AUTHOR_ROLE_LABELS[authorRoleCode] || 'Bureau ELITE';

  const typePublication =
    apiAnn.type_publication === PUBLICATION_TYPES.ARTICLE
      ? PUBLICATION_TYPES.ARTICLE
      : PUBLICATION_TYPES.SHORT;
  const isDetailedArticle = typePublication === PUBLICATION_TYPES.ARTICLE;
  const typeLabel =
    String(apiAnn.type_label || '').trim() ||
    PUBLICATION_TYPE_LABELS[typePublication];

  const content = String(apiAnn.contenu || '');
  const summary =
    String(apiAnn.resume || '').trim() ||
    stripTagsToPlainText(content).slice(0, 220);

  const additionalImages = Array.isArray(apiAnn.images_supplementaires)
    ? apiAnn.images_supplementaires
        .filter((img) => img && img.image_url)
        .map((img, index) => ({
          id: img.id,
          imageUrl: String(img.image_url),
          caption: String(img.legende || ''),
          order: Number(img.ordre ?? index),
        }))
    : [];

  const publishedIso = apiAnn.date_publication || apiAnn.created_at || null;
  const updatedIso = apiAnn.updated_at || null;

  return {
    id: apiAnn.id,
    typePublication,
    typeLabel,
    isDetailedArticle,
    title: String(apiAnn.titre || ''),
    summary,
    category: String(apiAnn.categorie || 'Vie associative'),
    imageUrl: apiAnn.image_url || null,
    imagePath: apiAnn.image_path || null,
    content,
    excerpt: summary,
    additionalImages,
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
  typePublication = 'ALL',
  limit = null,
} = {}) {
  try {
    const cleanCategory = String(category || '').trim();
    const cleanType = String(typePublication || '').trim().toUpperCase();

    const response = await apiClient.get('/api/annonces', {
      params: {
        search: String(search || '').trim() || undefined,
        categorie:
          cleanCategory && cleanCategory.toUpperCase() !== 'ALL'
            ? cleanCategory
            : undefined,
        type_publication:
          cleanType && cleanType !== 'ALL' ? cleanType : undefined,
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
    return extractApiError(error, 'Impossible de charger les publications.');
  }
}

export async function fetchPublicAnnouncementById(announcementId) {
  const cleanId = String(announcementId ?? '').trim();
  if (!/^\d+$/.test(cleanId)) {
    return {
      ok: false,
      status: 404,
      code: 'NOT_FOUND',
      error: 'La publication demandée est introuvable.',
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
        error: 'La publication demandée est introuvable.',
      };
    }

    return {
      ok: true,
      announcement,
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger cette publication pour le moment.'
    );
  }
}

function buildAnnouncementMultipartPayload(formData, { isUpdate = false } = {}) {
  const payload = new FormData();

  if (isUpdate) {
    payload.append('_method', 'PUT');
  }

  const typePublication =
    formData.typePublication === PUBLICATION_TYPES.ARTICLE
      ? PUBLICATION_TYPES.ARTICLE
      : PUBLICATION_TYPES.SHORT;

  payload.append('type_publication', typePublication);
  payload.append('titre', String(formData.title || '').trim());
  payload.append('resume', String(formData.summary || '').trim());
  payload.append('categorie', String(formData.category || '').trim());
  payload.append('contenu', String(formData.content || '').trim());

  if (formData.imageFile instanceof File) {
    payload.append('image', formData.imageFile);
  } else if (isUpdate && formData.removeImage) {
    payload.append('supprimer_image', '1');
  }

  if (typePublication === PUBLICATION_TYPES.ARTICLE) {
    if (Array.isArray(formData.additionalImageFiles)) {
      formData.additionalImageFiles.forEach((file) => {
        if (file instanceof File) {
          payload.append('images_supplementaires[]', file);
        }
      });
    }

    if (isUpdate && Array.isArray(formData.removedImageIds)) {
      formData.removedImageIds.forEach((imageId) => {
        if (imageId !== null && imageId !== undefined && imageId !== '') {
          payload.append('supprimer_images_ids[]', String(imageId));
        }
      });
    }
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
        response.data?.message || 'La publication est maintenant en ligne.',
      announcement: normalizeApiAnnouncement(response.data?.annonce),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de publier ce contenu.');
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
      message: response.data?.message || 'La publication a été supprimée.',
      deletedId: response.data?.deleted_id ?? announcementId,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de supprimer cette publication.');
  }
}
