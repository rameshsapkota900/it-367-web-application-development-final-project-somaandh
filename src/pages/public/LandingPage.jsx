import { Link } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { homePathFor } from '@/constants/roles';
import BookingTimeline from '@/components/landing/BookingTimeline';

// Same page width as the rest of the site: 150px side margins on large screens
const container = 'mx-auto w-full px-5 sm:px-8 lg:px-[150px]';
const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rinse';
const IMG = '/images/landing';

const buttonBase = `inline-flex items-center justify-center whitespace-nowrap rounded-lg font-semibold transition-colors duration-150 ${focusRing}`;
const buttonSizes = { md: 'px-5 py-2.5 text-sm', lg: 'px-7 py-3.5 text-[15px]' };
const buttonTones = {
  primary: 'bg-rinse text-white hover:bg-rinse-deep',
  secondary: 'border border-rule bg-paper text-ink hover:border-ink-soft/40 hover:bg-mist',
  white: 'bg-paper text-rinse-deep hover:bg-rinse-wash',
  outlineWhite: 'border border-white/40 text-white hover:border-white hover:bg-white/10',
};

function ButtonLink({ to, tone = 'primary', size = 'lg', className = '', children }) {
  return (
    <Link to={to} className={`${buttonBase} ${buttonSizes[size]} ${buttonTones[tone]} ${className}`}>
      {children}
    </Link>
  );
}

