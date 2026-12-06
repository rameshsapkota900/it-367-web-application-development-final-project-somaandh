import { useEffect, useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { navGroupsFor } from '@/constants/navigation';
import { homePathFor } from '@/constants/roles';
import { humanize } from '@/utils/format';
import { facilityNow } from '@/utils/time';
import Avatar from '@/components/ui/Avatar';
import Button from '@/components/ui/Button';
import Wordmark from './Wordmark';
import NotificationBell from './NotificationBell';

// One small line icon per page, drawn on a 24px grid
const ICONS = {
  home: <path d="M4 11l8-6.5L20 11v8a1 1 0 01-1 1h-4.5v-5.5h-5V20H5a1 1 0 01-1-1v-8z" strokeLinejoin="round" />,
  washer: (
    <>
      <rect x="4" y="3" width="16" height="18" rx="3.5" />
      <circle cx="12" cy="13.5" r="4" />
      <path d="M7.5 6.5h.01M10.5 6.5h.01" strokeLinecap="round" strokeWidth="2" />
    </>
  ),
  calendar: (
    <>
      <rect x="3.5" y="5" width="17" height="15" rx="2.5" />
      <path d="M3.5 9.5h17M8 3v4M16 3v4" strokeLinecap="round" />
    </>
  ),
  scan: (
    <>
      <path d="M4 8V5.5A1.5 1.5 0 015.5 4H8M16 4h2.5A1.5 1.5 0 0120 5.5V8M20 16v2.5a1.5 1.5 0 01-1.5 1.5H16M8 20H5.5A1.5 1.5 0 014 18.5V16" strokeLinecap="round" />
      <path d="M8.5 8.5h3v3h-3zM12.5 12.5h3v3h-3z" />
    </>
  ),
  alert: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="M12 7.8v5M12 16.2h.01" strokeLinecap="round" strokeWidth="1.9" />
    </>
  ),
  bell: (
    <>
      <path d="M6 9a6 6 0 1112 0c0 5 2 6 2 7H4c0-1 2-2 2-7z" strokeLinejoin="round" />
      <path d="M10 20a2 2 0 004 0" strokeLinecap="round" />
    </>
  ),
  user: (
    <>
      <circle cx="12" cy="8" r="3.6" />
      <path d="M5 20c.8-3.6 3.6-5.5 7-5.5s6.2 1.9 7 5.5" strokeLinecap="round" />
    </>
  ),
  users: (
    <>
      <circle cx="9" cy="8" r="3" />
      <path d="M3.5 19c.6-3 2.7-4.8 5.5-4.8s4.9 1.8 5.5 4.8" strokeLinecap="round" />
      <path d="M15.4 5.6a3 3 0 010 5.8M16.8 14.7c2 .5 3.3 2 3.7 4.3" strokeLinecap="round" />
    </>
  ),
  clock: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="M12 7.5V12l3 2" strokeLinecap="round" strokeLinejoin="round" />
    </>
  ),
  wrench: <path d="M14.5 6.5a4 4 0 00-5.2 5.1L4 17l3 3 5.4-5.3a4 4 0 005.1-5.2l-2.6 2.6-2.4-.6-.6-2.4z" strokeLinejoin="round" />,
  flag: <path d="M6 21V4M6 5h11l-2.2 4L17 13H6" strokeLinecap="round" strokeLinejoin="round" />,
  scales: <path d="M12 4v16M6 20h12M5 7h14M7 7l-3 7a3 3 0 006 0L7 7zm10 0l-3 7a3 3 0 006 0l-3-7z" strokeLinecap="round" strokeLinejoin="round" />,
  sliders: (
    <>
      <path d="M4 7h9M17 7h3M4 17h3M11 17h9" strokeLinecap="round" />
      <circle cx="15" cy="7" r="2" />
      <circle cx="9" cy="17" r="2" />
    </>
  ),
};

