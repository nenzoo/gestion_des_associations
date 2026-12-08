import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';
import { normalizeApiUser } from './authService.js';

function formatShortFrenchDate(isoDate) {
  if (!isoDate) {
    return '—';
  }
  const parsed = new Date(isoDate);
  if (Number.isNaN(parsed.getTime())) {
    return '—';
  }
  return new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(parsed);
}

function formatRevokedShortDate(isoDate) {
  if (!isoDate) {
    return 'Révoquée';
  }
  const parsed = new Date(isoDate);
  if (Number.isNaN(parsed.getTime())) {
    return 'Révoquée';
  }
  const formatted = new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'short',
  }).format(parsed);
  return `Révoquée le ${formatted}`;
}

function normalizeDemandeItem(demande) {
  return {
    id: demande.id,
    firstName: demande.prenom || '',
    lastName: demande.nom || '',
    email: demande.email || '',
    studentNumber: demande.numero_etudiant || '',
    status: demande.statut,
    submittedAt: demande.date_demande,
    submittedAtLabel: formatShortFrenchDate(demande.date_demande),
    processedAt: demande.updated_at,
    processedAtLabel: formatShortFrenchDate(demande.updated_at),
    processedBy: 'le bureau',
    reason: demande.motif_refus || '',
    utilisateurId: demande.utilisateur_id ?? null,
  };
}

function normalizeMemberItem(apiMember) {
  const normalized = normalizeApiUser(apiMember);
  const badgeLabel = normalized.statutAdhesion || 'ACTIVE';

  return {
    ...normalized,
    badgeLabel,
    revokedAtLabel:
      badgeLabel === 'REVOQUEE'
        ? formatRevokedShortDate(normalized.revokedAt)
        : '',
  };
}

export async function fetchMembershipRequests({
  tab = 'EN_ATTENTE',
  search = '',
  sortOrder = 'oldest',
} = {}) {
  try {
    const response = await apiClient.get('/api/demandes-adhesion', {
      params: {
        statut: tab,
        search: search.trim() || undefined,
        sort: sortOrder === 'newest' ? 'newest' : 'oldest',
      },
    });

    const data = response.data || {};
    const items = Array.isArray(data.demandes)
      ? data.demandes.map(normalizeDemandeItem)
      : [];
    const recentDecisions = Array.isArray(data.recent_decisions)
      ? data.recent_decisions.map(normalizeDemandeItem)
      : [];

    return {
      ok: true,
      items,
      recentDecisions,
      counts: {
        pending: data.counts?.pending ?? 0,
        accepted: data.counts?.accepted ?? 0,
        refused: data.counts?.refused ?? 0,
      },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger les demandes d’adhésion.'
    );
  }
}

export async function acceptMembershipRequestApi(requestId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/demandes-adhesion/${requestId}/accepter`
    );
    return {
      ok: true,
      message:
        response.data?.message || 'La demande d’adhésion a été acceptée.',
      demande: response.data?.demande
        ? normalizeDemandeItem(response.data.demande)
        : null,
      utilisateur: response.data?.utilisateur
        ? normalizeMemberItem(response.data.utilisateur)
        : null,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible d’accepter cette demande.');
  }
}

export async function refuseMembershipRequestApi(requestId, motif) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/demandes-adhesion/${requestId}/refuser`,
      { motif }
    );
    return {
      ok: true,
      message:
        response.data?.message || 'La demande d’adhésion a été refusée.',
      demande: response.data?.demande
        ? normalizeDemandeItem(response.data.demande)
        : null,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de refuser cette demande.');
  }
}

export async function fetchAssociationMembers({
  search = '',
  statusFilter = 'ALL',
} = {}) {
  try {
    const response = await apiClient.get('/api/membres', {
      params: {
        statut: statusFilter !== 'ALL' ? statusFilter : undefined,
        search: search.trim() || undefined,
      },
    });

    const data = response.data || {};
    const members = Array.isArray(data.membres)
      ? data.membres.map(normalizeMemberItem)
      : [];

    return {
      ok: true,
      members,
      activeCount: data.counts?.active ?? 0,
      revokedCount: data.counts?.revoked ?? 0,
      totalDirectoryCount: data.counts?.total ?? members.length,
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger l’annuaire des membres.'
    );
  }
}

export async function revokeAssociationMemberApi(memberId, motifRevocation) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(`/api/membres/${memberId}/revoquer`, {
      motif_revocation: motifRevocation,
    });
    return {
      ok: true,
      message:
        response.data?.message || 'L’adhésion du membre a été révoquée.',
      membre: response.data?.membre
        ? normalizeMemberItem(response.data.membre)
        : null,
      cancelledInscriptionsCount:
        response.data?.cancelled_inscriptions_count ?? 0,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de révoquer ce membre.');
  }
}

export async function reactivateAssociationMemberApi(memberId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/membres/${memberId}/reactiver`
    );
    return {
      ok: true,
      message:
        response.data?.message || 'L’adhésion du membre a été réactivée.',
      membre: response.data?.membre
        ? normalizeMemberItem(response.data.membre)
        : null,
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de réactiver ce membre.');
  }
}

export function buildMembersCsv(members = []) {
  const header = ['Nom complet', 'E-mail', 'Numéro étudiant', 'Rôle', 'Statut'];
  const rows = members.map((m) => [
    `${m.firstName} ${m.lastName}`.trim(),
    m.email,
    m.studentNumber || '',
    m.role,
    m.badgeLabel,
  ]);
  return [header, ...rows].map((row) => row.join(';')).join('\n');
}
