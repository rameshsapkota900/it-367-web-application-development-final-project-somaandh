export default function ErrorMessage({ message, className = '' }) {
  if (!message) return null;
  return (
    <p role="alert" className={`rounded-[10px] bg-danger-wash px-4 py-3 text-sm text-danger ${className}`}>
      {message}
    </p>
  );
}
