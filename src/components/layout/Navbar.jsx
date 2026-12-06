import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { navLinksFor } from '@/constants/navigation';
import Button from '@/components/ui/Button';

export default function Navbar() {
  const { user, logout } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const [menuOpen, setMenuOpen] = useState(false);

  useEffect(() => {
    setMenuOpen(false);
  }, [location.pathname]);

  if (!user) return null;

  const links = navLinksFor(user.role);
  const linkClass = (to) =>
    location.pathname === to
      ? 'bg-white/15 text-white'
      : 'text-white/80 hover:bg-rinse-deep hover:text-white';

  const handleLogout = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  const renderLinks = (mobile = false) =>
    links.map((link) => (
      <Link
        key={link.to}
        to={link.to}
        className={`${mobile ? 'block px-3 py-2 rounded-md text-sm font-medium' : 'px-3 py-2 rounded-md text-sm font-medium'} ${linkClass(link.to)}`}
      >
        {link.label}
      </Link>
    ));

  return (
    <nav className="bg-rinse shadow-lg">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex items-center justify-between h-16">
          <div className="flex items-center gap-3">
            <img src="/aiu-logo.png" alt="" className="h-9 w-9 rounded-md" />
            <Link to="/" className="text-white font-bold text-base tracking-wide">
              AIU LAUNDROMAT
            </Link>
          </div>

          <div className="hidden md:flex items-center gap-1">{renderLinks()}</div>

          <div className="flex items-center gap-2 sm:gap-3">
            <span className="text-white/80 text-sm hidden sm:block">
              {user.name}
              <span className="ml-1 bg-rinse-deep text-white text-xs px-2 py-0.5 rounded-md uppercase">
                {user.role}
              </span>
            </span>
            <Button variant="danger" size="sm" onClick={handleLogout}>
              Logout
            </Button>
            <button
              type="button"
              className="md:hidden text-white/80 hover:text-white px-2 py-1"
              aria-label="Toggle navigation"
              aria-expanded={menuOpen}
              onClick={() => setMenuOpen((open) => !open)}
            >
              ☰
            </button>
          </div>
        </div>

        {menuOpen && (
          <div className="md:hidden pb-3 flex flex-col gap-1">{renderLinks(true)}</div>
        )}
      </div>
    </nav>
  );
}
