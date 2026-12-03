import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { homePathFor } from '@/constants/roles';
import LoadingState from '@/components/ui/LoadingState';

export default function PrivateRoute({ children, roles }) {
  const { user, isLoading } = useAuth();
  const location = useLocation();

  if (isLoading) {
    return <LoadingState fullScreen label="Checking your session…" />;
  }

  if (!user) {
    // Keep the query string so a scanned check-in link survives sign-in
    return <Navigate to="/login" replace state={{ from: `${location.pathname}${location.search}` }} />;
  }

  // A temporary password must be replaced before anything else
  if (user.must_change_password && location.pathname !== '/account') {
    return <Navigate to="/account" replace />;
  }

  if (roles && !roles.includes(user.role)) {
    return <Navigate to={homePathFor(user.role)} replace />;
  }

  return children;
}
