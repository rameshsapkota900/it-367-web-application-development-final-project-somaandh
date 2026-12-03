import { Link, useLocation, useNavigate } from 'react-router-dom';
import Modal from '@/components/ui/Modal';
import LoginForm from './LoginForm';
import RegisterForm from './RegisterForm';

/** Sign in and create account, shown over the landing page at /login and /register. */
export default function AuthModal({ mode }) {
  const navigate = useNavigate();
  const { state } = useLocation(); // keeps "where you were going" while switching forms
  const isLogin = mode === 'login';

  return (
    <Modal
      key={mode}
      open
      onClose={() => navigate('/')}
      size="auth"
      centerHeader
      title={isLogin ? 'Sign in' : 'Create your student account'}
      description={isLogin ? 'Book machines and manage your laundry.' : 'Any email address works. It takes a minute.'}
    >
      {isLogin ? <LoginForm /> : <RegisterForm />}
      <div className="mt-5 flex flex-col items-center gap-2.5">
        <p className="text-center text-sm text-ink-soft">
          {isLogin ? "Don't have an account?" : 'Already have an account?'}
        </p>
        <Link
          to={isLogin ? '/register' : '/login'}
          state={state}
          replace
          className="inline-flex w-full items-center justify-center rounded-[7px] border border-rule bg-paper px-4 py-2.5 text-sm font-semibold text-ink transition-colors hover:border-rinse/40 hover:bg-mist focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rinse"
        >
          {isLogin ? 'Create a student account' : 'Sign in'}
        </Link>
      </div>
    </Modal>
  );
}
