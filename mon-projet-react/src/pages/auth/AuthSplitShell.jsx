import { Link } from 'react-router-dom';
import EliteLogo from '../../components/EliteLogo';
import authEliteBg from '../../assets/images/auth-elite-bg.jpg';
import heroEliteImg from '../../assets/images/hero-elite.jpg';
import './AuthPages.css';

function AuthSplitShell({ children, variant = 'login', size = 'sm' }) {
  const backgroundImage = variant === 'membership' ? heroEliteImg : authEliteBg;

  return (
    <div className="auth-stage">
      {/* Photographie noir et blanc plein écran + voile sombre discret */}
      <div className="auth-stage__backdrop" aria-hidden="true">
        <img
          src={backgroundImage}
          alt=""
          className="auth-stage__bg-image"
        />
        <div className="auth-stage__overlay" />
      </div>

      {/* Barre supérieure minimaliste */}
      <header className="auth-topbar">
        <Link
          to="/"
          className="auth-topbar__brand"
          aria-label="ELITE — Retour à l’accueil"
        >
          <EliteLogo size="sm" variant="inverse" showCampus />
        </Link>

        <Link to="/" className="auth-topbar__back">
          ← Retour à l’accueil
        </Link>
      </header>

      {/* Formulaire centré horizontalement et verticalement */}
      <main className="auth-stage__main">
        <section className={`auth-panel auth-panel--${size}`}>
          <div className="auth-panel__brand">
            <EliteLogo size="md" variant="inverse" showCampus={false} />
          </div>
          {children}
        </section>
      </main>

      {/* Pied de page discret */}
      <footer className="auth-stage__footer">
        <p className="auth-stage__footer-text">
          © 2026 ELITE · Centre d’Excellence IT d’Agadir · Université Ibn Zohr
        </p>
      </footer>
    </div>
  );
}

export default AuthSplitShell;
