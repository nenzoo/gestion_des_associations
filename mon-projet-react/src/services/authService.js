import {
  INITIAL_LOGIN_FORM,
  INITIAL_MEMBERSHIP_FORM,
  MEMBERSHIP_STATUS,
  ROLES,
  TRUST_AVATARS,
} from '../data/authMockData.js';
import {
  apiClient,
  ensureCsrfCookie,
  extractApiError,
} from './apiClient.js';

const LEGACY_SESSION_STORAGE_KEY = 'clubmanager_current_user';

const ROLE_CODE_TO_UI_LABEL = {
  ADMINISTRATEUR: ROLES.ADMIN,
  ETUDIANT: ROLES.STUDENT,
  PRESIDENT: ROLES.PRESIDENT,
  SECRETAIRE: ROLES.SECRETARY,
  TRESORIER: ROLES.TREASURER,
};

let inMemorySessionUser = null;

function clearLegacyLocalSession() {
  try {
    if (typeof window !== 'undefined' && window.localStorage) {
      window.localStorage.removeItem(LEGACY_SESSION_STORAGE_KEY);
    }
  } catch {
    // Ignore storage access errors
  }
}

function notifyUserSessionChanged() {
  try {
    if (
      typeof window !== 'undefined' &&
      typeof window.dispatchEvent === 'function'
    ) {
      window.dispatchEvent(new Event('clubmanager:user-updated'));
    }
  } catch {
    // Ignore event dispatch errors
  }
}

export function normalizeApiUser(apiUser) {
  if (!apiUser || typeof apiUser !== 'object') {
    return null;
  }

  const roleCode = String(apiUser.role || '').toUpperCase();
  const uiRole =
    ROLE_CODE_TO_UI_LABEL[roleCode] || apiUser.role_label || ROLES.STUDENT;
  const statutAdhesion = apiUser.statut_adhesion ?? null;

  return {
    id: String(apiUser.id),
    apiId: apiUser.id,
    firstName: apiUser.prenom || '',
    lastName: apiUser.nom || '',
    email: apiUser.email || '',
    personalEmail: apiUser.email_personnel || apiUser.email || '',
    institutionalEmail: apiUser.email_institutionnel || null,
    telephone: apiUser.telephone || '',
    studentNumber: apiUser.numero_etudiant || '',
    role: uiRole,
    roleCode,
    roleLabel: apiUser.role_label || uiRole,
    statutAdhesion,
    compteActif: apiUser.compte_actif !== false,
    dateFinMandat: apiUser.date_fin_mandat || null,
    isFormerPresident: Boolean(apiUser.est_ancien_president),
    membershipStatus:
      roleCode === 'ADMINISTRATEUR' ? null : MEMBERSHIP_STATUS.ACCEPTEE,
    membershipAccessStatus: statutAdhesion,
    revocationReason: apiUser.motif_revocation || '',
    revokedAt: apiUser.date_revocation || null,
    demandeAdhesionId: apiUser.demande_adhesion_id ?? null,
    isBoardAccount: Boolean(apiUser.is_board_account),
  };
}

export function setAuthenticatedSessionUser(user) {
  inMemorySessionUser = user || null;
  clearLegacyLocalSession();
  notifyUserSessionChanged();
}

export function getCurrentUser() {
  return inMemorySessionUser ? { ...inMemorySessionUser } : null;
}

export function getCurrentSessionUser() {
  return getCurrentUser();
}

export function getInitialMembershipForm() {
  return { ...INITIAL_MEMBERSHIP_FORM };
}

export function getInitialLoginForm() {
  return {
    ...INITIAL_LOGIN_FORM,
    email: import.meta.env.DEV ? INITIAL_LOGIN_FORM.email : '',
    password: '',
  };
}

export function getTrustAvatars() {
  return TRUST_AVATARS;
}

export async function fetchCurrentUser() {
  try {
    const response = await apiClient.get('/api/me');
    const normalized = normalizeApiUser(response.data?.user);
    setAuthenticatedSessionUser(normalized);
    return {
      ok: true,
      user: normalized,
    };
  } catch (error) {
    setAuthenticatedSessionUser(null);
    return extractApiError(error, 'Session non authentifiée.');
  }
}

