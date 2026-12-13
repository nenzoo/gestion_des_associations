import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ANNOUNCEMENT_CATEGORIES,
  PUBLICATION_TYPES,
  fetchPublicAnnouncements,
  createAnnouncementApi,
  updateAnnouncementApi,
  deleteAnnouncementApi,
} from '../../services/announcementApiService';
import plusIcon from '../../assets/icons/plus.svg';
import CoverImageField from '../../components/CoverImageField';
import RichTextEditor from '../../components/RichTextEditor';
import GalleryImagesField from '../../components/GalleryImagesField';
import './ManagementPages.css';

function SearchFieldIcon() {
  return (
    <svg
      width="17"
      height="17"
      viewBox="0 0 17 17"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M14.875 14.875L11.7938 11.7938M13.4583 7.79167C13.4583 10.9213 10.9213 13.4583 7.79167 13.4583C4.66205 13.4583 2.125 10.9213 2.125 7.79167C2.125 4.66205 4.66205 2.125 7.79167 2.125C10.9213 2.125 13.4583 4.66205 13.4583 7.79167Z"
        stroke="currentColor"
        strokeWidth="1.7"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function TriangleAlertModalIcon() {
  return (
    <svg
      width="23"
      height="23"
      viewBox="0 0 24 24"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M12 9V13M12 17H12.01M10.29 3.86L1.82 18C1.64537 18.3024 1.55296 18.6453 1.55199 18.9945C1.55101 19.3437 1.64149 19.6871 1.81442 19.9905C1.98736 20.2939 2.23672 20.5467 2.53771 20.7239C2.83869 20.901 3.18082 20.9962 3.53 21H20.47C20.8192 20.9962 21.1613 20.901 21.4623 20.7239C21.7633 20.5467 22.0126 20.2939 22.1856 19.9905C22.3585 19.6871 22.449 19.3437 22.448 18.9945C22.447 18.6453 22.3546 18.3024 22.18 18L13.71 3.86C13.5317 3.56611 13.2807 3.32312 12.9812 3.15448C12.6817 2.98585 12.3437 2.89725 12 2.89725C11.6563 2.89725 11.3183 2.98585 11.0188 3.15448C10.7193 3.32312 10.4683 3.56611 10.29 3.86Z"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function CloseModalIcon() {
  return (
    <svg
      width="18"
      height="18"
      viewBox="0 0 18 18"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M13.5 4.5L4.5 13.5M4.5 4.5L13.5 13.5"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function htmlToPlainText(html) {
  return String(html || '')
    .replace(/<\/(p|h2|h3|li)>/gi, '\n')
    .replace(/<br\s*\/?>/gi, '\n')
    .replace(/<[^>]+>/g, '')
    .replace(/\n{3,}/g, '\n\n')
    .trim();
}

function plainTextToSimpleHtml(text) {
  const clean = String(text || '').trim();
  if (!clean) {
    return '';
  }
  const escaped = clean
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
  return escaped
    .split(/\n{2,}/)
    .map((block) => `<p>${block.replace(/\n/g, '<br>')}</p>`)
    .join('');
}

const DEFAULT_ANNOUNCEMENT_FORM = {
  typePublication: PUBLICATION_TYPES.SHORT,
  title: '',
  summary: '',
  category: 'Vie associative',
  content: '',
  imageFile: null,
  removeImage: false,
  additionalImageFiles: [],
  removedImageIds: [],
};

function ManagementAnnouncementsPage() {
  const [searchQuery, setSearchQuery] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('ALL');
  const [typeFilter, setTypeFilter] = useState('ALL');
  const [announcements, setAnnouncements] = useState([]);
  const [totalPublishedCount, setTotalPublishedCount] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [loadError, setLoadError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);

  // État de l'éditeur (Création / Modification)
  const [editorMode, setEditorMode] = useState(null); // 'CREATE' | 'EDIT' | null
  const [editingAnnouncement, setEditingAnnouncement] = useState(null);
  const [formData, setFormData] = useState(DEFAULT_ANNOUNCEMENT_FORM);
  const [editorError, setEditorError] = useState('');
  const [imageFieldError, setImageFieldError] = useState('');
  const [galleryFieldError, setGalleryFieldError] = useState('');

  // État du dialogue de suppression
  const [deleteModalAnnouncement, setDeleteModalAnnouncement] = useState(null);
  const [deleteError, setDeleteError] = useState('');

  const [feedbackMessage, setFeedbackMessage] = useState('');

  useEffect(() => {
    let active = true;
    fetchPublicAnnouncements({
      search: searchQuery,
      category: categoryFilter,
      typePublication: typeFilter,
    }).then((result) => {
      if (!active) {
        return;
      }
      if (result.ok) {
        setAnnouncements(result.announcements);
        setTotalPublishedCount(result.totalPublishedCount);
        setLoadError('');
      } else {
        setLoadError(result.error || 'Impossible de charger les publications.');
      }
      setIsLoading(false);
    });
    return () => {
      active = false;
    };
  }, [searchQuery, categoryFilter, typeFilter, reloadKey]);

  const visibleAnnouncements = announcements;
  const isArticleMode =
    formData.typePublication === PUBLICATION_TYPES.ARTICLE;

  const handleOpenCreateModal = () => {
    setEditorMode('CREATE');
    setEditingAnnouncement(null);
    setFormData(DEFAULT_ANNOUNCEMENT_FORM);
    setEditorError('');
    setImageFieldError('');
    setGalleryFieldError('');
  };

  const handleOpenEditModal = (ann) => {
    setEditorMode('EDIT');
    setEditingAnnouncement(ann);
    setFormData({
      typePublication:
        ann.typePublication === PUBLICATION_TYPES.ARTICLE
          ? PUBLICATION_TYPES.ARTICLE
          : PUBLICATION_TYPES.SHORT,
      title: ann.title || '',
      summary: ann.summary || ann.excerpt || '',
      category: ann.category || 'Vie associative',
      content: ann.content || '',
      imageFile: null,
      removeImage: false,
      additionalImageFiles: [],
      removedImageIds: [],
    });
    setEditorError('');
    setImageFieldError('');
    setGalleryFieldError('');
  };

  const handleCloseEditorModal = () => {
    setEditorMode(null);
    setEditingAnnouncement(null);
    setEditorError('');
    setImageFieldError('');
    setGalleryFieldError('');
  };

  const handleFieldChange = (field, value) => {
    setFormData((prev) => ({
      ...prev,
      [field]: value,
    }));
    if (editorError) {
      setEditorError('');
    }
    if (
      (field === 'imageFile' || field === 'removeImage') &&
      imageFieldError
    ) {
      setImageFieldError('');
    }
    if (
      (field === 'additionalImageFiles' || field === 'removedImageIds') &&
      galleryFieldError
    ) {
      setGalleryFieldError('');
    }
  };

  const handleSwitchType = (nextType) => {
    if (nextType === formData.typePublication || isSubmitting) {
      return;
    }

    setFormData((prev) => {
      let convertedContent = prev.content;
      if (
        nextType === PUBLICATION_TYPES.ARTICLE &&
        prev.typePublication === PUBLICATION_TYPES.SHORT
      ) {
        convertedContent = plainTextToSimpleHtml(prev.content);
      } else if (
        nextType === PUBLICATION_TYPES.SHORT &&
        prev.typePublication === PUBLICATION_TYPES.ARTICLE
      ) {
        convertedContent = htmlToPlainText(prev.content);
      }

      return {
        ...prev,
        typePublication: nextType,
        content: convertedContent,
        additionalImageFiles:
          nextType === PUBLICATION_TYPES.SHORT ? [] : prev.additionalImageFiles,
      };
    });

    setEditorError('');
    setGalleryFieldError('');
  };

  const handleToggleRemoveExistingGalleryImage = (imageId) => {
    setFormData((prev) => {
      const exists = prev.removedImageIds.includes(imageId);
      return {
        ...prev,
        removedImageIds: exists
          ? prev.removedImageIds.filter((id) => id !== imageId)
          : [...prev.removedImageIds, imageId],
      };
    });
    if (galleryFieldError) {
      setGalleryFieldError('');
    }
  };

  const handleSubmitAnnouncementForm = async (event) => {
    event.preventDefault();
    if (isSubmitting) {
      return;
    }

    const payload = {
      typePublication: formData.typePublication,
      title: formData.title,
      summary: formData.summary,
      category: formData.category,
      content: formData.content,
      imageFile: formData.imageFile,
      removeImage: formData.removeImage,
      additionalImageFiles: isArticleMode ? formData.additionalImageFiles : [],
      removedImageIds: isArticleMode ? formData.removedImageIds : [],
    };

    setIsSubmitting(true);
    setEditorError('');
    setImageFieldError('');
    setGalleryFieldError('');

    const extractGalleryError = (errors) => {
      if (!errors || typeof errors !== 'object') {
        return '';
      }
      if (errors.images_supplementaires?.[0]) {
        return String(errors.images_supplementaires[0]);
      }
      const nestedKey = Object.keys(errors).find((key) =>
        key.startsWith('images_supplementaires.')
      );
      return nestedKey && errors[nestedKey]?.[0]
        ? String(errors[nestedKey][0])
        : '';
    };

    if (editorMode === 'CREATE') {
      const result = await createAnnouncementApi(payload);
      setIsSubmitting(false);
      if (!result.ok) {
        if (result.errors?.image?.[0]) {
          setImageFieldError(String(result.errors.image[0]));
        }
        const gErr = extractGalleryError(result.errors);
        if (gErr) {
          setGalleryFieldError(gErr);
        }
        setEditorError(result.error || 'Impossible de publier ce contenu.');
        return;
      }
      setFeedbackMessage(result.message);
      handleCloseEditorModal();
      setReloadKey((k) => k + 1);
      return;
    }

    if (editorMode === 'EDIT' && editingAnnouncement) {
      const result = await updateAnnouncementApi(
        editingAnnouncement.id,
        payload
      );
      setIsSubmitting(false);
      if (!result.ok) {
        if (result.errors?.image?.[0]) {
          setImageFieldError(String(result.errors.image[0]));
        }
        const gErr = extractGalleryError(result.errors);
        if (gErr) {
          setGalleryFieldError(gErr);
        }
        setEditorError(
          result.error || 'Impossible d’enregistrer les modifications.'
        );
        return;
      }
      setFeedbackMessage(result.message);
      handleCloseEditorModal();
      setReloadKey((k) => k + 1);
      return;
    }

    setIsSubmitting(false);
  };

  const handleOpenDeleteModal = (ann) => {
    setDeleteModalAnnouncement(ann);
    setDeleteError('');
  };

  const handleCloseDeleteModal = () => {
    setDeleteModalAnnouncement(null);
    setDeleteError('');
  };

  const handleConfirmDeleteAnnouncement = async (event) => {
    event.preventDefault();
    if (!deleteModalAnnouncement || isSubmitting) {
      return;
    }
    setIsSubmitting(true);
    setDeleteError('');
    const result = await deleteAnnouncementApi(deleteModalAnnouncement.id);
    setIsSubmitting(false);
    if (!result.ok) {
      setDeleteError(
        result.error || 'Impossible de supprimer cette publication.'
      );
      return;
    }
    setFeedbackMessage(result.message);
    handleCloseDeleteModal();
    setReloadKey((k) => k + 1);
  };

  const existingGalleryCount =
    editingAnnouncement?.additionalImages?.length || 0;

  return (
    <>
      {/* 1. En-tête de page */}
      <div className="management-page-header" data-node-id="2:60601">
        <p className="management-page-header__eyebrow" data-node-id="2:60602">
          PUBLICATIONS ÉDITORIALES ELITE
        </p>

        <div className="management-page-header__row" data-node-id="2:60603">
          <div className="management-page-header__intro" data-node-id="2:60604">
            <h1
              className="management-page-header__title"
              data-node-id="2:60605"
            >
              La voix de votre association.
            </h1>
            <p
              className="management-page-header__subtitle"
              data-node-id="2:60606"
            >
              Publiez des annonces courtes ou des articles détaillés destinés
              aux étudiants.
            </p>
          </div>

          <button
            type="button"
            className="management-btn-primary"
            onClick={handleOpenCreateModal}
            data-node-id="2:60607"
          >
            <img
              src={plusIcon}
              alt=""
              className="management-btn-primary__icon"
              data-node-id="2:63654"
            />
            <span data-node-id="2:60609">Nouvelle publication</span>
          </button>
        </div>
      </div>

      {/* Message de retour après création, modification ou suppression */}
      {feedbackMessage && (
        <div className="management-feedback-banner" role="status">
          <span>{feedbackMessage}</span>
          <button
            type="button"
            className="management-feedback-banner__close"
            onClick={() => setFeedbackMessage('')}
            aria-label="Fermer la notification"
          >
            ✕
          </button>
        </div>
      )}

      {/* 2. Barre de recherche et filtres (catégorie + type) */}
      <div className="management-toolbar" data-node-id="2:60610">
        <label className="management-search-box" data-node-id="2:60611">
          <span className="management-search-box__icon" data-node-id="2:63657">
            <SearchFieldIcon />
          </span>
          <input
            type="search"
            className="management-search-box__input"
            placeholder="Rechercher une publication"
            value={searchQuery}
            onChange={(event) => setSearchQuery(event.target.value)}
            aria-label="Rechercher une publication"
            data-node-id="2:60613"
          />
        </label>

        <select
          className="management-filter-select"
          value={typeFilter}
          onChange={(event) => setTypeFilter(event.target.value)}
          aria-label="Filtrer par type de publication"
        >
          <option value="ALL">Tous les types</option>
          <option value={PUBLICATION_TYPES.SHORT}>Annonces courtes</option>
          <option value={PUBLICATION_TYPES.ARTICLE}>Articles détaillés</option>
        </select>

        <select
          className="management-filter-select"
          value={categoryFilter}
          onChange={(event) => setCategoryFilter(event.target.value)}
          aria-label="Filtrer les publications par catégorie"
          data-node-id="2:60614"
        >
          <option value="ALL">Publiées · {totalPublishedCount}  ⌄</option>
          {ANNOUNCEMENT_CATEGORIES.map((category) => (
            <option key={category} value={category}>
              {category}
            </option>
          ))}
        </select>
      </div>

      {/* 3. Liste des cartes de publications */}
      <div className="management-announcements-list" data-node-id="2:60616">
        {loadError ? (
          <div className="management-announcement-card" role="alert">
            <p className="management-modal__error">{loadError}</p>
          </div>
        ) : isLoading ? (
          <div className="management-announcement-card">
            <p className="management-table__secondary-text">
              Chargement des publications…
            </p>
          </div>
        ) : visibleAnnouncements.length === 0 ? (
          <div className="management-announcement-card">
            <p className="management-table__secondary-text">
              Aucune publication ne correspond à votre recherche.
            </p>
          </div>
        ) : (
          visibleAnnouncements.map((ann) => (
            <article
              key={ann.id}
              className="management-announcement-card"
              data-node-id="2:60617"
            >
              <div
                className="management-announcement-card__row"
                data-node-id="2:60618"
              >
                {ann.imageUrl && (
                  <div className="management-announcement-card__cover">
                    <img
                      src={ann.imageUrl}
                      alt={ann.title}
                      className="management-announcement-card__cover-img"
                      loading="lazy"
                    />
                  </div>
                )}

                <div
                  className="management-announcement-card__body"
                  data-node-id="2:60619"
                >
                  <div
                    className="management-announcement-card__badges"
                    data-node-id="2:60620"
                  >
                    <span
                      className={`management-status-badge ${
                        ann.isDetailedArticle
                          ? 'management-status-badge--article'
                          : 'management-status-badge--short'
                      }`}
                    >
                      {ann.typeLabel}
                    </span>
                    <span
                      className="management-status-badge management-status-badge--category"
                      data-node-id="2:60623"
                    >
                      {ann.category}
                    </span>
                    {ann.isDetailedArticle &&
                      ann.additionalImages.length > 0 && (
                        <span className="management-status-badge management-status-badge--former">
                          {ann.additionalImages.length}{' '}
                          {ann.additionalImages.length > 1
                            ? 'photos en galerie'
                            : 'photo en galerie'}
                        </span>
                      )}
                  </div>

                  <p
                    className="management-announcement-card__meta"
                    data-node-id="2:60625"
                  >
                    {ann.date} · {ann.authorName || 'Bureau ELITE'}
                  </p>

                  <h2
                    className="management-announcement-card__title"
                    data-node-id="2:60626"
                  >
                    {ann.title}
                  </h2>

                  <p
                    className="management-announcement-card__content"
                    data-node-id="2:60627"
                  >
                    {ann.summary || ann.excerpt}
                  </p>

                  <p
                    className="management-announcement-card__visibility"
                    data-node-id="2:60628"
                  >
                    {ann.visibilityNote ||
                      'Visible sur le site public et dans l’espace membre'}
                  </p>
                </div>

                <div
                  className="management-announcement-card__actions"
                  data-node-id="2:60629"
                >
                  <Link
                    to={`/annonces/${ann.id}`}
                    className="management-action-btn management-action-btn--outline"
                  >
                    <span>Voir →</span>
                  </Link>
                  <button
                    type="button"
                    className="management-action-btn management-action-btn--outline"
                    onClick={() => handleOpenEditModal(ann)}
                    data-node-id="2:60630"
                  >
                    <span data-node-id="2:60631">Modifier</span>
                  </button>
                  <button
                    type="button"
                    className="management-action-btn management-action-btn--danger"
                    onClick={() => handleOpenDeleteModal(ann)}
                    data-node-id="2:60632"
                  >
                    <span data-node-id="2:60633">Supprimer</span>
                  </button>
                </div>
              </div>
            </article>
          ))
        )}
      </div>

      {/* 4. Pagination */}
      <div className="management-pagination" data-node-id="2:60668">
        <p className="management-pagination__info" data-node-id="2:60669">
          {visibleAnnouncements.length <= 1
            ? `${visibleAnnouncements.length} publication affichée`
            : `${visibleAnnouncements.length} publications affichées`}
        </p>

        <div className="management-pagination__pages" data-node-id="2:60670">
          <button
            type="button"
            className="management-page-btn"
            disabled
            aria-label="Page précédente"
            data-node-id="2:60671"
          >
            ←
          </button>
          <button
            type="button"
            className="management-page-btn management-page-btn--active"
            aria-current="page"
            data-node-id="2:60673"
          >
            1
          </button>
          <button
            type="button"
            className="management-page-btn"
            disabled
            aria-label="Page suivante"
            data-node-id="2:60675"
          >
            →
          </button>
        </div>
      </div>

      {/* Formulaire : Créer ou modifier une publication */}
      {editorMode && (
        <div
          className="management-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="announcement-editor-modal-title"
        >
          <form
            className="management-modal management-modal--editor management-modal--editorial"
            onSubmit={handleSubmitAnnouncementForm}
            noValidate
          >
            <div className="management-modal__top">
              <span className="management-modal__context-badge">
                PUBLICATIONS ÉDITORIALES
              </span>
              <button
                type="button"
                className="management-modal__close"
                onClick={handleCloseEditorModal}
                aria-label="Fermer le formulaire"
              >
                <CloseModalIcon />
              </button>
            </div>

            <h2
              id="announcement-editor-modal-title"
              className="management-modal__title"
            >
              {editorMode === 'CREATE'
                ? 'Nouvelle publication'
                : 'Modifier la publication'}
            </h2>

            <p className="management-modal__desc">
              Choisissez le format adapté : une annonce courte pour une
              communication rapide, ou un article détaillé avec mise en forme et
              galerie photos.
            </p>

            {/* 1. Sélecteur du type de publication */}
            <div className="management-modal__field">
              <span className="management-modal__label">
                Type de publication *
              </span>
              <div
                className="editorial-type-selector"
                role="radiogroup"
                aria-label="Type de publication"
              >
                <button
                  type="button"
                  role="radio"
                  aria-checked={!isArticleMode}
                  className={`editorial-type-option ${
                    !isArticleMode ? 'editorial-type-option--active' : ''
                  }`}
                  onClick={() => handleSwitchType(PUBLICATION_TYPES.SHORT)}
                  disabled={isSubmitting}
                >
                  <span className="editorial-type-option__title">
                    Annonce courte
                  </span>
                  <span className="editorial-type-option__desc">
                    Message rapide et direct pour le campus
                  </span>
                </button>

                <button
                  type="button"
                  role="radio"
                  aria-checked={isArticleMode}
                  className={`editorial-type-option ${
                    isArticleMode ? 'editorial-type-option--active' : ''
                  }`}
                  onClick={() => handleSwitchType(PUBLICATION_TYPES.ARTICLE)}
                  disabled={isSubmitting}
                >
                  <span className="editorial-type-option__title">
                    Article détaillé
                  </span>
                  <span className="editorial-type-option__desc">
                    Contenu structuré avec titres, listes, liens et photos
                  </span>
                </button>
              </div>

              {editorMode === 'EDIT' &&
                !isArticleMode &&
                existingGalleryCount > 0 && (
                  <p className="management-modal__hint">
                    En enregistrant cet article comme annonce courte, les{' '}
                    {existingGalleryCount} images supplémentaires de la galerie
                    seront supprimées.
                  </p>
                )}
            </div>

            {/* 2. Titre & Catégorie */}
            <div className="management-modal__grid-2">
              <div className="management-modal__field">
                <label
                  htmlFor="announcement-title-input"
                  className="management-modal__label"
                >
                  Titre *
                </label>
                <input
                  id="announcement-title-input"
                  type="text"
                  className="management-modal__input"
                  value={formData.title}
                  onChange={(e) => handleFieldChange('title', e.target.value)}
                  required
                />
              </div>

              <div className="management-modal__field">
                <label
                  htmlFor="announcement-category-select"
                  className="management-modal__label"
                >
                  Catégorie *
                </label>
                <select
                  id="announcement-category-select"
                  className="management-modal__select"
                  value={formData.category}
                  onChange={(e) =>
                    handleFieldChange('category', e.target.value)
                  }
                >
                  {ANNOUNCEMENT_CATEGORIES.map((category) => (
                    <option key={category} value={category}>
                      {category}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            {/* 3. Résumé pour l'aperçu */}
            <div className="management-modal__field">
              <div className="editorial-field-label-row">
                <label
                  htmlFor="announcement-summary-textarea"
                  className="management-modal__label"
                >
                  Résumé (aperçu) *
                </label>
                <span className="editorial-char-counter">
                  {formData.summary.length} / 320
                </span>
              </div>
              <textarea
                id="announcement-summary-textarea"
                className="management-modal__textarea management-modal__textarea--summary"
                rows={2}
                maxLength={320}
                placeholder="Résumé court affiché sur les cartes et en introduction de la publication."
                value={formData.summary}
                onChange={(e) => handleFieldChange('summary', e.target.value)}
                required
              />
            </div>

            {/* 4. Image de couverture (facultative) */}
            <CoverImageField
              id="announcement-cover-image-input"
              label="Image de couverture (facultative)"
              existingImageUrl={editingAnnouncement?.imageUrl || null}
              selectedFile={formData.imageFile}
              removeExisting={formData.removeImage}
              onFileSelect={(file) => handleFieldChange('imageFile', file)}
              onRemoveExistingChange={(shouldRemove) =>
                handleFieldChange('removeImage', shouldRemove)
              }
              disabled={isSubmitting}
              externalError={imageFieldError}
            />

            {/* 5. Contenu adapté au type choisi */}
            {isArticleMode ? (
              <div className="management-modal__field">
                <label
                  htmlFor="announcement-rich-editor"
                  className="management-modal__label"
                >
                  Contenu détaillé de l’article *
                </label>
                <RichTextEditor
                  id="announcement-rich-editor"
                  value={formData.content}
                  onChange={(html) => handleFieldChange('content', html)}
                  disabled={isSubmitting}
                />
              </div>
            ) : (
              <div className="management-modal__field">
                <label
                  htmlFor="announcement-content-textarea"
                  className="management-modal__label"
                >
                  Contenu court *
                </label>
                <textarea
                  id="announcement-content-textarea"
                  className="management-modal__textarea"
                  rows={4}
                  placeholder="Rédigez directement le message destiné aux étudiants."
                  value={formData.content}
                  onChange={(e) => handleFieldChange('content', e.target.value)}
                  required
                />
              </div>
            )}

            {/* 6. Images supplémentaires (uniquement pour Article détaillé) */}
            {isArticleMode && (
              <GalleryImagesField
                id="announcement-gallery-images-input"
                existingImages={editingAnnouncement?.additionalImages || []}
                removedImageIds={formData.removedImageIds}
                selectedFiles={formData.additionalImageFiles}
                onSelectedFilesChange={(files) =>
                  handleFieldChange('additionalImageFiles', files)
                }
                onToggleRemoveExisting={handleToggleRemoveExistingGalleryImage}
                disabled={isSubmitting}
                externalError={galleryFieldError}
              />
            )}

            {editorError && (
              <p className="management-modal__error" role="alert">
                {editorError}
              </p>
            )}

            <div className="management-modal__actions">
              <button
                type="submit"
                className="management-modal__submit management-modal__submit--accept"
                disabled={isSubmitting}
              >
                <span>
                  {isSubmitting
                    ? 'Enregistrement…'
                    : editorMode === 'CREATE'
                    ? isArticleMode
                      ? 'Publier l’article'
                      : 'Publier l’annonce'
                    : 'Enregistrer les modifications'}
                </span>
              </button>
              <button
                type="button"
                className="management-modal__cancel"
                onClick={handleCloseEditorModal}
              >
                <span>Annuler</span>
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Dialogue : Supprimer cette publication ? */}
      {deleteModalAnnouncement && (
        <div
          className="management-modal-backdrop"
          role="dialog"
          aria-modal="true"
          aria-labelledby="delete-announcement-modal-title"
        >
          <form
            className="management-modal"
            onSubmit={handleConfirmDeleteAnnouncement}
            noValidate
            data-node-id="2:62087"
          >
            <div className="management-modal__top" data-node-id="2:62088">
              <span
                className="management-modal__context-badge"
                data-node-id="2:62089"
              >
                PUBLICATIONS ÉDITORIALES
              </span>
              <button
                type="button"
                className="management-modal__close"
                onClick={handleCloseDeleteModal}
                aria-label="Fermer la fenêtre"
                data-node-id="2:63999"
              >
                <CloseModalIcon />
              </button>
            </div>

            <div
              className="management-modal__symbol management-modal__symbol--danger"
              data-node-id="2:62092"
            >
              <TriangleAlertModalIcon />
            </div>

            <h2
              id="delete-announcement-modal-title"
              className="management-modal__title"
              data-node-id="2:62094"
            >
              Supprimer cette publication ?
            </h2>

            <p className="management-modal__identity" data-node-id="2:62095">
              {deleteModalAnnouncement.title}
            </p>

            <p className="management-modal__desc" data-node-id="2:62096">
              La publication ainsi que ses images associées seront retirées du
              site public et de l’espace membre.
            </p>

            {deleteError && (
              <p className="management-modal__error" role="alert">
                {deleteError}
              </p>
            )}

            <div className="management-modal__actions" data-node-id="2:62097">
              <button
                type="submit"
                className="management-modal__submit management-modal__submit--danger"
                disabled={isSubmitting}
                data-node-id="2:62098"
              >
                <span data-node-id="2:62099">
                  {isSubmitting ? 'Suppression…' : 'Supprimer définitivement'}
                </span>
              </button>
              <button
                type="button"
                className="management-modal__cancel"
                onClick={handleCloseDeleteModal}
                data-node-id="2:62100"
              >
                <span data-node-id="2:62101">Annuler</span>
              </button>
            </div>
          </form>
        </div>
      )}
    </>
  );
}

export default ManagementAnnouncementsPage;