function Check({ className = '' }) {
  return (
    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true" className={className}>
      <circle cx="10" cy="10" r="9" fill="currentColor" opacity="0.12" />
      <path d="M6.2 10.3l2.5 2.5 5-5.2" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

// Small line icons for the facts panel
const ICONS = {
  clock: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="M12 7.5V12l3 2" strokeLinecap="round" />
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
};

function Icon({ name, className = '' }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true" className={className}>
      {ICONS[name]}
    </svg>
  );
}

function Photo({ src, alt, className = '' }) {
  return <img src={src} alt={alt} loading="lazy" decoding="async" className={`h-full w-full object-cover ${className}`} />;
}

function SectionTitle({ title, children, light = false, className = '' }) {
  return (
    <div className={className}>
      <h2 className={`text-balance text-[2rem] font-semibold leading-[1.15] tracking-[-0.022em] sm:text-[2.5rem] ${light ? 'text-white' : 'text-ink'}`}>
        {title}
      </h2>
      {children && <p className={`mt-5 max-w-[54ch] text-[17px] leading-[1.7] ${light ? 'text-white/75' : 'text-ink-soft'}`}>{children}</p>}
    </div>
  );
}

const FACTS = [
  { icon: 'clock', title: 'Open 08:00 to 22:00', text: 'Closed for the Sabbath, Friday 19:00 to Saturday 19:00.' },
  { icon: 'calendar', title: 'Book a week ahead', text: 'Any quarter hour, two bookings at a time.' },
  { icon: 'scan', title: 'Check in with a QR code', text: 'Scan the code on the machine when you arrive.' },
];

const HOURS = [
  ['Monday', '08:00 to 22:00'],
  ['Tuesday', '08:00 to 22:00'],
  ['Wednesday', '08:00 to 22:00'],
  ['Thursday', '08:00 to 22:00'],
  ['Friday', '08:00 to 19:00'],
  ['Saturday', '19:00 to 22:00'],
  ['Sunday', '08:00 to 22:00'],
];

const RULES = [
  {
    title: 'Booking ahead',
    body: 'Book up to 7 days ahead, on any quarter hour. You can hold 2 upcoming bookings, and every cycle must finish before the room closes.',
  },
  {
    title: 'Cancelling',
    body: 'Cancel up to 30 minutes before your start and the slot goes back to everyone. Students on the waitlist for that day are told straight away.',
  },
  {
    title: 'Checking in',
    body: 'Scan the code on your machine from 10 minutes before to 10 minutes after your start. After that the code stops working for that booking.',
  },
  {
    title: 'Missed bookings',
    body: 'Within 30 days, a first missed booking is a warning, a second a final warning, and a third pauses booking for 7 days.',
  },
  {
    title: 'Appeals',
    body: 'Think a missed booking was not your fault? Appeal it once, within 48 hours, and an administrator reviews it.',
  },
  {
    title: 'Holidays and repairs',
    body: 'If a closure is added after you book, the booking is cancelled for you, you are told why, and it never counts as missed.',
  },
];

export default function LandingPage() {
  const { user } = useAuth();
  const home = user ? homePathFor(user.role) : null;

  const navLink = `rounded text-ink-soft transition-colors hover:text-ink ${focusRing}`;

  return (
    <div className="min-h-screen bg-paper font-text text-ink">
      <a
        href="#main"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-ink focus:px-4 focus:py-2 focus:text-white"
      >
        Skip to content
      </a>

      <header className="fixed inset-x-0 top-0 z-40 border-b border-rule bg-paper/95 backdrop-blur supports-[backdrop-filter]:bg-paper/85">
        <div className={`${container} flex h-[76px] items-center justify-between gap-6`}>
          <Link to="/" className={`flex items-center gap-3 rounded-md ${focusRing}`}>
            <img src="/aiu-logo.png" alt="" className="h-9 w-9 rounded-md" />
            <span className="whitespace-nowrap text-[15px] font-bold tracking-wide text-ink">AIU LAUNDROMAT</span>
          </Link>

          <nav className="hidden items-center gap-9 text-sm lg:flex" aria-label="Page sections">
            <a href="#room" className={navLink}>The laundry room</a>
            <a href="#how" className={navLink}>How it works</a>
            <a href="#rules" className={navLink}>Rules</a>
            <a href="#hours" className={navLink}>Opening hours</a>
          </nav>

          <div className="flex items-center gap-2 sm:gap-3">
            {user ? (
              <ButtonLink to={home} size="md">My dashboard</ButtonLink>
            ) : (
              <>
                <Link to="/login" className={`rounded-lg px-3 py-2 text-sm font-semibold text-ink transition-colors hover:text-rinse ${focusRing}`}>
                  Sign in
                </Link>
                <span className="hidden sm:block">
                  <ButtonLink to="/register" size="md">Create account</ButtonLink>
                </span>
              </>
            )}
          </div>
        </div>
      </header>

      <main id="main">
        {/* Hero: clean white, the whole first screen with the 76px header included */}
        <section className="flex min-h-[100svh] flex-col bg-paper pt-[76px]">
          <div className={`${container} grid flex-1 items-center gap-12 py-12 lg:grid-cols-12 lg:gap-14 lg:py-10`}>
            <div className="hero-in text-center lg:col-span-6 lg:text-left">
              <p className="mx-auto max-w-[34ch] text-[15px] font-medium text-rinse sm:max-w-none lg:mx-0">Dormitory laundry at Asia-Pacific International University</p>
              <h1 className="mt-5 text-balance text-[2.75rem] font-semibold leading-[1.05] tracking-[-0.03em] text-ink sm:text-[3.5rem] xl:text-[4rem]">
                Laundry day, booked to the minute.
              </h1>
              <p className="mx-auto mt-6 max-w-[48ch] text-lg leading-[1.7] text-ink-soft lg:mx-0">
                Reserve a washer or dryer for exactly the length of its cycle, get a reminder before your turn, and check in with the
                code on the machine. No waiting, no queue.
              </p>
              <div className="mt-10 flex flex-wrap items-center justify-center gap-3 lg:justify-start">
                {user ? (
                  <ButtonLink to={home}>Go to my dashboard</ButtonLink>
                ) : (
                  <>
                    <ButtonLink to="/register">Create a student account</ButtonLink>
                    <ButtonLink to="/login" tone="secondary">Sign in</ButtonLink>
                  </>
                )}
              </div>
              {!user && <p className="mt-5 text-sm text-ink-soft">Free for AIU dormitory residents. Any email address works.</p>}
            </div>

            {/* The AIU laundry room, framed, with the booking it is all about */}
            <div className="relative lg:col-span-6">
              <div className="aspect-[4/3] overflow-hidden rounded-2xl bg-mist lg:aspect-[5/4]">
                <img
                  src="/images/laundry-background.jpg"
                  alt="The AIU laundry room with rows of washers and dryers"
                  fetchPriority="high"
                  className="h-full w-full object-cover object-[70%_center]"
                />
              </div>
              <div className="absolute -bottom-6 left-4 rounded-xl border border-rule bg-paper px-5 py-4 shadow-[0_24px_50px_-28px_rgba(16,39,68,0.45)] sm:left-8">
                <p className="text-sm text-ink-soft">Booked: WM-01, 30-minute wash</p>
                <p className="mt-1 text-xl font-semibold tabular-nums text-ink">09:00 to 09:30</p>
              </div>
            </div>
          </div>

          {/* Key facts along the bottom of the first screen */}
          <div className={`${container} pb-10`}>
            <dl className="grid rounded-2xl border border-rule bg-paper sm:grid-cols-3">
              {FACTS.map((fact, index) => (
                <div key={fact.title} className={`flex gap-4 p-6 lg:px-8 ${index > 0 ? 'border-t border-rule sm:border-l sm:border-t-0' : ''}`}>
                  <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rinse-wash text-rinse">
                    <Icon name={fact.icon} className="h-[22px] w-[22px]" />
                  </span>
                  <div>
                    <dt className="text-[16px] font-semibold text-ink">{fact.title}</dt>
                    <dd className="mt-1 text-sm leading-relaxed text-ink-soft">{fact.text}</dd>
                  </div>
                </div>
              ))}
            </dl>
          </div>
        </section>

        {/* The room */}
        <section id="room" className="scroll-mt-[76px]">
          <div className={`${container} grid items-center gap-14 border-t border-rule py-24 lg:grid-cols-12 lg:gap-16 lg:py-32`}>
            <div className="relative lg:col-span-6">
              <div className="aspect-[4/3] overflow-hidden rounded-2xl bg-mist">
                <Photo src={`${IMG}/washer-row.webp`} alt="A row of front-loading washing machines" />
              </div>
              <div className="absolute -bottom-8 right-4 w-[15.5rem] rounded-xl bg-paper p-5 shadow-[0_24px_50px_-28px_rgba(16,39,68,0.55)] sm:right-8">
                <p className="text-sm text-ink-soft">Washer</p>
                <p className="mt-0.5 text-xl font-semibold text-ink">WM-01</p>
                <dl className="mt-4 grid grid-cols-2 gap-3 border-t border-rule pt-4 text-sm">
                  <div>
                    <dt className="text-ink-soft">Capacity</dt>
                    <dd className="mt-0.5 font-semibold text-ink">12 kg</dd>
                  </div>
                  <div>
                    <dt className="text-ink-soft">Cycle</dt>
                    <dd className="mt-0.5 font-semibold text-ink">30 min</dd>
                  </div>
                </dl>
              </div>
            </div>

            <div className="lg:col-span-6 lg:pl-4">
              <SectionTitle title="Every machine, booked for its exact cycle">
                Washers and dryers each have their own capacity and cycle time. You choose when to start, and the booking ends when the
                cycle does, so the next student can start right on time.
              </SectionTitle>
              <ul className="mt-9 space-y-4">
                {[
                  'See which machines are free before you walk down to the room',
                  'Capacity, cycle time and price shown before you book',
                  'A reminder before your turn and a notice when your laundry is done',
                  'Join a waitlist when a day is full, and hear when a slot opens',
                ].map((item) => (
                  <li key={item} className="flex gap-3 text-[16px] leading-relaxed text-ink">
                    <Check className="mt-0.5 h-5 w-5 shrink-0 text-rinse" />
                    {item}
                  </li>
                ))}
              </ul>
            </div>
          </div>
        </section>

        {/* How a booking runs */}
        <section id="how" className="scroll-mt-[76px] bg-mist">
          <div className={`${container} grid items-center gap-14 py-24 lg:grid-cols-12 lg:gap-16 lg:py-32`}>
            <div className="lg:col-span-6">
              <SectionTitle title="How a booking runs">
                One 30-minute wash on WM-01, from the moment you book to the moment you collect.
              </SectionTitle>
              <div className="mt-12">
                <BookingTimeline />
              </div>
            </div>

            <div className="grid grid-cols-5 gap-4 lg:col-span-6 lg:pl-4">
              <div className="col-span-3 aspect-[3/4] overflow-hidden rounded-2xl">
                <Photo src={`${IMG}/laundry-basket.webp`} alt="A basket of laundry ready for the wash" />
              </div>
              <div className="col-span-2 flex flex-col gap-4 pt-16">
                <div className="aspect-[3/4] overflow-hidden rounded-2xl">
                  <Photo src={`${IMG}/folded-clothes.webp`} alt="Freshly washed, folded sweaters" />
                </div>
                <div className="rounded-2xl bg-rinse p-5 text-white">
                  <p className="text-2xl font-semibold tabular-nums">09:00 to 09:30</p>
                  <p className="mt-1 text-sm text-white/75">The slot is the cycle. Nothing more, nothing less.</p>
                </div>
              </div>
            </div>
          </div>
        </section>

        {/* Rules */}
        <section id="rules" className="scroll-mt-[76px]">
          <div className={`${container} py-24 lg:py-32`}>
            <SectionTitle title="Fair rules, applied for you" className="max-w-3xl">
              They keep the machines moving for everyone in the dorm. The booking system applies them automatically, so there is
              nothing to argue about at the machine.
            </SectionTitle>

            <dl className="mt-14 grid gap-x-12 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
              {RULES.map((rule) => (
                <div key={rule.title} className="border-t-2 border-rinse pt-6">
                  <dt className="text-lg font-semibold text-ink">{rule.title}</dt>
                  <dd className="mt-3 text-[15px] leading-[1.75] text-ink-soft">{rule.body}</dd>
                </div>
              ))}
            </dl>
          </div>
        </section>

        {/* Opening hours */}
        <section id="hours" className="scroll-mt-[76px] bg-rinse-deep">
          <div className="grid lg:grid-cols-2">
            <div className="relative min-h-[320px] lg:min-h-full">
              <Photo src={`${IMG}/laundromat-aisle.webp`} alt="The aisle of a laundry room lined with washers and carts" className="absolute inset-0" />
            </div>

            <div className="px-5 py-20 sm:px-8 lg:py-28 lg:pl-20 lg:pr-[150px]">
              <SectionTitle title="Opening hours" light>
                The room follows the AIU week, including the Sabbath. Holidays and repair days are announced in the app before they
                happen.
              </SectionTitle>

              <table className="mt-10 w-full max-w-md text-[16px]">
                <caption className="sr-only">Opening hours for each day of the week</caption>
                <tbody>
                  {HOURS.map(([day, time]) => (
                    <tr key={day} className="border-b border-white/15 last:border-0">
                      <th scope="row" className="py-3.5 pr-6 text-left font-normal text-white/75">{day}</th>
                      <td className="py-3.5 text-right font-semibold tabular-nums text-white">{time}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <p className="mt-6 max-w-md text-sm leading-relaxed text-white/60">
                Every cycle has to finish by closing time, so the last start is one cycle before the room closes.
              </p>
            </div>
          </div>
        </section>

        {/* Students, staff and administrators */}
        <section className="bg-mist">
          <div className={`${container} py-24 lg:py-32`}>
            <SectionTitle title="One system for everyone in the room" className="max-w-2xl" />

            <div className="mt-14 grid gap-8 lg:grid-cols-2">
              <article className="overflow-hidden rounded-2xl bg-paper">
                <div className="aspect-[16/9]">
                  <Photo src={`${IMG}/students.webp`} alt="Three students talking around a table with laptops" />
                </div>
                <div className="p-8 lg:p-10">
                  <h3 className="text-2xl font-semibold tracking-[-0.015em] text-ink">For students</h3>
                  <p className="mt-3 max-w-[52ch] text-[16px] leading-[1.7] text-ink-soft">
                    Create an account, book a machine for the time that suits your day, and keep an eye on your bookings, reminders and
                    standing in one place.
                  </p>
                  <ButtonLink to={home || '/register'} className="mt-7">
                    {user ? 'Open my dashboard' : 'Create a student account'}
                  </ButtonLink>
                </div>
              </article>

              <article className="overflow-hidden rounded-2xl bg-paper">
                <div className="aspect-[16/9]">
                  <Photo src={`${IMG}/front-loaders.webp`} alt="Stacked front-loading washers in a laundry room" />
                </div>
                <div className="p-8 lg:p-10">
                  <h3 className="text-2xl font-semibold tracking-[-0.015em] text-ink">For staff and administrators</h3>
                  <p className="mt-3 max-w-[52ch] text-[16px] leading-[1.7] text-ink-soft">
                    Attendants run the day: check students in, record walk-ins, report a broken machine and add closures.
                    Administrators manage machines, accounts and booking rules, and follow usage in the reports.
                  </p>
                  <ButtonLink to={home || '/login'} tone="secondary" className="mt-7">
                    {user ? 'Open my dashboard' : 'Staff sign in'}
                  </ButtonLink>
                </div>
              </article>
            </div>
          </div>
        </section>

        {/* Call to action */}
        <section className="relative isolate overflow-hidden bg-rinse-deep">
          <img src={`${IMG}/washer-row.webp`} alt="" loading="lazy" decoding="async" className="absolute inset-0 -z-20 h-full w-full object-cover" />
          <div aria-hidden="true" className="absolute inset-0 -z-10 bg-rinse-deep/90" />
          <div className={`${container} flex flex-col items-start justify-between gap-8 py-20 lg:flex-row lg:items-center lg:py-24`}>
            <div>
              <h2 className="text-balance text-[2rem] font-semibold leading-[1.15] tracking-[-0.022em] text-white sm:text-[2.5rem]">
                Your next wash is one booking away.
              </h2>
              <p className="mt-4 max-w-[52ch] text-[17px] leading-[1.7] text-white/75">
                Setting up an account takes about a minute. Then pick a machine and a start time.
              </p>
            </div>
            <div className="flex flex-wrap gap-3">
              {user ? (
                <ButtonLink to={home} tone="white">Go to my dashboard</ButtonLink>
              ) : (
                <>
                  <ButtonLink to="/register" tone="white">Create a student account</ButtonLink>
                  <ButtonLink to="/login" tone="outlineWhite">Sign in</ButtonLink>
                </>
              )}
            </div>
          </div>
        </section>
      </main>

      <footer className="border-t border-rule bg-paper">
        <div className={`${container} grid justify-items-center gap-12 py-14 text-center sm:grid-cols-2 lg:grid-cols-12 lg:justify-items-start lg:py-16 lg:text-left`}>
          <div className="flex flex-col items-center sm:col-span-2 lg:col-span-5 lg:items-start">
            <Link to="/" className={`flex items-center gap-3 rounded-md ${focusRing}`}>
              <img src="/aiu-logo.png" alt="" className="h-9 w-9 rounded-md" />
              <span className="whitespace-nowrap text-[15px] font-bold tracking-wide text-ink">AIU LAUNDROMAT</span>
            </Link>
            <p className="mt-5 max-w-[38ch] text-sm leading-relaxed text-ink-soft">
              The dormitory laundry room of Asia-Pacific International University, Muak Lek, Saraburi, Thailand.
            </p>
          </div>

          <div className="lg:col-span-2">
            <h2 className="text-sm font-semibold text-ink">Laundry room</h2>
            <ul className="mt-4 space-y-3 text-sm text-ink-soft">
              <li><a href="#room" className={`hover:text-ink ${focusRing}`}>The machines</a></li>
              <li><a href="#how" className={`hover:text-ink ${focusRing}`}>How it works</a></li>
              <li><a href="#rules" className={`hover:text-ink ${focusRing}`}>Rules</a></li>
              <li><a href="#hours" className={`hover:text-ink ${focusRing}`}>Opening hours</a></li>
            </ul>
          </div>

          <div className="lg:col-span-2">
            <h2 className="text-sm font-semibold text-ink">Students</h2>
            <ul className="mt-4 space-y-3 text-sm text-ink-soft">
              <li><Link to="/register" className={`hover:text-ink ${focusRing}`}>Create an account</Link></li>
              <li><Link to="/login" className={`hover:text-ink ${focusRing}`}>Sign in</Link></li>
            </ul>
          </div>

          <div className="sm:col-span-2 lg:col-span-3">
            <h2 className="text-sm font-semibold text-ink">Staff</h2>
            <ul className="mt-4 space-y-3 text-sm text-ink-soft">
              <li><Link to="/login" className={`hover:text-ink ${focusRing}`}>Staff and administrator sign in</Link></li>
              <li>Accounts are created by the laundry office</li>
            </ul>
          </div>
        </div>

        <div className="border-t border-rule">
          <div className={`${container} flex flex-col items-center gap-1.5 py-6 text-center text-[13px] text-ink-soft sm:flex-row sm:justify-between sm:text-left`}>
            <p>&copy; {new Date().getFullYear()} AIU Laundromat</p>
            <p>Photos: Unsplash</p>
          </div>
        </div>
      </footer>
    </div>
  );
}
