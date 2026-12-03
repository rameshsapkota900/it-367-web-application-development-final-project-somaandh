# AIU LAUNDROMAT frontend

React 19 single-page application built with Vite 7, Tailwind CSS v4, React Router 7 and
Recharts. It talks to the Laravel API at the repository root (`..`) using Bearer tokens issued by Sanctum.

## Commands

```bash
npm install
cp .env.example .env   # adjust VITE_API_BASE_URL if the backend is not on :8000
npm run dev            # http://localhost:5173
npm run build          # output in dist/
npm run preview
npm test               # Vitest unit tests
npm run lint           # ESLint flat config
```

## Folder structure

```
src/
├── api/client.js          Axios instance, auth header, 401 / deactivated / password-required handling
├── services/              One module per API area (auth, booking, machine, facility, operations, admin, ...)
├── hooks/                 useAuth, useAsyncData (reads), useAction (writes + errors), useForm
├── providers/             AuthContext definition + AuthProvider
├── constants/             Roles, statuses, navigation per role
├── utils/                 Storage, API errors, formatting, facility time, weekly schedule, QR codes
├── components/
│   ├── auth/              PrivateRoute, sign-in and register dialog
│   ├── layout/            AppLayout (header + role sidebar), NotificationBell, Wordmark
│   ├── landing/           WeekRibbon (live weekly hours + closures), BookingTimeline
│   ├── ui/                Design system: Button, Field, Card, Modal, DataTable, ...
│   ├── forms/             Dialog forms (machine, closure, walk-in, accounts, QR code, ...)
│   └── facility/ staff/ student/   Shared pieces for those pages
└── pages/
    ├── public/            Landing page and its route
    ├── account/           Account, Notifications
    ├── student/           Home, Machines, Booking flow, My bookings, Check-in, Missed bookings
    ├── staff/             Today, Bookings, Attendance, Issues, Hours, Strikes, Reports
    └── admin/             Overview, Machines, Accounts, Appeals, Settings, Audit log
```

Use the `@/` alias for imports from `src/` (configured in `vite.config.js` and `jsconfig.json`).

The design tokens (colours, fonts) live in `src/index.css`. All dates and times are shown in the facility's timezone (`Asia/Bangkok`).

## Deployment notes

`VITE_API_BASE_URL` is read at **build time** and must include the `/api` prefix.
`vercel.json` and `public/_redirects` rewrite unknown paths to `index.html` so deep links
such as `/admin/audit` work after a page refresh.
