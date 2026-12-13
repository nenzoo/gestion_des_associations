import { Link } from 'react-router-dom';
import './AnnouncementCard.css';

function AnnouncementCard({ announcement }) {
  const detailPath = `/annonces/${announcement.id}`;

  return (
    <article className="announcement-card">
      {announcement.imageUrl && (
        <Link
          to={detailPath}
          className="announcement-card__media"
          aria-label={`Découvrir l’annonce : ${announcement.title}`}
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
        <span className="announcement-card__badge">{announcement.category}</span>
        <span className="announcement-card__date">{announcement.date}</span>
      </div>

      <h3 className="announcement-card__title">
        <Link to={detailPath} className="announcement-card__title-link">
          {announcement.title}
        </Link>
      </h3>
      <p className="announcement-card__excerpt">{announcement.excerpt}</p>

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
