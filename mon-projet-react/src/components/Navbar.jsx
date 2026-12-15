import { Link, NavLink, useLocation } from 'react-router-dom';
import { useEffect, useState } from 'react';
import EliteLogo from './EliteLogo';
import EliteLogoLink from './EliteLogoLink';
import './Navbar.css';

function MenuToggleIcon({ open }) {
  if (open) {
    return (
      <svg
        width="20"
        height="20"
        viewBox="0 0 20 20"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
      >
        <path
          d="M15 5L5 15M5 5L15 15"
          stroke="currentColor"
          strokeWidth="1.8"
          strokeLinecap="round"
        />
      </svg>
    );
  }

  return (
    <svg
      width="20"
      height="20"
      viewBox="0 0 20 20"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
    >
      <path
        d="M3 5.5H17M3 10H17M3 14.5H17"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
      />
    </svg>
  );
}

function Navbar() {
  const location = useLocation();
  const isHomePage = location.pathname === '/';
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [isScrolled, setIsScrolled] = useState(false);

  useEffect(() => {
    const handleScroll = () => {
      setIsScrolled(window.scrollY > 36);
    };
    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });
    return () => {
      window.removeEventListener('scroll', handleScroll);
    };
  }, []);

  const closeMenu = () => setMobileMenuOpen(false);
  const isOverlayHero = isHomePage && !isScrolled && !mobileMenuOpen;

  return (
    <header
      className={`navbar ${isHomePage ? 'navbar--fixed' : ''} ${
        isOverlayHero ? 'navbar--overlay' : 'navbar--solid'
      }`}
    >
      <div className="navbar__container">
        <EliteLogoLink className="navbar__brand" onClick={closeMenu}>
          <EliteLogo
            size="md"
            variant={isOverlayHero ? 'inverse' : 'default'}
            showCampus
          />
        </EliteLogoLink>

        <nav className="navbar__links" aria-label="Navigation principale">
          <NavLink
            to="/"
            end
            className={({ isActive }) =>
              `navbar__link ${isActive ? 'navbar__link--active' : ''}`
            }
          >
            L’association
          </NavLink>
          <NavLink
            to="/evenements"
            className={({ isActive }) =>
              `navbar__link ${isActive ? 'navbar__link--active' : ''}`
            }
          >
            Événements
          </NavLink>
          <Link to="/evenements#annonces" className="navbar__link">
            Annonces
          </Link>
          <Link to="/adhesion" className="navbar__link">
            Adhérer
          </Link>
          <Link to="/connexion" className="navbar__login-btn">
            Se connecter
          </Link>
        </nav>

        <button
          type="button"
          className="navbar__mobile-toggle"
          onClick={() => setMobileMenuOpen((prev) => !prev)}
          aria-expanded={mobileMenuOpen}
          aria-label={mobileMenuOpen ? 'Fermer le menu' : 'Ouvrir le menu'}
        >
          <MenuToggleIcon open={mobileMenuOpen} />
        </button>
      </div>

      {mobileMenuOpen && (
        <nav className="navbar__mobile-drawer" aria-label="Menu mobile">
          <NavLink
            to="/"
            end
            className={({ isActive }) =>
              `navbar__mobile-link ${isActive ? 'navbar__mobile-link--active' : ''}`
            }
            onClick={closeMenu}
          >
            L’association
          </NavLink>
          <NavLink
            to="/evenements"
            className={({ isActive }) =>
              `navbar__mobile-link ${isActive ? 'navbar__mobile-link--active' : ''}`
            }
            onClick={closeMenu}
          >
            Événements
          </NavLink>
          <Link
            to="/evenements#annonces"
            className="navbar__mobile-link"
            onClick={closeMenu}
          >
            Annonces
          </Link>
          <Link
            to="/adhesion"
            className="navbar__mobile-link"
            onClick={closeMenu}
          >
            Adhérer à ELITE
          </Link>
          <Link
            to="/connexion"
            className="navbar__login-btn navbar__login-btn--full"
            onClick={closeMenu}
          >
            Se connecter
          </Link>
        </nav>
      )}
    </header>
  );
}

export default Navbar;
