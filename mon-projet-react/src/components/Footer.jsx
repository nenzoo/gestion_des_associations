import { Link } from 'react-router-dom';
import './Footer.css';

function Footer() {
  return (
    <footer className="footer">
      <div className="footer__inner">
        <div className="footer__identity">
          <p className="footer__brand">ELITE</p>
          <p className="footer__line">
            Association étudiante · Centre d’Excellence IT d’Agadir
          </p>
          <p className="footer__line">Université Ibn Zohr · Agadir, Maroc</p>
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