export async function loginWithCredentials({
  email,
  password,
  rememberMe = false,
}) {
  const cleanEmail = String(email || '')
    .trim()
    .toLowerCase();

  if (!cleanEmail || !password) {
    return {
      ok: false,
      code: 'MISSING_CREDENTIALS',
      error: 'Saisis ton adresse e-mail de connexion et ton mot de passe.',
    };
  }

  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/login', {
      email: cleanEmail,
      password,
      remember: Boolean(rememberMe),
    });

    const normalized = normalizeApiUser(response.data?.user);
    setAuthenticatedSessionUser(normalized);

    return {
      ok: true,
      user: normalized,
    };
  } catch (error) {
    setAuthenticatedSessionUser(null);
    return extractApiError(error, 'Adresse e-mail ou mot de passe incorrect.');
  }
}

export async function logout() {
  try {
    await ensureCsrfCookie();
    await apiClient.post('/api/logout');
  } catch {
    // Nettoyer l'état local même si la session serveur était déjà expirée
  } finally {
    setAuthenticatedSessionUser(null);
  }
}

export async function submitMembershipRequest(formData = {}) {
  const cleanFirstName = String(formData.firstName || '').trim();
  const cleanLastName = String(formData.lastName || '').trim();
  const cleanEmail = String(formData.email || '')
    .trim()
    .toLowerCase();
  const cleanStudentNumber = String(formData.studentNumber || '').trim();

  if (
    !cleanFirstName ||
    !cleanLastName ||
    !cleanEmail ||
    !cleanStudentNumber
  ) {
    return {
      ok: false,
      code: 'MISSING_FIELDS',
      error: 'Merci de renseigner tous les champs obligatoires (*).',
    };
  }

  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/demandes-adhesion', {
      nom: cleanLastName,
      prenom: cleanFirstName,
      email: cleanEmail,
      numero_etudiant: cleanStudentNumber,
    });

    const demande = response.data?.demande;

    return {
      ok: true,
      message: response.data?.message || 'Ta demande a bien été enregistrée.',
      request: {
        id: demande?.id,
        firstName: demande?.prenom || cleanFirstName,
        lastName: demande?.nom || cleanLastName,
        email: demande?.email || cleanEmail,
        studentNumber: demande?.numero_etudiant || cleanStudentNumber,
        status: demande?.statut || MEMBERSHIP_STATUS.EN_ATTENTE,
        submittedAt: demande?.date_demande || new Date().toISOString(),
      },
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible d’enregistrer ta demande d’adhésion.'
    );
  }
}

export async function activateAccountPassword({
  email,
  token,
  password,
  passwordConfirmation,
}) {
  const cleanEmail = String(email || '')
    .trim()
    .toLowerCase();
  const cleanToken = String(token || '').trim();

  if (!cleanEmail || !cleanToken) {
    return {
      ok: false,
      code: 'MISSING_TOKEN',
      error: 'Le lien d’activation est incomplet ou invalide.',
    };
  }

  try {
    await ensureCsrfCookie();
    const response = await apiClient.post('/api/activation-mot-de-passe', {
      email: cleanEmail,
      token: cleanToken,
      password,
      password_confirmation: passwordConfirmation,
    });

    return {
      ok: true,
      message:
        response.data?.message ||
        'Ton mot de passe a bien été enregistré. Tu peux maintenant te connecter.',
    };
  } catch (error) {
    return extractApiError(
      error,
      'Impossible d’activer ton compte avec ce lien.'
    );
  }
}

export function getLatestMembershipRequest({
  request,
  email,
  status,
  firstName,
  lastName,
  studentNumber,
  reason,
} = {}) {
  if (request && typeof request === 'object' && request.email) {
    return request;
  }

  if (email && status) {
    return {
      id: null,
      firstName: firstName || 'Étudiant',
      lastName: lastName || '',
      email,
      studentNumber: studentNumber || '',
      status,
      reason: reason || '',
    };
  }

  return null;
}
