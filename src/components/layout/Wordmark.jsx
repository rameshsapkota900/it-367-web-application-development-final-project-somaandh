import { Link } from 'react-router-dom';

/** The AIU Laundromat mark and name: the same in the landing page header and the signed-in header. */
export default function Wordmark({ to = '/' }) {
  return (
    <Link to={to} className="flex items-center gap-3 rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rinse">
      <img src="/aiu-logo.png" alt="" className="h-9 w-9 rounded-md" />
      <span className="whitespace-nowrap text-[15px] font-bold tracking-wide text-ink">AIU LAUNDROMAT</span>
    </Link>
  );
}
