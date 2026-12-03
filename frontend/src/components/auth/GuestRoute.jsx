import { Navigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { homePathFor } from '@/constants/roles';
import LoadingState from '@/components/ui/LoadingState';

export default function GuestRoute({ children }) {
  const { user, isLoading } = useAuth();

  if (isLoading) {
    return <LoadingState fullScreen label="Checking your session…" />;
  }

  if (user) {
    return <Navigate to={homePathFor(user.role)} replace />;
  }

  return children;
}
