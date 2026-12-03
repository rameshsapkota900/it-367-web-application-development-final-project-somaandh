import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { homePathFor } from '@/constants/roles';
import LandingPage from './LandingPage';
import AuthModal from '@/components/auth/AuthModal';

const MODES = { '/login': 'login', '/register': 'register' };

/** "/", "/login" and "/register" share the landing page; the last two open a modal over it. */
export default function LandingRoute() {
  const { pathname, state } = useLocation();
  const { user } = useAuth();
  const mode = MODES[pathname];

  if (mode && user) {
    // Someone who has just registered lands on their Account page to add their student ID and room
    const target = mode === 'register' ? '/account' : state?.from || homePathFor(user.role);
    return <Navigate to={target} replace />;
  }

  return (
    <>
      <LandingPage />
      {mode && <AuthModal mode={mode} />}
    </>
  );
}
