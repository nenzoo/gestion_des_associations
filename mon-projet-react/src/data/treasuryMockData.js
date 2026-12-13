/**
 * Données de référence pour l'espace Trésorerie (Édition Trésorier & Lecture seule Présidente)
 * extraites des maquettes Figma :
 * - Trésorerie · Édition · Bureau (2:60784 / 2:60817) & Mobile (2:60987)
 * - Trésorerie · Lecture seule · Bureau (2:61162 / 2:61207) & Mobile (2:61358)
 * - Formulaire · Ajouter une transaction (2:62450) & Modifier une transaction (2:62495)
 * - Dialogue · Supprimer la transaction ? (2:62102)
 */

export const TREASURY_TRANSACTIONS_STORAGE_KEY =
  'clubmanager_treasury_transactions';

export const TRANSACTION_TYPES = {
  EXPENSE: 'DEPENSE',
  INCOME: 'RECETTE',
};

export const TRANSACTION_TYPE_LABELS = {
  DEPENSE: 'Dépense',
  RECETTE: 'Recette',
};

export const TREASURY_CATEGORIES = [
  'Solidarité',
  'Subventions',
  'Événements',
  'Billetterie',
  'Adhésions',
  'Communication',
  'Fonctionnement',
];

export const TREASURY_REFERENCE_META = {
  academicYearLabel: 'Exercice 2026–2027',
  updatedAtLabel: 'Données à jour au 8 novembre 2026',
  subtitleText: 'Exercice 2026–2027 · Données à jour au 8 novembre 2026',
  titleText: 'Les comptes, en toute clarté.',
  editEyebrowText: 'ESPACE TRÉSORERIE',
  readOnlyEyebrowText: 'PRÉSIDENCE · CONSULTATION',
  editBannerText:
    'Mode édition · Vous gérez les transactions. La présidence dispose uniquement d’un accès en lecture.',
  readOnlyBannerText:
    'Lecture seule · En tant que présidente, vous pouvez consulter les comptes. Seul Adam Benali, trésorier, peut ajouter, modifier ou supprimer des transactions.',
  balanceNoteText: 'Recettes − dépenses · Solde initial 0 DH',
  chartPeriodNote:
    'Cumul du 1er septembre au 8 novembre 2026 · Solde initial : 0,00 DH',
  chartMonths: [
    { key: '2026-09', label: 'Sept.' },
    { key: '2026-10', label: 'Oct.' },
    { key: '2026-11', label: 'Nov.' },
  ],
};

/**
 * Six transactions initiales figurant dans les maquettes Figma (2:60898 & 2:61287) :
 * - Recettes (3) : 2 480,00 € + 1 152,00 € + 600,00 € = 4 232,00 €
 * - Dépenses (3) : 1 200,00 € + 720,00 € + 472,00 € = 2 392,00 €
 * - Solde disponible : 4 232,00 € − 2 392,00 € = 1 840,00 €
 */
export const INITIAL_TREASURY_TRANSACTIONS = [
  {
    id: 'trx-materiel-campus-solidaire',
    type: TRANSACTION_TYPES.EXPENSE,
    typeLabel: TRANSACTION_TYPE_LABELS.DEPENSE,
    label: 'Matériel · Campus solidaire',
    category: 'Solidarité',
    amount: 472,
    dateIso: '2026-11-07',
    dateLabel: '7 nov. 2026',
    note: 'Achat de fournitures et kits solidaires pour la journée Campus solidaire.',
    receipt: 'facture-campus-solidaire-2026.pdf',
  },
  {
    id: 'trx-subvention-lyon2',
    type: TRANSACTION_TYPES.INCOME,
    typeLabel: TRANSACTION_TYPE_LABELS.RECETTE,
    label: 'Subvention Université Ibn Zohr',
    category: 'Subventions',
    amount: 600,
    dateIso: '2026-11-03',
    dateLabel: '3 nov. 2026',
    note: 'Versement de la commission vie étudiante — Centre d’Excellence IT d’Agadir.',
    receipt: 'notification-subvention-uiz.pdf',
  },
  {
    id: 'trx-traiteur-nuit-lumieres',
    type: TRANSACTION_TYPES.EXPENSE,
    typeLabel: TRANSACTION_TYPE_LABELS.DEPENSE,
    label: 'Traiteur · Nuit des Lumières',
    category: 'Événements',
    amount: 720,
    dateIso: '2026-10-30',
    dateLabel: '30 oct. 2026',
    note: 'Acompte et prestation buffet pour la soirée annuelle.',
    receipt: 'facture-traiteur-lumieres.pdf',
  },
  {
    id: 'trx-billets-nuit-lumieres',
    type: TRANSACTION_TYPES.INCOME,
    typeLabel: TRANSACTION_TYPE_LABELS.RECETTE,
    label: 'Billets · Nuit des Lumières',
    category: 'Billetterie',
    amount: 1152,
    dateIso: '2026-10-28',
    dateLabel: '28 oct. 2026',
    note: 'Recettes de la billetterie étudiante (144 places à 8 DH).',
    receipt: 'recap-billetterie-lumieres.pdf',
  },
  {
    id: 'trx-location-la-sucriere',
    type: TRANSACTION_TYPES.EXPENSE,
    typeLabel: TRANSACTION_TYPE_LABELS.DEPENSE,
    label: 'Location · La Sucrière',
    category: 'Événements',
    amount: 1200,
    dateIso: '2026-09-24',
    dateLabel: '24 sept. 2026',
    note: 'Réservation de la salle et équipement technique La Sucrière.',
    receipt: 'contrat-location-sucriere.pdf',
  },
  {
    id: 'trx-cotisations-membres',
    type: TRANSACTION_TYPES.INCOME,
    typeLabel: TRANSACTION_TYPE_LABELS.RECETTE,
    label: 'Cotisations · 248 membres',
    category: 'Adhésions',
    amount: 2480,
    dateIso: '2026-09-20',
    dateLabel: '20 sept. 2026',
    note: 'Cotisations annuelles des 248 membres actifs (10 DH par membre).',
    receipt: 'registre-cotisations-2026.pdf',
  },
];
