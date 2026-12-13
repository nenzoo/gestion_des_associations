import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import EventCard from '../../components/EventCard';
import AnnouncementCard from '../../components/AnnouncementCard';
import {
  fetchPublicInstitutionalContacts,
  getAssociationStats,
} from '../../services/publicService';
import { fetchPublicEvents } from '../../services/eventApiService';
import { fetchPublicAnnouncements } from '../../services/announcementApiService';
import heroEliteImg from '../../assets/images/hero-elite.jpg';
import './HomePage.css';

function HomePage() {
  const stats = getAssociationStats();

  const [events, setEvents] = useState([]);
  const [announcements, setAnnouncements] = useState([]);
  const [institutionalContacts, setInstitutionalContacts] = useState([]);
  const [activeSlide, setActiveSlide] = useState(0);

  useEffect(() => {
    let active = true;
    fetchPublicEvents().then((result) => {
      if (active && result.ok) {
        setEvents(result.events);
        setActiveSlide(0);
      }
    });
    fetchPublicAnnouncements({ limit: 2 }).then((result) => {
      if (active && result.ok) {
        setAnnouncements(result.announcements);
      }
    });
    fetchPublicInstitutionalContacts().then((result) => {
      if (active && result.ok) {
        setInstitutionalContacts(result.contacts);
      }
    });
    return () => {
      active = false;
    };
  }, []);

  const handlePrevSlide = () => {
    if (events.length === 0) {
      return;
    }
    setActiveSlide((prev) => (prev === 0 ? events.length - 1 : prev - 1));
  };

  const handleNextSlide = () => {
    if (events.length === 0) {
      return;
    }
    setActiveSlide((prev) => (prev === events.length - 1 ? 0 : prev + 1));
  };

  return (
    <div className="home-page">
      {/* 1. Section Hero plein écran (100vh) — ELITE */}
      <section className="elite-hero" aria-label="Présentation de l’association ELITE">
        <div className="elite-hero__media" aria-hidden="true">
          <img
            src={heroEliteImg}
            alt=""
            className="elite-hero__bg-image"
          />
          <div className="elite-hero__overlay" />
        </div>

        <div className="elite-hero__inner">
          <div className="elite-hero__content">
            <p className="elite-hero__eyebrow">
              CENTRE D’EXCELLENCE IT D’AGADIR · UNIVERSITÉ IBN ZOHR
            </p>

            <h1 className="elite-hero__title">
              Façonner l’excellence étudiante en IT.
            </h1>

            <p className="elite-hero__description">
              ELITE rassemble les étudiants du Centre d’Excellence IT d’Agadir
              autour de projets technologiques, d’ateliers pratiques, de
              conférences et d’initiatives collaboratives sur le campus.
            </p>

            <div className="elite-hero__actions">
              <a href="#presentation" className="elite-hero__cta-primary">
                <span>Découvrir ELITE</span>
                <span aria-hidden="true">→</span>
              </a>
              <Link to="/evenements" className="elite-hero__cta-secondary">
                Voir les activités
              </Link>
            </div>
          </div>

          <div className="elite-hero__bottom-bar">
            <p className="elite-hero__location">
              Agadir, Maroc · Université Ibn Zohr
            </p>
            <a href="#presentation" className="elite-hero__scroll-hint">
              Explorer ↓
            </a>
          </div>
        </div>
      </section>

      {/* 2. Présentation de l'association & Repères institutionnels */}
      <section className="elite-about" id="presentation">
        <div className="elite-section__container">
          <div className="elite-about__grid">
            <div className="elite-about__story">
              <p className="elite-eyebrow">À PROPOS D’ELITE</p>
              <h2 className="elite-section__title">
                Une association étudiante dédiée à l’innovation et au partage.
              </h2>
              <p className="elite-about__text">
                Portée par les étudiants du Centre d’Excellence IT d’Agadir,
                ELITE favorise l’apprentissage par la pratique, la cohésion de
                promotion et l’ouverture vers l’écosystème numérique. Chaque
                semestre, le bureau organise des ateliers, des rencontres
                techniques et des événements ouverts à la communauté.
              </p>
              <div className="elite-about__actions">
                <Link to="/adhesion" className="elite-btn elite-btn--solid">
                  Adhérer à ELITE
                </Link>
                <Link to="/connexion" className="elite-btn elite-btn--outline">
                  Espace membre
                </Link>
              </div>
            </div>

            <aside
              className="elite-institution-card"
              aria-label="Informations institutionnelles"
            >
              <p className="elite-eyebrow">ANCRAGE INSTITUTIONNEL</p>
              <dl className="elite-institution-list">
                <div className="elite-institution-row">
                  <dt>Association</dt>
                  <dd>ELITE</dd>
                </div>
                <div className="elite-institution-row">
                  <dt>Établissement</dt>
                  <dd>Centre d’Excellence IT d’Agadir</dd>
                </div>
                <div className="elite-institution-row">
                  <dt>Université</dt>
                  <dd>Université Ibn Zohr</dd>
                </div>
                <div className="elite-institution-row">
                  <dt>Localisation</dt>
                  <dd>Agadir, Maroc</dd>
                </div>
                {institutionalContacts.map((contact) => (
                  <div key={contact.role} className="elite-institution-row">
                    <dt>{contact.roleLabel}</dt>
                    <dd>
                      <a
                        href={`mailto:${contact.email}`}
                        className="elite-institution-link"
                      >
                        {contact.email}
                      </a>
                    </dd>
                  </div>
                ))}
              </dl>
            </aside>
          </div>

          {/* Repères associatifs */}
          <div className="home-stats" aria-label="Repères associatifs">
            {stats.map((stat) => (
              <div key={stat.id} className="home-stats__item">
                <p className="home-stats__value">{stat.value}</p>
                <p className="home-stats__label">{stat.label}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* 3. Événements à venir */}
      <section className="home-events" id="evenements">
        <div className="elite-section__container">
          <div className="home-events__header">
            <div className="home-events__heading">
              <p className="elite-eyebrow">AGENDA</p>
              <h2 className="home-events__title">Prochains événements</h2>
              <p className="home-events__subtitle">
                Ateliers, conférences et rendez-vous ouverts aux étudiants
                membres d’ELITE.
              </p>
            </div>

            <Link to="/evenements" className="home-events__all-link">
              Tous les événements →
            </Link>
          </div>

          {events.length === 0 ? (
            <div className="home-empty-box">
              <p className="home-empty-box__text">
                Aucun événement à venir n’est programmé pour le moment.
              </p>
            </div>
          ) : (
            <>
              {/* Vue Desktop */}
              <div className="home-events__grid home-events__grid--desktop">
                {events.slice(0, 3).map((event) => (
                  <EventCard
                    key={event.id}
                    event={event}
                    actionLabel="Découvrir"
                    actionTo="/evenements"
                  />
                ))}
              </div>

              {/* Vue Mobile : carrousel */}
              <div className="home-events__grid home-events__grid--mobile">
                {events[activeSlide] && (
                  <EventCard
                    event={events[activeSlide]}
                    actionLabel="Découvrir"
                    actionTo="/evenements"
                  />
                )}
              </div>

              {events.length > 1 && (
                <div className="home-events__carousel-nav">
                  <p
                    className="home-events__dots"
                    aria-label="Position du carrousel"
                  >
                    {events
                      .map((_, index) => (index === activeSlide ? '●' : '○'))
                      .join('  ')}
                  </p>

                  <div className="home-events__arrows">
                    <button
                      type="button"
                      className="home-events__arrow-btn"
                      onClick={handlePrevSlide}
                      aria-label="Événement précédent"
                    >
                      ←
                    </button>
                    <button
                      type="button"
                      className="home-events__arrow-btn"
                      onClick={handleNextSlide}
                      aria-label="Événement suivant"
                    >
                      →
                    </button>
                  </div>
                </div>
              )}
            </>
          )}
        </div>
      </section>

      {/* 4. Dernières annonces */}
      <section className="home-announcements" id="annonces">
        <div className="elite-section__container">
          <div className="home-events__header">
            <div className="home-events__heading">
              <p className="elite-eyebrow">ACTUALITÉS</p>
              <h2 className="home-announcements__title">
                La vie d’ELITE sur le campus
              </h2>
            </div>

            <Link to="/evenements#annonces" className="home-events__all-link">
              Toutes les annonces →
            </Link>
          </div>

          {announcements.length === 0 ? (
            <div className="home-empty-box">
              <p className="home-empty-box__text">
                Aucune annonce publiée pour le moment.
              </p>
            </div>
          ) : (
            <div className="home-announcements__grid">
              {announcements.map((announcement) => (
                <AnnouncementCard
                  key={announcement.id}
                  announcement={announcement}
                />
              ))}
            </div>
          )}
        </div>
      </section>

      {/* 5. Appel à l'adhésion & connexion */}
      <section className="home-invitation">
        <div className="elite-section__container home-invitation__inner">
          <div className="home-invitation__message">
            <p className="home-invitation__eyebrow">REJOINDRE LA COMMUNAUTÉ</p>
            <h2 className="home-invitation__title">
              Prenez part aux prochains projets d’ELITE.
            </h2>
            <p className="home-invitation__subtitle">
              Ouvert aux étudiants du Centre d’Excellence IT d’Agadir
              (Université Ibn Zohr) · Cotisation annuelle : 10 DH.
            </p>
          </div>

          <div className="home-invitation__actions">
            <Link to="/adhesion" className="home-invitation__btn">
              Adhérer à l’association
            </Link>
            <Link
              to="/connexion"
              className="home-invitation__btn home-invitation__btn--ghost"
            >
              Se connecter
            </Link>
          </div>
        </div>
      </section>
    </div>
  );
}

export default HomePage;
