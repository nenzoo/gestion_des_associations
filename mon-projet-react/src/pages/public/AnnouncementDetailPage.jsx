import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { fetchPublicAnnouncementById } from '../../services/announcementApiService';
import './AnnouncementDetailPage.css';

function AnnouncementDetailPage() {
  const { id } = useParams();
  const [state, setState] = useState({
    loadedId: null,
    status: 'loading',
    announcement: null,
    errorMessage: '',
    isNotFound: false,
  });
  const [reloadKey, setReloadKey] = useState(0);
  const [lightboxImage, setLightboxImage] = useState(null);

  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'auto' });
  }, [id]);

  useEffect(() => {
    if (!lightboxImage) {
      return undefined;
    }
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setLightboxImage(null);
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [lightboxImage]);

  useEffect(() => {
    let active = true;
    fetchPublicAnnouncementById(id).then((result) => {
      if (!active) {
        return;
      }

      if (result.ok && result.announcement) {
        setState({
          loadedId: String(id),
          status: 'ready',
          announcement: result.announcement,
          errorMessage: '',
          isNotFound: false,
        });
        return;
      }

      const notFound = result.status === 404 || result.code === 'NOT_FOUND';
      setState({
        loadedId: String(id),
        status: 'error',
        announcement: null,
        errorMessage: notFound
          ? 'La publication demandée n’existe pas ou n’est plus disponible.'
          : result.error ||
            'Impossible de charger cette publication pour le moment.',
        isNotFound: notFound,
      });
    });

    return () => {
      active = false;
    };
  }, [id, reloadKey]);

  const isLoading = state.loadedId !== String(id) || state.status === 'loading';

  if (isLoading) {
    return (
      <div className="announcement-detail-page">
        <div className="announcement-detail-container">
          <nav
            className="announcement-detail__breadcrumb"
            aria-label="Fil d’Ariane"
          >
            <Link to="/evenements#annonces" className="announcement-detail__back">
              ← Retour aux annonces
            </Link>
          </nav>

          <div className="announcement-detail__state-card" role="status">
            <p className="announcement-detail__state-title">
              Chargement de la publication…
            </p>
          </div>
        </div>
      </div>
    );
  }

  if (state.status === 'error' || !state.announcement) {
    return (
      <div className="announcement-detail-page">
        <div className="announcement-detail-container">
          <nav
            className="announcement-detail__breadcrumb"
            aria-label="Fil d’Ariane"
          >
            <Link to="/evenements#annonces" className="announcement-detail__back">
              ← Retour aux annonces
            </Link>
          </nav>

          <section
            className="announcement-detail__state-card"
            role="alert"
            aria-labelledby="announcement-error-title"
          >
            <p className="announcement-detail__eyebrow">
              {state.isNotFound ? 'ERREUR 404' : 'CHARGEMENT IMPOSSIBLE'}
            </p>
            <h1
              id="announcement-error-title"
              className="announcement-detail__state-title"
            >
              {state.isNotFound
                ? 'Publication introuvable'
                : 'Impossible d’afficher cette publication'}
            </h1>
            <p className="announcement-detail__state-text">
              {state.errorMessage}
            </p>
            <div className="announcement-detail__state-actions">
              {!state.isNotFound && (
                <button
                  type="button"
                  className="announcement-detail__btn announcement-detail__btn--primary"
                  onClick={() => {
                    setState((prev) => ({ ...prev, status: 'loading' }));
                    setReloadKey((k) => k + 1);
                  }}
                >
                  Réessayer
                </button>
              )}
              <Link
                to="/evenements#annonces"
                className="announcement-detail__btn announcement-detail__btn--primary"
              >
                Voir toutes les annonces
              </Link>
              <Link
                to="/"
                className="announcement-detail__btn announcement-detail__btn--ghost"
              >
                Retour à l’accueil
              </Link>
            </div>
          </section>
        </div>
      </div>
    );
  }

  const { announcement } = state;
  const isDetailedArticle = Boolean(announcement.isDetailedArticle);
  const additionalImages = Array.isArray(announcement.additionalImages)
    ? announcement.additionalImages
    : [];
  const hasDistinctSummary =
    Boolean(announcement.summary) &&
    announcement.summary.trim() !== announcement.content.trim();
  const wasUpdated =
    Boolean(announcement.updatedIso) &&
    Boolean(announcement.dateIso) &&
    announcement.updatedIso !== announcement.dateIso;

  return (
    <div className="announcement-detail-page">
      <div
        className={`announcement-detail-container ${
          isDetailedArticle
            ? 'announcement-detail-container--article'
            : 'announcement-detail-container--short'
        }`}
      >
        {/* Fil d'Ariane & retour */}
        <nav
          className="announcement-detail__breadcrumb"
          aria-label="Fil d’Ariane"
        >
          <Link to="/evenements#annonces" className="announcement-detail__back">
            ← Retour aux annonces
          </Link>
          <span className="announcement-detail__crumb-sep" aria-hidden="true">
            /
          </span>
          <Link to="/" className="announcement-detail__crumb-link">
            Accueil
          </Link>
        </nav>

        {/* Publication complète : mise en page adaptée au type */}
        <article
          className={`announcement-article ${
            isDetailedArticle
              ? 'announcement-article--detailed'
              : 'announcement-article--short'
          }`}
        >
          <header className="announcement-article__header">
            <div className="announcement-article__meta-row">
              <span
                className={`announcement-article__type ${
                  isDetailedArticle
                    ? 'announcement-article__type--detailed'
                    : 'announcement-article__type--short'
                }`}
              >
                {announcement.typeLabel}
              </span>
              <span className="announcement-article__category">
                {announcement.category}
              </span>
              <time
                className="announcement-article__date"
                dateTime={announcement.dateIso || undefined}
              >
                Publiée le {announcement.fullDate}
                {announcement.publishedTime
                  ? ` à ${announcement.publishedTime}`
                  : ''}
              </time>
            </div>

            <h1 className="announcement-article__title">
              {announcement.title}
            </h1>

            {hasDistinctSummary && (
              <p className="announcement-article__lead">
                {announcement.summary}
              </p>
            )}

            <p className="announcement-article__byline">
              Par <strong>{announcement.authorName}</strong> ·{' '}
              {announcement.authorRoleLabel} · Association ELITE
            </p>
          </header>

          {announcement.imageUrl ? (
            <figure className="announcement-article__figure">
              <img
                src={announcement.imageUrl}
                alt={announcement.title}
                className="announcement-article__cover"
              />
            </figure>
          ) : (
            <hr className="announcement-article__divider" />
          )}

          {/* Corps du contenu : HTML assaini côté serveur pour Article détaillé, texte direct pour Annonce courte */}
          <div className="announcement-article__body">
            {isDetailedArticle ? (
              <div
                className="announcement-article__richtext"
                dangerouslySetInnerHTML={{ __html: announcement.content }}
              />
            ) : (
              <p className="announcement-article__content">
                {announcement.content}
              </p>
            )}
          </div>

          {/* Galerie photos supplémentaire (Articles détaillés uniquement) */}
          {isDetailedArticle && additionalImages.length > 0 && (
            <section
              className="announcement-article__gallery"
              aria-labelledby="article-gallery-heading"
            >
              <div className="announcement-article__gallery-head">
                <h2
                  id="article-gallery-heading"
                  className="announcement-article__gallery-title"
                >
                  Galerie photos
                </h2>
                <span className="announcement-article__gallery-count">
                  {additionalImages.length}{' '}
                  {additionalImages.length > 1 ? 'images' : 'image'}
                </span>
              </div>

              <div className="announcement-article__gallery-grid">
                {additionalImages.map((img, index) => (
                  <figure
                    key={img.id ?? index}
                    className="announcement-article__gallery-item"
                  >
                    <button
                      type="button"
                      className="announcement-article__gallery-trigger"
                      onClick={() => setLightboxImage(img)}
                      aria-label={`Agrandir la photo ${index + 1}`}
                    >
                      <img
                        src={img.imageUrl}
                        alt={
                          img.caption ||
                          `${announcement.title} — photo ${index + 1}`
                        }
                        className="announcement-article__gallery-img"
                        loading="lazy"
                      />
                    </button>
                    {img.caption && (
                      <figcaption className="announcement-article__gallery-caption">
                        {img.caption}
                      </figcaption>
                    )}
                  </figure>
                ))}
              </div>
            </section>
          )}

          <footer className="announcement-article__footer">
            <dl className="announcement-article__info-grid">
              <div className="announcement-article__info-item">
                <dt>Format</dt>
                <dd>{announcement.typeLabel}</dd>
              </div>
              <div className="announcement-article__info-item">
                <dt>Catégorie</dt>
                <dd>{announcement.category}</dd>
              </div>
              <div className="announcement-article__info-item">
                <dt>Publication</dt>
                <dd>{announcement.fullDate}</dd>
              </div>
              <div className="announcement-article__info-item">
                <dt>Auteur</dt>
                <dd>
                  {announcement.authorName} ({announcement.authorRoleLabel})
                </dd>
              </div>
              {wasUpdated && (
                <div className="announcement-article__info-item">
                  <dt>Dernière mise à jour</dt>
                  <dd>{announcement.updatedFullDate}</dd>
                </div>
              )}
            </dl>

            <div className="announcement-article__actions">
              <Link
                to="/evenements#annonces"
                className="announcement-detail__btn announcement-detail__btn--primary"
              >
                ← Toutes les annonces
              </Link>
              <Link
                to="/"
                className="announcement-detail__btn announcement-detail__btn--ghost"
              >
                Retour à l’accueil
              </Link>
            </div>
          </footer>
        </article>
      </div>

      {/* Visionneuse sobre monochrome pour agrandir une photo de galerie */}
      {lightboxImage && (
        <div
          className="announcement-lightbox"
          role="dialog"
          aria-modal="true"
          aria-label="Aperçu de l’image"
          onClick={() => setLightboxImage(null)}
        >
          <div
            className="announcement-lightbox__inner"
            onClick={(event) => event.stopPropagation()}
          >
            <button
              type="button"
              className="announcement-lightbox__close"
              onClick={() => setLightboxImage(null)}
              aria-label="Fermer l’aperçu"
            >
              ✕
            </button>
            <img
              src={lightboxImage.imageUrl}
              alt={lightboxImage.caption || announcement.title}
              className="announcement-lightbox__img"
            />
            {lightboxImage.caption && (
              <p className="announcement-lightbox__caption">
                {lightboxImage.caption}
              </p>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

export default AnnouncementDetailPage;
