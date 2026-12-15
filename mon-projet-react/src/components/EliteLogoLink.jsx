import { useEffect, useRef } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import {
  getDefaultRouteForUser,
  getLogoAriaLabelForUser,
} from '../routes/roleNavigation';

function EliteLogoLink({
  children,
  className = '',
  onClick,
  ariaLabel,
  ...rest
}) {
  const { user, isAuthenticated, isLoading } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const pendingNavigationRef = useRef(false);

  const resolvedDestination =
    !isLoading && isAuthenticated ? getDefaultRouteForUser(user) : '/';

  const currentUrl = `${location.pathname}${location.search}${location.hash}`;
  const targetTo = isLoading ? currentUrl : resolvedDestination;

  useEffect(() => {
    if (isLoading || !pendingNavigationRef.current) {
      return;
    }

    pendingNavigationRef.current = false;
    const nextDestination = isAuthenticated
      ? getDefaultRouteForUser(user)
      : '/';
    navigate(nextDestination);
  }, [isLoading, isAuthenticated, user, navigate]);

  const handleClick = (event) => {
    if (typeof onClick === 'function') {
      onClick(event);
    }

    if (event.defaultPrevented) {
      return;
    }

    if (isLoading) {
      event.preventDefault();
      pendingNavigationRef.current = true;
    }
  };

  const computedAriaLabel =
    ariaLabel ||
    (isLoading
      ? 'ELITE'
      : getLogoAriaLabelForUser(isAuthenticated ? user : null));

  return (
    <Link
      to={targetTo}
      className={className}
      onClick={handleClick}
      aria-label={computedAriaLabel}
      aria-busy={isLoading || undefined}
      {...rest}
    >
      {children}
    </Link>
  );
}

export default EliteLogoLink;
