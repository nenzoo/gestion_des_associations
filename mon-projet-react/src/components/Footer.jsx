import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { fetchPublicInstitutionalContacts } from '../services/publicService';
import EliteLogo from './EliteLogo';
import EliteLogoLink from './EliteLogoLink';
import './Footer.css';

function Footer() {
  const [contacts, setContacts] = useState([]);

  useEffect(() => {
    let active = true;
    fetchPublicInstitutionalContacts().then((result) => {
      if (active && result.ok) {
        setContacts(result.contacts);
      }
    });
    return () => {
      active = false;
    };
  }, []);

  return (
    <footer className="footer">
      <div className="footer__inner">
        <div className="footer__identity">
          <EliteLogoLink className="footer__brand">
            <EliteLogo size="sm" showCampus={false} />
          </EliteLogoLink>
          <p className="footer__line">
            Association étudiante · Centre d’Excellence IT d’Agadir
          </p>
          <p className="footer__line">Université Ibn Zohr · Agadir, Maroc</p>
          {contacts.length > 0 && (
            <p className="footer__contacts">
              {contacts.map((contact, idx) => (
                <span key={contact.role}>
                  {idx > 0 ? ' · ' : ''}
                  <a
                    href={`mailto:${contact.email}`}
                    className="footer__contact-link"
                  >
                    {contact.email}
                  </a>
                </span>
              ))}
            </p>
          )}
        </div>

        <nav className="footer__nav" aria-label="Navigation pied de page">
          <Link to="/" className="footer__link">
            Accueil
          </Link>
          <Link to="/evenements" className="footer__link">
            Événements
          </Link>
          <Link to="/evenements#annonces" className="footer__link">
            Annonces
          </Link>
          <Link to="/adhesion" className="footer__link">
            Adhérer
          </Link>
          <Link to="/connexion" className="footer__link">
            Connexion
          </Link>
        </nav>

        <p className="footer__legal">© 2026 ELITE · Agadir, Maroc</p>
      </div>
    </footer>
  );
}

export default Footer;
