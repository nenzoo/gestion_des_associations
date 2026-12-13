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

  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'auto' });
  }, [id]);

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
          ? 'L’annonce demandée n’existe pas ou n’est plus publiée.'
          : result.error ||
            'Impossible de charger cette annonce pour le moment.',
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
              Chargement de l’annonce…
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
                ? 'Annonce introuvable'
                : 'Impossible d’afficher cette annonce'}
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
  const wasUpdated =
    Boolean(announcement.updatedIso) &&
    Boolean(announcement.dateIso) &&
    announcement.updatedIso !== announcement.dateIso;

  return (
    <div className="announcement-detail-page">
      <div className="announcement-detail-container">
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

        {/* Article complet */}
        <article className="announcement-article">
          <header className="announcement-article__header">
            <div className="announcement-article__meta-row">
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

          <div className="announcement-article__body">
            <p className="announcement-article__content">
              {announcement.content}
            </p>
          </div>

          <footer className="announcement-article__footer">
            <dl className="announcement-article__info-grid">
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
    </div>
  );
}

export default AnnouncementDetailPage;
