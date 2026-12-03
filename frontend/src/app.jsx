import { lazy, Suspense } from 'react';
import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom';
import AuthProvider from '@/providers/AuthProvider';
import PrivateRoute from '@/components/auth/PrivateRoute';
import LoadingState from '@/components/ui/LoadingState';

const LandingRoute = lazy(() => import('@/pages/public/LandingRoute'));

const AccountPage = lazy(() => import('@/pages/account/AccountPage'));
const NotificationsPage = lazy(() => import('@/pages/account/NotificationsPage'));

const StudentDashboard = lazy(() => import('@/pages/student/StudentDashboard'));
const MachinesPage = lazy(() => import('@/pages/student/MachinesPage'));
const BookMachinePage = lazy(() => import('@/pages/student/BookMachinePage'));
const MyBookingsPage = lazy(() => import('@/pages/student/MyBookingsPage'));
const ConfirmationPage = lazy(() => import('@/pages/student/ConfirmationPage'));
const CheckInPage = lazy(() => import('@/pages/student/CheckInPage'));
const StandingPage = lazy(() => import('@/pages/student/StandingPage'));

const TodayPage = lazy(() => import('@/pages/staff/TodayPage'));
const AttendancePage = lazy(() => import('@/pages/staff/AttendancePage'));
const AllBookingsPage = lazy(() => import('@/pages/staff/AllBookingsPage'));
const IssuesPage = lazy(() => import('@/pages/staff/IssuesPage'));
const HoursPage = lazy(() => import('@/pages/staff/HoursPage'));
const WeeklyHoursPage = lazy(() => import('@/pages/staff/WeeklyHoursPage'));
const StrikesPage = lazy(() => import('@/pages/staff/StrikesPage'));

const ManageMachinesPage = lazy(() => import('@/pages/admin/ManageMachinesPage'));
const AccountsPage = lazy(() => import('@/pages/admin/AccountsPage'));
const AppealsPage = lazy(() => import('@/pages/admin/AppealsPage'));
const SettingsPage = lazy(() => import('@/pages/admin/SettingsPage'));

const STUDENT = ['student'];
const STAFF = ['staff'];
const TEAM = ['staff', 'admin'];
const ADMIN = ['admin'];

const guard = (element, roles) => <PrivateRoute roles={roles}>{element}</PrivateRoute>;

export default function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Suspense fallback={<LoadingState fullScreen label="Loading page…" />}>
          <Routes>
            <Route element={<LandingRoute />}>
              <Route path="/" element={null} />
              <Route path="/login" element={null} />
              <Route path="/register" element={null} />
            </Route>

            <Route path="/account" element={guard(<AccountPage />)} />
            <Route path="/notifications" element={guard(<NotificationsPage />)} />
            <Route path="/machines" element={guard(<MachinesPage />)} />

            <Route path="/dashboard" element={guard(<StudentDashboard />, STUDENT)} />
            <Route path="/machines/:id/book" element={guard(<BookMachinePage />, STUDENT)} />
            <Route path="/bookings" element={guard(<MyBookingsPage />, STUDENT)} />
            <Route path="/bookings/:id/confirm" element={guard(<ConfirmationPage />, STUDENT)} />
            <Route path="/check-in" element={guard(<CheckInPage />, STUDENT)} />
            <Route path="/standing" element={guard(<StandingPage />, STUDENT)} />

            <Route path="/staff" element={guard(<TodayPage />, STAFF)} />
            <Route path="/staff/attendance" element={guard(<AttendancePage />, TEAM)} />
            <Route path="/staff/bookings" element={guard(<AllBookingsPage />, TEAM)} />
            <Route path="/staff/issues" element={guard(<IssuesPage />, TEAM)} />
            <Route path="/staff/hours" element={guard(<HoursPage />, TEAM)} />
            <Route path="/staff/hours/weekly" element={guard(<WeeklyHoursPage />, TEAM)} />
            <Route path="/staff/strikes" element={guard(<StrikesPage />, TEAM)} />

            <Route path="/admin" element={guard(<TodayPage />, ADMIN)} />
            <Route path="/admin/machines" element={guard(<ManageMachinesPage />, ADMIN)} />
            <Route path="/admin/bookings" element={guard(<AllBookingsPage />, ADMIN)} />
            <Route path="/admin/staff" element={guard(<AccountsPage key="staff" kind="staff" />, ADMIN)} />
            <Route path="/admin/students" element={guard(<AccountsPage key="students" kind="students" />, ADMIN)} />
            <Route path="/admin/appeals" element={guard(<AppealsPage />, ADMIN)} />
            <Route path="/admin/settings" element={guard(<SettingsPage />, ADMIN)} />

            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </Suspense>
      </BrowserRouter>
    </AuthProvider>
  );
}
