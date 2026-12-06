import { Link } from 'react-router-dom';
import { buttonClasses } from './buttonStyles';

export default function LinkButton({ to, variant = 'primary', size = 'md', className = '', children }) {
  return (
    <Link to={to} className={buttonClasses({ variant, size, className })}>
      {children}
    </Link>
  );
}
