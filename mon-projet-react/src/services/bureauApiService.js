import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';
import { normalizeApiUser } from './authService.js';

export async function fetchBureauOverview({ search = '' } = {}) {
  try {
    const response = await apiClient.get('/api/bureau', {
      params: {
        search: String(search || '').trim() || undefined,
      },
    });
    const data = response.data || {};
    return {
      ok: true,
      secretaire: data.secretaire ? normalizeApiUser(data.secretaire) : null,
      tresorier: data.tresorier ? normalizeApiUser(data.tresorier) : null,
      institutionalEmails:
        data.adresses_institutionnelles &&
        typeof data.adresses_institutionnelles === 'object'
          ? data.adresses_institutionnelles
          : {},
      candidats: Array.isArray(data.candidats)
        ? data.candidats.map(normalizeApiUser).filter(Boolean)
        : [],
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger la gestion du bureau.'
    );
  }
}

export async function assignBureauRoleApi({ role, utilisateurId }) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/bureau/nommer', {
      role,
      utilisateur_id: Number(utilisateurId),
    });
    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Le poste du bureau a été mis à jour.',
      role: data.role || role,
      previousHolder: data.ancien_titulaire
        ? normalizeApiUser(data.ancien_titulaire)
        : null,
      newHolder: data.nouveau_titulaire
        ? normalizeApiUser(data.nouveau_titulaire)
        : null,
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de mettre à jour ce poste du bureau.'
    );
  }
}
