import './EliteLogo.css';

function EliteLogo({
  size = 'md',
  variant = 'default',
  showCampus = true,
  className = '',
}) {
  return (
    <span
      className={`elite-logo elite-logo--${size} elite-logo--${variant} ${className}`.trim()}
    >
      <span className="elite-logo__emblem-wrap" aria-hidden="true">
        <img
          src="/favicon.svg"
          alt=""
          className="elite-logo__emblem"
        />
      </span>
      <span className="elite-logo__wordmark">ELITE</span>
      {showCampus && <span className="elite-logo__campus">AGADIR</span>}
    </span>
  );
}

export default EliteLogo;
