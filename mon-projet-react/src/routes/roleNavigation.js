import { ROLES } from '../data/authMockData';

const ROLE_DEFAULT_ROUTES = {
  ADMINISTRATEUR: '/admin',
  [ROLES.ADMIN]: '/admin',
  PRESIDENT: '/president/dashboard',
  [ROLES.PRESIDENT]: '/president/dashboard',
  SECRETAIRE: '/secretaire/dashboard',
  [ROLES.SECRETARY]: '/secretaire/dashboard',
  TRESORIER: '/tresorier/tresorerie',
  [ROLES.TREASURER]: '/tresorier/tresorerie',
  ETUDIANT: '/etudiant/profil',
  [ROLES.STUDENT]: '/etudiant/profil',
};

const ROLE_LOGO_ARIA_LABELS = {
  ADMINISTRATEUR: 'ELITE — Tableau de bord de l’Administrateur',
  [ROLES.ADMIN]: 'ELITE — Tableau de bord de l’Administrateur',
  PRESIDENT: 'ELITE — Tableau de bord du Président',
  [ROLES.PRESIDENT]: 'ELITE — Tableau de bord du Président',
  SECRETAIRE: 'ELITE — Tableau de bord du Secrétaire',
  [ROLES.SECRETARY]: 'ELITE — Tableau de bord du Secrétaire',
  TRESORIER: 'ELITE — Tableau de bord du Trésorier',
  [ROLES.TREASURER]: 'ELITE — Tableau de bord du Trésorier',
  ETUDIANT: 'ELITE — Espace étudiant',
  [ROLES.STUDENT]: 'ELITE — Espace étudiant',
};

export function getDefaultRouteForRole(role) {
  if (!role) {
    return '/';
  }

  const normalizedCode = String(role).trim().toUpperCase();
  return ROLE_DEFAULT_ROUTES[normalizedCode] || ROLE_DEFAULT_ROUTES[role] || '/';
}

export function getDefaultRouteForUser(user) {
  if (!user) {
    return '/';
  }

  return getDefaultRouteForRole(user.roleCode || user.role);
}

export function getLogoAriaLabelForUser(user) {
  if (!user) {
    return 'ELITE — Accueil';
  }

  const roleKey = user.roleCode || user.role;
  const normalizedCode = String(roleKey || '').trim().toUpperCase();
  return (
    ROLE_LOGO_ARIA_LABELS[normalizedCode] ||
    ROLE_LOGO_ARIA_LABELS[roleKey] ||
    'ELITE — Accueil'
  );
}
