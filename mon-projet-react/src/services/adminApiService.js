import { apiClient, ensureCsrfCookie, extractApiError } from './apiClient.js';

function normalizeAdminAccount(apiAccount) {
  if (!apiAccount || typeof apiAccount !== 'object') {
    return null;
  }

  return {
    id: apiAccount.id,
    firstName: String(apiAccount.prenom || ''),
    lastName: String(apiAccount.nom || ''),
    fullName: `${apiAccount.prenom || ''} ${apiAccount.nom || ''}`.trim(),
    email: String(apiAccount.email || ''),
    personalEmail: String(apiAccount.email_personnel || apiAccount.email || ''),
    institutionalEmail: apiAccount.email_institutionnel || null,
    telephone: String(apiAccount.telephone || ''),
    studentNumber: String(apiAccount.numero_etudiant || ''),
    roleCode: String(apiAccount.role || ''),
    roleLabel: String(apiAccount.role_label || apiAccount.role || ''),
    isActive: apiAccount.compte_actif !== false,
    endedMandateAt: apiAccount.date_fin_mandat || null,
    isFormerPresident: Boolean(apiAccount.est_ancien_president),
    membershipStatus: apiAccount.statut_adhesion ?? null,
    pendingActivation: Boolean(apiAccount.en_attente_activation),
    createdAt: apiAccount.created_at || null,
  };
}

function mapValidationFieldErrors(extracted) {
  const rawErrors = extracted.errors || {};
  const fieldErrors = {};
  Object.entries(rawErrors).forEach(([field, messages]) => {
    const firstMsg = Array.isArray(messages) ? messages[0] : String(messages);
    if (firstMsg) {
      fieldErrors[field] = firstMsg;
    }
  });
  return {
    ...extracted,
    fieldErrors,
  };
}

export async function fetchInitialPresidentStatus() {
  try {
    const response = await apiClient.get('/api/admin/president-initial');
    const data = response.data || {};
    return {
      ok: true,
      initialized: Boolean(data.initialized),
      pendingActivation: Boolean(data.en_attente_activation),
      president: normalizeAdminAccount(data.president),
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de vérifier l’état du compte initial de la Présidente.'
    );
  }
}

export async function createInitialPresidentApi(formData) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/admin/president-initial', {
      nom: String(formData.nom || '').trim(),
      prenom: String(formData.prenom || '').trim(),
      email: String(formData.email || '').trim().toLowerCase(),
      telephone: String(formData.telephone || '').trim() || null,
      numero_etudiant: String(formData.numero_etudiant || '').trim() || null,
    });

    const data = response.data || {};
    return {
      ok: true,
      message:
        data.message ||
        'Le compte initial de la Présidente a été créé. En attente d’activation.',
      initialized: true,
      pendingActivation: Boolean(data.en_attente_activation),
      president: normalizeAdminAccount(data.president),
    };
  } catch (error) {
    return mapValidationFieldErrors(
      extractApiError(
        error,
        'Impossible de créer le compte initial de la Présidente.'
      )
    );
  }
}

export async function fetchBoardAccessList() {
  try {
    const response = await apiClient.get('/api/admin/acces');
    const data = response.data || {};
    const accounts = Array.isArray(data.comptes)
      ? data.comptes.map(normalizeAdminAccount).filter(Boolean)
      : [];

    return {
      ok: true,
      accounts,
      counts: {
        active: Number(data.counts?.active ?? 0),
        disabled: Number(data.counts?.disabled ?? 0),
        former: Number(data.counts?.former ?? 0),
        total: Number(data.counts?.total ?? accounts.length),
      },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger la liste des accès du bureau.'
    );
  }
}

export async function deactivateBoardAccountApi(userId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/admin/acces/${userId}/desactiver`
    );
    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Le compte a été désactivé.',
      account: normalizeAdminAccount(data.compte),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de désactiver ce compte.');
  }
}

export async function reactivateBoardAccountApi(userId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post(
      `/api/admin/acces/${userId}/reactiver`
    );
    const data = response.data || {};
    return {
      ok: true,
      message: data.message || 'Le compte a été réactivé.',
      account: normalizeAdminAccount(data.compte),
    };
  } catch (error) {
    return extractApiError(error, 'Impossible de réactiver ce compte.');
  }
}

export async function fetchPresidentCandidates({ search = '' } = {}) {
  try {
    const response = await apiClient.get('/api/admin/candidats-presidence', {
      params: {
        search: String(search || '').trim() || undefined,
      },
    });
    const data = response.data || {};
    const candidates = Array.isArray(data.candidats)
      ? data.candidats.map(normalizeAdminAccount).filter(Boolean)
      : [];
    return {
      ok: true,
      candidates,
      total: Number(data.total ?? candidates.length),
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible de charger la liste des candidats éligibles à la présidence.'
    );
  }
}

export async function changePresidentApi(newPresidentId) {
  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/admin/president/changer', {
      nouveau_president_id: Number(newPresidentId),
    });
    const data = response.data || {};
    return {
      ok: true,
      message:
        data.message || 'Le changement de présidence a été effectué.',
      formerPresident: normalizeAdminAccount(data.ancien_president),
      newPresident: normalizeAdminAccount(data.nouveau_president),
    };
  } catch (error) {
    return mapValidationFieldErrors(
      extractApiError(error, 'Impossible d’effectuer le changement de présidence.')
    );
  }
}
