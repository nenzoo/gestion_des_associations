import { Link } from 'react-router-dom';
import './AnnouncementCard.css';

function AnnouncementCard({ announcement }) {
  const detailPath = `/annonces/${announcement.id}`;
  const isDetailedArticle = Boolean(announcement.isDetailedArticle);
  const typeLabel =
    announcement.typeLabel ||
    (isDetailedArticle ? 'Article détaillé' : 'Annonce courte');
  const previewText = announcement.summary || announcement.excerpt || '';

  return (
    <article
      className={`announcement-card ${
        isDetailedArticle ? 'announcement-card--article' : ''
      }`}
    >
      {announcement.imageUrl && (
        <Link
          to={detailPath}
          className="announcement-card__media"
          aria-label={`Découvrir : ${announcement.title}`}
        >
          <img
            src={announcement.imageUrl}
            alt={announcement.title}
            className="announcement-card__image"
            loading="lazy"
          />
        </Link>
      )}

      <div className="announcement-card__meta">
        <div className="announcement-card__badges">
          <span
            className={`announcement-card__type-badge ${
              isDetailedArticle
                ? 'announcement-card__type-badge--article'
                : 'announcement-card__type-badge--short'
            }`}
          >
            {typeLabel}
          </span>
          <span className="announcement-card__badge">
            {announcement.category}
          </span>
        </div>
        <span className="announcement-card__date">{announcement.date}</span>
      </div>

      <h3 className="announcement-card__title">
        <Link to={detailPath} className="announcement-card__title-link">
          {announcement.title}
        </Link>
      </h3>

      <p className="announcement-card__excerpt">{previewText}</p>

      <div className="announcement-card__footer">
        <p className="announcement-card__author">{announcement.author}</p>
        <Link to={detailPath} className="announcement-card__action">
          Découvrir →
        </Link>
      </div>
    </article>
  );
}

export default AnnouncementCard;
