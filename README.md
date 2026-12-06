# AIU Laundromat

A laundry booking system for the Asia-Pacific International University dormitory laundry room.
Students book washers and dryers, check in by scanning the machine's QR code, and get strikes for
missed bookings. Staff run the day: check-ins, walk-ins, machine issues, opening hours, holidays and
their own attendance. Admins manage machines, accounts, appeals and the booking rules.

This version runs **entirely in the browser**. There is no server and no database: all data
is kept in the browser's `localStorage`.

Built with React 19, Vite 7, Tailwind CSS 4, React Router 7, axios and Recharts.

## Run it

Requires Node.js 20.19 or newer (needed by Vite 7).

```bash
npm ci            # install dependencies
npm run dev       # http://localhost:5173
```

Other commands:

```bash
npm run build     # production build in dist/
npm run preview   # serve the production build
npm test          # Vitest unit tests
npm run lint      # ESLint
```

No `.env` file or environment variables are needed.

## Demo accounts

All accounts use the password **`password123`**.

| Role    | Email              | Name                         |
| ------- | ------------------ | ---------------------------- |
| Admin   | `admin@aiu.edu`    | AIU Facilities Administrator |
| Staff   | `staff@aiu.edu`    | Somchai (Laundry Attendant)  |
| Student | `student@aiu.edu`  | Alex Student                 |
| Student | `student2@aiu.edu` | Sarah Dorm Resident          |

New students can also register from the landing page.

## How it works without a backend

Every page calls the API through the services in `src/services/`, exactly as it would with a real
server. The axios instance in `src/api/client.js` uses a custom adapter, `handleRequest` from
`src/mock/server.js`, which answers each request in the browser:

```
page → service → axios (src/api/client.js) → src/mock/server.js
                                               ├─ routes.js     endpoints (/login, /bookings, /admin/settings, ...)
                                               ├─ services.js   laundry rules
                                               ├─ resources.js  JSON response shapes
                                               └─ db.js         tables saved in localStorage
```

- **Sign-in** creates a random token stored with the user. Requests send it as a Bearer token,
  and the in-browser server checks it, the account's role and whether the account is active.
- **Errors** come back as the usual HTTP status codes (401, 403, 404, 422 with field errors,
  429 after repeated failed sign-ins), so the forms show validation messages as normal.
- **Timed jobs** (reminders, marking no-shows, finishing laundry, lifting expired bans, closing
  forgotten staff shifts) run at most once every 5 seconds, while the app is open and making requests.
- **Several tabs** share the same data: each request first reloads the latest copy from `localStorage`.

## Laundry rules

| Rule | Default |
| --- | --- |
| Opening hours | 08:00–22:00; Sabbath closure from Friday 19:00 to Saturday 19:00 |
| Facility time zone | Asia/Bangkok |
| Booking length | One cycle of the chosen machine (washers 30–40 min, dryers 45–60 min) |
| Start times | Every 15 minutes, up to 7 days ahead |
| Active bookings per student | 2 (1 on a final warning) |
| Cancelling | Up to 30 minutes before the start |
| Check-in window | 10 minutes before to 10 minutes after the start, by QR code or by staff |
| Missed booking | 1 strike, valid for 30 days |
| Ban | 3 active strikes give a 7-day booking ban |
| Appeals | Within 48 hours of the strike |
| Reminder | 30 minutes before the booking |

Admins can change these values on the **Settings** page (`/admin/settings`). Staff set weekly hours
and one-off or yearly holidays. Bookings that fall inside a new closure are cancelled, and the
students are notified.

## Data and reset

- Data is saved under the `localStorage` key `aiu_laundry_local_db_v1`.
- The first visit creates the demo accounts, 8 machines (WM-01 to WM-04, DR-01 to DR-04) and the
  weekly opening hours.
- Data belongs to one browser on one device. Other people and other browsers will not see it.
- To start again with fresh demo data, run this in the browser console and reload the page:

  ```js
  localStorage.removeItem('aiu_laundry_local_db_v1')
  ```

> This is a demo. Passwords are stored as plain text in `localStorage`, and anyone with access to
> the browser can read or change the data. Do not use real passwords.

## Folder structure

```
src/
├── api/client.js     axios instance that uses the in-browser server
├── mock/             in-browser server: clock, db (localStorage), routes, rules, responses, tests
├── services/         one module per area (auth, booking, machine, facility, operations, admin, ...)
├── hooks/            useAuth, useAsyncData, useAction, useForm, useLive, useAutoFilter
├── providers/        AuthProvider
├── constants/        roles, statuses, navigation per role
├── utils/            API errors, formatting, facility time, weekly schedule, QR codes, check-in
├── components/       layout, auth, landing, UI kit, forms, and pieces for each role
└── pages/
    ├── public/       landing page, sign-in, register
    ├── account/      account details, notifications
    ├── student/      home, machines, booking, my bookings, check-in, missed bookings
    ├── staff/        today, bookings, attendance, issues, hours, strikes
    └── admin/        machines, accounts, appeals, settings
```

Imports from `src/` use the `@/` alias, which is set in `vite.config.js` and `jsconfig.json`.
Colours and fonts are defined in `src/index.css`.

## Tests

`npm test` runs 78 Vitest tests in 12 files. `src/mock/server.test.js` covers the in-browser
server: sign-in and lockout, registration, password change, booking rules (overlap, quota, closing
time, Sabbath, step), cancellation, QR and staff check-in, strikes and bans, role permissions,
holidays, machine issues, attendance, staff accounts and data persistence.

## Deploy

This is a static site, so it can be deployed to any static host.

**Vercel:** import the repository. The framework preset is Vite, the build command is `npm run build`
and the output directory is `dist`. No environment variables are needed. `vercel.json` sends every
path to `index.html` so links such as `/admin/settings` work after a refresh.

**Netlify:** `public/_redirects` does the same job.