const LABEL_ICON = {
  Home: 'home',
  Overview: 'home',
  Today: 'home',
  Machines: 'washer',
  'My bookings': 'calendar',
  Bookings: 'calendar',
  'Hours and holidays': 'calendar',
  'Scan to check in': 'scan',
  'Missed bookings': 'alert',
  Notifications: 'bell',
  Account: 'user',
  Attendance: 'clock',
  'Staff attendance': 'clock',
  'Machine issues': 'wrench',
  Strikes: 'flag',
  Staff: 'users',
  Students: 'users',
  Appeals: 'scales',
  Settings: 'sliders',
};

function NavIcon({ label }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true" className="h-[18px] w-[18px] shrink-0">
      {ICONS[LABEL_ICON[label]] ?? <circle cx="12" cy="12" r="2.5" />}
    </svg>
  );
}

function Navigation({ role, onNavigate }) {
  const { pathname } = useLocation();

  return (
    <nav aria-label="Main" className="space-y-7">
      {navGroupsFor(role).map((group) => (
        <div key={group.label}>
          <p className="px-3 text-xs font-semibold text-ink-soft">{group.label}</p>
          <ul className="mt-2 space-y-0.5">
            {group.links.map((link) => (
              <li key={link.to}>
                <NavLink
                  to={link.to}
                  end
                  onClick={onNavigate}
                  className={({ isActive }) =>
                    `relative flex items-center gap-3 rounded-lg px-3 py-2.5 text-[14px] transition-colors focus-visible:outline-2 focus-visible:outline-rinse ${
                      isActive || link.also?.includes(pathname) ? 'bg-rinse-wash font-semibold text-rinse' : 'font-medium text-ink-soft hover:bg-mist hover:text-ink'
                    }`
                  }
                >
                  {({ isActive }) => (
                    <>
                      {(isActive || link.also?.includes(pathname)) && <span aria-hidden="true" className="absolute inset-y-2 -left-4 w-[3px] rounded-r-full bg-rinse" />}
                      <NavIcon label={link.label} />
                      {link.label}
                    </>
                  )}
                </NavLink>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </nav>
  );
}

/** The sidebar: logo on top, navigation in the middle, who is signed in and Sign out at the bottom. */
function Sidebar({ user, onNavigate, onSignOut }) {
  return (
    <div className="flex h-full flex-col bg-paper">
      <div className="flex h-[76px] shrink-0 items-center border-b border-rule px-6">
        <Wordmark to={homePathFor(user.role)} />
      </div>

      <div className="flex-1 overflow-y-auto px-4 py-6">
        <Navigation role={user.role} onNavigate={onNavigate} />
      </div>

      <div className="shrink-0 border-t border-rule p-4">
        <div className="flex items-center gap-3 px-1">
          <Avatar name={user.name} className="h-10 w-10 text-sm" />
          <div className="min-w-0 leading-tight">
            <p className="truncate text-sm font-semibold text-ink">{user.name}</p>
            <p className="mt-0.5 text-[13px] text-ink-soft">{humanize(user.role)}</p>
          </div>
        </div>
        <Button variant="secondary" size="sm" className="mt-4 w-full" onClick={onSignOut}>Sign out</Button>
      </div>
    </div>
  );
}

const longDate = new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });

/**
 * Signed-in page shell. It uses the whole screen: the sidebar sits flush against the left
 * edge for the full height, and the top bar and page content fill the rest (no side margins).
 *
 * fit: on large screens the page is exactly one screen tall (top bar included) and does not
 * scroll; its content must be compact. On phones and tablets it scrolls as usual.
 */
export default function AppLayout({ title, description, actions, fit = false, children }) {
  const { user, logout } = useAuth();
  const location = useLocation();
  const [menuOpen, setMenuOpen] = useState(false);

  useEffect(() => {
    setMenuOpen(false);
    if (title) document.title = `${title} · AIU LAUNDROMAT`;
  }, [location.pathname, title]);

  // Escape closes the phone menu
  useEffect(() => {
    if (!menuOpen) return undefined;
    const close = (event) => event.key === 'Escape' && setMenuOpen(false);
    document.addEventListener('keydown', close);
    return () => document.removeEventListener('keydown', close);
  }, [menuOpen]);

  if (!user) return null;

  return (
    <div className={`min-h-screen bg-mist ${fit ? 'lg:h-screen lg:overflow-hidden' : ''}`}>
      {/* Large screens: the sidebar is part of the screen edge, full height */}
      <aside className="fixed inset-y-0 left-0 z-30 hidden w-[264px] border-r border-rule lg:block">
        <Sidebar user={user} onSignOut={logout} />
      </aside>

      {/* Phones and tablets: the same sidebar slides over the page */}
      {menuOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <button type="button" aria-label="Close menu" className="absolute inset-0 bg-ink/40" onClick={() => setMenuOpen(false)} />
          <aside className="absolute inset-y-0 left-0 w-[280px] max-w-[85vw] border-r border-rule shadow-[0_0_60px_-10px_rgba(16,39,68,0.5)]">
            <Sidebar user={user} onNavigate={() => setMenuOpen(false)} onSignOut={logout} />
          </aside>
        </div>
      )}

      <div className={`lg:pl-[264px] ${fit ? 'lg:flex lg:h-screen lg:flex-col' : ''}`}>
        <header className="sticky top-0 z-20 shrink-0 border-b border-rule bg-paper/95 backdrop-blur supports-[backdrop-filter]:bg-paper/85">
          <div className="flex h-[76px] items-center justify-between gap-4 px-4 sm:px-6 lg:px-10">
            <div className="flex items-center gap-2 sm:gap-3">
              <button
                type="button"
                className="-ml-2 rounded-lg p-2 text-ink hover:bg-mist focus-visible:outline-2 focus-visible:outline-rinse lg:hidden"
                aria-label="Menu"
                aria-expanded={menuOpen}
                onClick={() => setMenuOpen(true)}
              >
                <svg viewBox="0 0 24 24" className="h-5 w-5" aria-hidden="true">
                  <path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
                </svg>
              </button>
              <span className="lg:hidden">
                <Wordmark to={homePathFor(user.role)} />
              </span>
              <p className="hidden text-sm text-ink-soft lg:block">{longDate.format(facilityNow())}</p>
            </div>

            <div className="flex items-center gap-2 sm:gap-3">
              {/* The API blocks everything else until a temporary password is replaced */}
              {!user.must_change_password && <NotificationBell />}
              <span aria-hidden="true" className="mx-1 hidden h-6 w-px bg-rule sm:block" />
              <div className="hidden items-center gap-3 sm:flex">
                <Avatar name={user.name} />
                <div className="hidden text-left leading-tight md:block">
                  <p className="max-w-48 truncate text-sm font-semibold text-ink">{user.name}</p>
                  <p className="mt-0.5 text-[13px] text-ink-soft">{humanize(user.role)}</p>
                </div>
              </div>
            </div>
          </div>
        </header>

        <main className={`min-w-0 space-y-6 px-4 py-8 sm:px-6 lg:px-10 lg:py-10 ${fit ? 'lg:flex lg:min-h-0 lg:flex-1 lg:flex-col lg:space-y-0 lg:gap-4 lg:py-5' : ''}`}>
          {title && (
            <div className="flex shrink-0 flex-wrap items-end justify-between gap-4">
              <div>
                <h1 className={`font-display font-semibold leading-tight tracking-[-0.02em] text-ink ${fit ? 'text-[1.75rem] lg:text-[1.6rem]' : 'text-[1.75rem] sm:text-[2rem]'}`}>{title}</h1>
                {description && <p className="mt-1.5 max-w-[70ch] text-[15px] leading-relaxed text-ink-soft">{description}</p>}
              </div>
              {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
            </div>
          )}
          {children}
        </main>
      </div>
    </div>
  );
}
